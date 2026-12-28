<?php

namespace App\Support\Database;

use Closure;
use Illuminate\Database\Connection;
use Illuminate\Database\Eloquent\Builder as EloquentBuilder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Database\Query\Expression;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use Throwable;

/**
 * Small set of dialect differences that Laravel's query builder does not cover.
 * Connections are resolved on every call so tenant switches are respected.
 * SQL fragments passed to this class must be trusted application expressions.
 */
final class DatabaseDialect
{
    /** @var array<int, bool> */
    private static array $unaccent = [];

    public static function connection(object|string|null $source = null): Connection
    {
        if ($source instanceof Connection) {
            return $source;
        }

        if ($source instanceof Relation) {
            $source = $source->getQuery();
        }

        if ($source instanceof EloquentBuilder) {
            $source = $source->getQuery();
        }

        if ($source instanceof QueryBuilder) {
            return $source->getConnection();
        }

        if ($source instanceof Model) {
            return $source->getConnection();
        }

        if ($source === null || is_string($source)) {
            return DB::connection($source);
        }

        throw new InvalidArgumentException('Unsupported database dialect source ['.$source::class.'].');
    }

    public static function isPostgres(object|string|null $source = null): bool
    {
        return self::connection($source)->getDriverName() === 'pgsql';
    }

    public static function text(string $expression, object|string|null $source = null): Expression
    {
        return new Expression('CAST('.$expression.' AS '.(self::isPostgres($source) ? 'TEXT' : 'CHAR').')');
    }

    public static function likeOperator(object|string|null $source = null): string
    {
        return self::isPostgres($source) ? 'ILIKE' : 'LIKE';
    }

    /**
     * Schema or database that owns the current connection's tables.
     * Laravel's unscoped MySQL listing includes every database the account can see.
     */
    public static function currentSchema(object|string|null $source = null): string
    {
        $connection = self::connection($source);

        if ($connection->getDriverName() === 'pgsql') {
            $configured = trim((string) ($connection->getConfig('search_path') ?: 'public'));
            $first = trim(explode(',', $configured)[0], " \t\"'");

            return $first !== '' && $first !== '$user' ? $first : 'public';
        }

        if ($connection->getDriverName() === 'sqlite') {
            return 'main';
        }

        $database = (string) $connection->getDatabaseName();
        if ($database === '') {
            throw new InvalidArgumentException('The current connection has no database name.');
        }

        return $database;
    }

    /**
     * Case-insensitive equality on PostgreSQL, matching the default MySQL collation.
     *
     * @template T of object
     *
     * @param  T  $query
     * @return T
     */
    public static function whereEqualText(object $query, string $column, mixed $value, string $boolean = 'and'): object
    {
        if (! is_string($value) || ! self::isPostgres($query)) {
            return $boolean === 'or'
                ? $query->orWhere($column, $value)
                : $query->where($column, $value);
        }

        $wrapped = self::connection($query)->getQueryGrammar()->wrap($column);
        $left = self::foldedText($wrapped, $query);
        $right = self::foldedText('?', $query);

        return $query->whereRaw($left.' = '.$right, [$value], $boolean);
    }

    /**
     * Case-insensitive LIKE/ILIKE. On PostgreSQL, also ignore accents when unaccent is installed.
     *
     * @template T of object
     *
     * @param  T  $query
     * @return T
     */
    public static function whereFoldedLike(object $query, mixed $column, string $value, string $boolean = 'and'): object
    {
        if (! self::isPostgres($query) || ! self::hasUnaccent($query)) {
            return $boolean === 'or'
                ? $query->orWhereLike($column, $value)
                : $query->whereLike($column, $value);
        }

        $expression = $column instanceof Expression
            ? (string) $column->getValue(self::connection($query)->getQueryGrammar())
            : self::connection($query)->getQueryGrammar()->wrap($column);

        return $query->whereRaw(
            self::foldedText($expression, $query).' LIKE '.self::foldedText('?', $query),
            [$value],
            $boolean,
        );
    }

    /**
     * Case- and accent-insensitive OR LIKE for PostgreSQL search groups.
     *
     * @template T of object
     *
     * @param  T  $query
     * @return T
     */
    public static function orWhereFoldedLike(object $query, mixed $column, string $value): object
    {
        return self::whereFoldedLike($query, $column, $value, 'or');
    }

    public static function forgetUnaccentCache(): void
    {
        self::$unaccent = [];
    }

    public static function hasUnaccent(object|string|null $source = null): bool
    {
        if (! self::isPostgres($source)) {
            return false;
        }

        $connection = self::connection($source);
        $key = spl_object_id($connection);
        if (! array_key_exists($key, self::$unaccent)) {
            try {
                self::$unaccent[$key] = (bool) $connection->selectOne("SELECT 1 AS present FROM pg_extension WHERE extname = 'unaccent'");
            } catch (Throwable) {
                self::$unaccent[$key] = false;
            }
        }

        return self::$unaccent[$key];
    }

    private static function foldedText(string $expression, object|string|null $source = null): string
    {
        $folded = 'LOWER('.$expression.')';

        return self::hasUnaccent($source) ? 'unaccent('.$folded.')' : $folded;
    }

    /**
     * Find an exact match first, then allow a case-insensitive match on PostgreSQL.
     *
     * @param  EloquentBuilder  $query
     */
    public static function firstByText(EloquentBuilder $query, string $column, mixed $value): ?Model
    {
        $found = (clone $query)->where($column, $value)->first();

        if ($found === null && is_string($value) && self::isPostgres($query)) {
            return self::whereEqualText(clone $query, $column, $value)->first();
        }

        return $found;
    }

    /**
     * Use a boolean condition as an ordering expression.
     */
    public static function conditionOrder(string $condition, object|string|null $source = null): string
    {
        return self::isPostgres($source)
            ? 'CASE WHEN '.$condition.' THEN 1 ELSE 0 END'
            : $condition;
    }

    public static function boolean(mixed $value, object|string|null $source = null): mixed
    {
        if ($value === null || ! self::isPostgres($source)) {
            return $value;
        }

        if (is_bool($value)) {
            return $value;
        }

        if ($value === 0 || $value === '0') {
            return false;
        }

        if ($value === 1 || $value === '1') {
            return true;
        }

        return $value;
    }

    /**
     * Keep a PostgreSQL transaction usable when the caller recovers from a failed write.
     *
     * @template T
     *
     * @param  Closure(): T  $callback
     * @return T
     */
    public static function withSavepoint(Closure $callback, object|string|null $source = null): mixed
    {
        $connection = self::connection($source);

        if ($connection->getDriverName() === 'pgsql' && $connection->transactionLevel() > 0) {
            return $connection->transaction($callback);
        }

        return $callback();
    }

    /**
     * @return list<string>
     */
    public static function tableNames(object|string|null $source = null): array
    {
        $connection = self::connection($source);
        $schema = $connection->getSchemaBuilder();
        $current = self::currentSchema($connection);

        return array_values(array_unique(array_merge(
            $schema->getTableListing($current, schemaQualified: false),
            array_column($schema->getViews($current), 'name'),
        )));
    }

    /**
     * Advance a PostgreSQL serial or identity sequence without moving it backwards.
     */
    public static function advancePostgresSequence(string $table, string $column, int $max, object|string|null $source = null): void
    {
        $connection = self::connection($source);

        if ($connection->getDriverName() !== 'pgsql') {
            throw new InvalidArgumentException('Sequence reconciliation requires a PostgreSQL connection.');
        }

        $grammar = $connection->getQueryGrammar();
        $wrappedTable = $grammar->wrapTable($table);
        $sequence = $connection->selectOne(
            'SELECT pg_get_serial_sequence(?, ?) AS sequence',
            [$wrappedTable, $column],
            false,
        )?->sequence;

        if ($sequence === null) {
            return;
        }

        // pg_get_serial_sequence returns an already quoted, schema-qualified name.
        $state = $connection->selectOne('SELECT last_value, is_called FROM '.$sequence, [], false);
        $current = $connection->table($table)->useWritePdo()->max($column);
        $highest = max($max, (int) ($current ?? 0));

        $last = (int) $state->last_value;
        $called = filter_var($state->is_called, FILTER_VALIDATE_BOOLEAN);
        $next = $called ? $last + 1 : $last;

        if ($highest >= $next) {
            $connection->selectOne(
                'SELECT setval(CAST(? AS regclass), ?, true) AS updated',
                [$sequence, $highest],
                false,
            );
        }
    }
}

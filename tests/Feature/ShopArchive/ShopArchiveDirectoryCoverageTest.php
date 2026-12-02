<?php

use App\Ark\ShopArchive\ShopArchiveCatalog;
use App\Ark\ShopArchive\ShopArchiveFieldCatalog;
use Illuminate\Support\Facades\Schema;

const DIRECTORY_ARCHIVE_TABLES = [
    'directory_organizations',
    'directory_people',
    'directory_endpoints',
    'directory_organization_memberships',
    'customer_contact_assignments',
    'repair_order_participants',
    'repair_order_contact_overrides',
    'scoped_notes',
    'scoped_note_links',
    'directory_merge_events',
];

// Columns that are deliberately not portable (documented in config/shop-archive-fields.php).
const DIRECTORY_ARCHIVE_NOT_PORTABLE = ['directory_organizations' => ['merged_into_id'], 'directory_people' => ['merged_into_id']];

test('every directory and workspace table is covered, ordered, and cataloged for the shop archive', function (): void {
    $order = ShopArchiveCatalog::applyOrder();

    foreach (DIRECTORY_ARCHIVE_TABLES as $table) {
        expect(ShopArchiveCatalog::coverage())->toHaveKey($table)
            ->and(ShopArchiveCatalog::requiredTables())->not->toContain($table)
            ->and($order)->toContain($table)
            ->and(ShopArchiveFieldCatalog::dbTable($table))->toBe($table)
            ->and(ShopArchiveFieldCatalog::exportableColumns($table))->not->toBeEmpty();
    }
});

test('the field catalog matches the migrated columns of every directory and workspace table', function (): void {
    foreach (DIRECTORY_ARCHIVE_TABLES as $table) {
        $columns = Schema::getColumnListing($table);
        $cataloged = ShopArchiveFieldCatalog::exportableColumns($table);
        $skipped = DIRECTORY_ARCHIVE_NOT_PORTABLE[$table] ?? [];

        expect(array_values(array_diff($columns, $cataloged, $skipped)))->toBe([], "{$table}: columns missing from shop-archive-fields.php")
            ->and(array_values(array_diff($cataloged, $columns)))->toBe([], "{$table}: catalog lists columns that do not exist");
    }
});

test('the repair order warranty columns and their directory targets are archived', function (): void {
    $fields = ShopArchiveFieldCatalog::exportableColumns('repair_orders');

    foreach (['warranty', 'warranty_organization_id', 'warranty_claim_reference', 'warranty_adjuster_person_id'] as $column) {
        expect($fields)->toContain($column)->and(Schema::hasColumn('repair_orders', $column))->toBeTrue();
    }

    expect(ShopArchiveFieldCatalog::foreignArchiveTable('repair_orders', 'warranty_organization_id'))->toBe('directory_organizations')
        ->and(ShopArchiveFieldCatalog::foreignArchiveTable('repair_orders', 'warranty_adjuster_person_id'))->toBe('directory_people');
});

test('every foreign key in the new tables resolves to an archived table that is applied first', function (): void {
    $order = array_flip(ShopArchiveCatalog::applyOrder());
    // Polymorphic or audit-only values are cataloged as scalars on purpose, so only `fk` fields are checked.
    foreach (DIRECTORY_ARCHIVE_TABLES as $table) {
        foreach (ShopArchiveFieldCatalog::fields($table) as $column => $meta) {
            if (($meta['kind'] ?? null) !== 'fk') {
                continue;
            }

            $parent = ShopArchiveFieldCatalog::foreignArchiveTable($table, $column);

            expect($parent)->not->toBeNull("{$table}.{$column} has no archive parent");
            expect($order)->toHaveKey($parent);
            expect($order[$parent])->toBeLessThan($order[$table], "{$parent} must be applied before {$table} ({$column})");
        }
    }

    expect(ShopArchiveFieldCatalog::foreignArchiveTable('repair_order_contact_overrides', 'endpoint_id'))->toBe('directory_endpoints')
        ->and(ShopArchiveFieldCatalog::foreignArchiveTable('repair_order_contact_overrides', 'set_by_user_id'))->toBe('staff_users')
        ->and($order['repair_orders'])->toBeLessThan($order['repair_order_contact_overrides']);
});

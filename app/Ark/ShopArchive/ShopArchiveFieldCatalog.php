<?php

namespace App\Ark\ShopArchive;

final class ShopArchiveFieldCatalog
{
    /**
     * @return array<string, array<string, mixed>>
     */
  private static function tables(): array
    {
        /** @var array<string, array<string, mixed>> $catalog */
        $catalog = config('shop-archive-fields', []);

        return $catalog;
    }

    /**
     * @return list<string>
     */
    public static function applyOrder(): array
    {
        return array_values(config('shop-archive.apply_order', []));
    }

    public static function archiveTableForDbTable(string $dbTable): ?string
    {
        foreach (self::tables() as $archiveTable => $meta) {
            if (is_array($meta) && ($meta['db_table'] ?? $archiveTable) === $dbTable) {
                return (string) $archiveTable;
            }
        }

        return null;
    }

    public static function dbTable(string $archiveTable): string
    {
        $meta = self::tables()[$archiveTable] ?? null;
        if (! is_array($meta)) {
            throw ShopArchiveException::policyViolation("unknown portable table `{$archiveTable}` in field catalog.");
        }

        return (string) ($meta['db_table'] ?? $archiveTable);
    }

    public static function fieldKind(string $archiveTable, string $column): ?string
    {
        if (str_starts_with($column, 'legacy_')) {
            return 'scalar';
        }

        $fields = self::fields($archiveTable);
        if (! isset($fields[$column]) || ! is_array($fields[$column])) {
            return null;
        }

        return (string) ($fields[$column]['kind'] ?? 'scalar');
    }

    /**
     * @return array<string, array<string, mixed>>
     */
    public static function fields(string $archiveTable): array
    {
        $meta = self::tables()[$archiveTable] ?? null;
        if (! is_array($meta)) {
            return [];
        }
        $fields = $meta['fields'] ?? [];

        return is_array($fields) ? $fields : [];
    }

    /**
     * @return list<string>
     */
    public static function exportableColumns(string $archiveTable): array
    {
        return array_keys(self::fields($archiveTable));
    }

    /**
     * @param  list<string>  $columns
     */
    public static function assertManifestColumnsAllowed(string $archiveTable, array $columns): void
    {
        $allowed = self::exportableColumns($archiveTable);
        foreach ($columns as $column) {
            if (! in_array($column, $allowed, true)) {
                throw ShopArchiveException::policyViolation(
                    "manifest lists unknown column `{$archiveTable}.{$column}`; not in portable field catalog."
                );
            }
        }
    }

    /**
     * @param  array<string, mixed>  $row
     */
    public static function assertRowFieldsAllowed(string $archiveTable, array $row): void
    {
        $allowed = self::exportableColumns($archiveTable);
        foreach (array_keys($row) as $column) {
            if (! in_array((string) $column, $allowed, true)) {
                throw ShopArchiveException::policyViolation(
                    "row contains unknown field `{$archiveTable}.{$column}`; refusing import."
                );
            }
        }
    }

    public static function identifierStorage(string $archiveTable, string $column): string
    {
        $fields = self::fields($archiveTable);
        $meta = $fields[$column] ?? null;
        if (is_array($meta) && is_string($meta['storage'] ?? null) && $meta['storage'] !== '') {
            return $meta['storage'];
        }

        $kind = self::fieldKind($archiveTable, $column);
        if (in_array($kind, ['uuid', 'ulid', 'string_id'], true)) {
            return 'string';
        }

        return 'int';
    }

    public static function foreignArchiveTable(string $archiveTable, string $column): ?string
    {
        if (! in_array(self::fieldKind($archiveTable, $column), ['fk', 'pk', 'uuid', 'ulid', 'string_id'], true)) {
            return null;
        }
        if ($column === 'id') {
            return null;
        }

        return match ($column) {
            'customer_id' => 'customers',
            'vehicle_id' => 'vehicles',
            'repair_order_id' => 'repair_orders',
            'repair_order_concern_id' => 'repair_order_concerns',
            'financial_document_id' => 'estimate_documents',
            'inspection_id' => 'inspections',
            'inspection_item_id' => 'inspection_items',
            'inspection_template_id', 'previous_inspection_template_id' => null,
            'organization_id', 'warranty_organization_id' => 'directory_organizations',
            'person_id', 'warranty_adjuster_person_id' => 'directory_people',
            'linked_customer_id' => 'customers',
            'endpoint_id' => 'directory_endpoints',
            'scoped_note_id' => 'scoped_notes',
            'assigned_technician_id', 'estimate_version_actor_id', 'inspection_waived_by',
            'advisor_user_id', 'technician_user_id', 'created_by_user_id', 'uploaded_by_user_id',
            'recorded_by_user_id', 'actor_user_id', 'updated_by_user_id', 'linked_by_user_id', 'unlinked_by_user_id', 'voided_by', 'recorded_by', 'created_by', 'labor_rate_overridden_by_user_id', 'set_by_user_id' => 'staff_users',
            'encounter_id', 'required_inspection_template_id', 'inspection_template_item_id',
            'dealer_quote_line_id', 'repair_order_work_group_id', 'operation_id', 'labor_policy_id',
            'scope_entry_concept_id', 'customer_payment_receipt_id', 'lead_id', 'workstation_id' => null,
            'evidence_id' => 'evidence',
            'conversation_id' => 'conversations',
            'conversation_message_id' => 'conversation_messages',
            'conversation_participant_id' => 'conversation_participants',
            default => null,
        };
    }
}
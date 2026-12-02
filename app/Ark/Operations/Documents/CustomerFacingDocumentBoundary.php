<?php

namespace App\Ark\Operations\Documents;

use App\Ark\Operations\Labor\CustomerLaborPresentationPresenter;
use App\Ark\Operations\Parts\CustomerPartPresentationPolicy;
use App\Ark\Operations\Parts\CustomerPartPresentationPolicyResolver;
use App\Ark\Operations\Parts\CustomerPartPresentationPresenter;
use App\Ark\Operations\Parts\CustomerPartPresentationProfileResolver;
use App\Ark\Operations\RepairOrders\RepairOrderConcernDisposition;
use App\Ark\Operations\RepairOrders\RepairOrderLineType;
use App\Ark\Operations\ScopedNotes\ScopedNoteCustomerBoundary;

/**
 * Presentation-only boundary for customer-facing documents.
 *
 * Stored snapshots and database rows keep internal truth intact. This layer
 * adds customer-facing presentation fields and strips internal metadata at
 * render time for PDF, portal, email, and print.
 */
final class CustomerFacingDocumentBoundary
{
    public function __construct(
        private readonly CustomerPartPresentationPresenter $partPresentationPresenter,
        private readonly CustomerLaborPresentationPresenter $laborPresentationPresenter,
        private readonly CustomerPartPresentationPolicyResolver $partPresentationPolicyResolver,
        private readonly CustomerPartPresentationProfileResolver $partPresentationProfileResolver,
        private readonly CustomerFacingEstimateStatus $estimateStatus,
        private readonly CustomerDocumentScopeNarrative $scopeNarrative,
        private readonly ScopedNoteCustomerBoundary $scopedNotes,
    ) {}

    /** @var list<string> */
    private const LINE_LABOR_AUTHORITY_KEYS = [
        'labor_category_key',
        'labor_category_name',
        'labor_entered_hours',
        'labor_adjustment',
        'labor_adjustment_factor',
        'labor_adjustment_reason',
        'labor_billed_hours',
        'labor_hours_overridden',
        'labor_override_reason',
        'labor_minimum_applied',
        'labor_rate_cents',
        'labor_rate',
    ];

    /** @var list<string> */
    private const SETTINGS_LABOR_AUTHORITY_KEYS = [
        'labor_categories',
    ];

    /** @var list<string> */
    private const LINE_INVENTORY_KEYS = [
        'customer_description',
        'customer_description_source',
        'part_number',
        'vendor_name',
        'part_cost_cents',
        'part_cost',
        'matrix_suggested_price_cents',
        'pricing_mode',
        'pricing_matrix_key',
        'pricing_matrix_name',
        'matrix_applied',
        'sourcing_notes',
        'procurement_state',
        'procurement_state_label',
        'procurement_next_action',
    ];

    /**
     * @param  array<string, mixed>  $snapshot
     * @return array<string, mixed>
     */
    public function sanitize(array $snapshot): array
    {
        $snapshot = $this->scopedNotes->strip($snapshot);
        $snapshot = $this->sanitizeSettings($snapshot);
        $snapshot = $this->sanitizeConcerns($snapshot);

        return $snapshot;
    }

    /**
     * @param  array<string, mixed>  $snapshot
     * @return array<string, mixed>
     */
    private function sanitizeSettings(array $snapshot): array
    {
        $settings = $snapshot['settings'] ?? null;

        if (! is_array($settings)) {
            return $snapshot;
        }

        foreach (self::SETTINGS_LABOR_AUTHORITY_KEYS as $key) {
            unset($settings[$key]);
        }

        $snapshot['settings'] = $settings;

        return $snapshot;
    }

    /**
     * @param  array<string, mixed>  $snapshot
     * @return array<string, mixed>
     */
    private function sanitizeConcerns(array $snapshot): array
    {
        $concerns = $snapshot['concerns'] ?? null;

        if (! is_array($concerns)) {
            return $snapshot;
        }

        $concerns = array_values(array_filter(
            $concerns,
            function (mixed $concern): bool {
                if (! is_array($concern)) {
                    return false;
                }

                $disposition = RepairOrderConcernDisposition::fromStored((string) ($concern['disposition'] ?? ''));

                return $disposition?->visibleToCustomer() ?? false;
            },
        ));

        foreach ($concerns as $concernIndex => $concern) {
            if (! is_array($concern)) {
                continue;
            }

            unset($concern['notes']);

            $presentation = $this->partPresentationProfileResolver->forConcern($snapshot, $concern);
            $policy = $this->partPresentationPolicyResolver->forConcern($snapshot, $concern);
            $concern['customer_part_presentation'] = $presentation->toFrozen();
            $concern['customer_part_presentation_profile'] = $this->partPresentationProfileResolver
                ->legacyProfileLabel($presentation);
            $concern['customer_part_description_mode'] = $policy->descriptionMode->value;

            $lines = $concern['lines'] ?? null;

            if (is_array($lines)) {
                $lines = $this->presentCustomerLines($lines, $concern, $policy);
                $concern['lines'] = $lines;
            }

            $workGroups = $concern['work_groups'] ?? null;

            if (is_array($workGroups)) {
                foreach ($workGroups as $groupIndex => $workGroup) {
                    if (! is_array($workGroup)) {
                        continue;
                    }

                    $groupLines = $workGroup['lines'] ?? null;

                    if (! is_array($groupLines)) {
                        continue;
                    }

                    $groupLines = $this->presentCustomerLines($groupLines, [
                        ...$concern,
                        'work_group_title' => $workGroup['title'] ?? null,
                    ], $policy);

                    $workGroup['lines'] = $groupLines;
                    $workGroups[$groupIndex] = $workGroup;
                }

                $concern['work_groups'] = $workGroups;
            }

            $concerns[$concernIndex] = $concern;
        }

        $snapshot['concerns'] = $concerns;
        $snapshot = $this->scopeNarrative->present($snapshot);

        if (isset($snapshot['repair_order']) && is_array($snapshot['repair_order'])) {
            $snapshot['repair_order']['status_label'] = $this->estimateStatus->labelForSnapshot($snapshot);
        }

        $snapshot['pdf_work_section_label'] = $this->workSectionLabel($snapshot);
        $snapshot = $this->presentVisitNarrative($snapshot);

        return $snapshot;
    }

    /**
     * @param  array<string, mixed>  $snapshot
     * @return array<string, mixed>
     */
    private function presentVisitNarrative(array $snapshot): array
    {
        $raw = trim((string) data_get($snapshot, 'intake.visit_reason', ''));
        $preferredVisit = null;
        $concern = $raw;

        if ($raw !== '' && preg_match('/^Preferred visit:\s*(.+)$/im', $raw, $match) === 1) {
            $preferredVisit = trim($match[1]);
            $concern = trim((string) preg_replace('/^Preferred visit:\s*.+$/im', '', $raw));
        }

        $snapshot['customer_visit'] = [
            'concern' => $concern !== '' ? $concern : null,
            'preferred_visit' => $preferredVisit !== '' ? $preferredVisit : null,
        ];

        return $snapshot;
    }

    /**
     * @param  array<string, mixed>  $snapshot
     */
    private function workSectionLabel(array $snapshot): string
    {
        $documentType = (string) ($snapshot['document_type'] ?? 'estimate');
        $concerns = collect($snapshot['concerns'] ?? [])->filter(fn (mixed $concern): bool => is_array($concern));

        if ($documentType === 'invoice') {
            return 'Work Performed';
        }

        if ($concerns->isNotEmpty() && $concerns->every(fn (array $concern): bool => ($concern['disposition'] ?? '') === RepairOrderConcernDisposition::Approved->value)) {
            return 'Approved Work';
        }

        return 'Recommended Work';
    }

    /**
     * @param  list<mixed>  $lines
     * @param  array<string, mixed>  $context
     * @return list<array<string, mixed>>
     */
    private function presentCustomerLines(array $lines, array $context, CustomerPartPresentationPolicy $policy): array
    {
        $lines = $this->filterCustomerVisibleLines($lines);
        $lines = $this->laborPresentationPresenter->presentLines($lines, $context);

        foreach ($lines as $lineIndex => $line) {
            if (! is_array($line)) {
                continue;
            }

            $siblingPartDescriptions = $this->siblingPartDescriptionsFromSnapshotBatch($lines, $lineIndex);
            $lines[$lineIndex] = $this->sanitizeLine($line, $policy, $siblingPartDescriptions);
        }

        return $lines;
    }

    /**
     * @param  list<mixed>  $lines
     * @return list<string>
     */
    private function siblingPartDescriptionsFromSnapshotBatch(array $lines, int $currentIndex): array
    {
        $descriptions = [];

        foreach ($lines as $index => $line) {
            if ($index === $currentIndex || ! is_array($line)) {
                continue;
            }

            if (($line['type'] ?? '') !== RepairOrderLineType::Part->value) {
                continue;
            }

            $description = trim((string) ($line['description'] ?? ''));

            if ($description !== '') {
                $descriptions[] = $description;
            }
        }

        return $descriptions;
    }

    /**
     * @param  array<string, mixed>  $line
     * @param  list<string>  $siblingPartDescriptions
     * @return array<string, mixed>
     */
    private function sanitizeLine(
        array $line,
        CustomerPartPresentationPolicy $policy,
        array $siblingPartDescriptions = [],
    ): array {
        foreach (self::LINE_LABOR_AUTHORITY_KEYS as $key) {
            unset($line[$key]);
        }

        if (($line['type'] ?? '') === RepairOrderLineType::Part->value) {
            $line = $this->partPresentationPresenter->presentLine($policy, $line, $siblingPartDescriptions);

            foreach (self::LINE_INVENTORY_KEYS as $key) {
                unset($line[$key]);
            }
        }

        unset(
            $line['is_private'],
            $line['visible_to_advisor'],
            $line['visible_to_technician'],
            $line['visible_to_customer'],
        );

        return $line;
    }

    /**
     * @param  list<mixed>  $lines
     * @return list<array<string, mixed>>
     */
    private function filterCustomerVisibleLines(array $lines): array
    {
        return array_values(array_filter(
            $lines,
            fn (mixed $line): bool => is_array($line) && ! $this->isPrivateNoteLine($line),
        ));
    }

    /**
     * @param  array<string, mixed>  $line
     */
    private function isPrivateNoteLine(array $line): bool
    {
        if (($line['type'] ?? '') !== RepairOrderLineType::Note->value) {
            return false;
        }

        if (array_key_exists('visible_to_customer', $line)) {
            return ! (bool) $line['visible_to_customer'];
        }

        return (bool) ($line['is_private'] ?? false);
    }
}

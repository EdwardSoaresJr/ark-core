<?php

namespace App\Ark\Operations\WorkTemplates;

use App\Ark\Operations\RepairOrders\RepairOrder;
use App\Ark\Operations\RepairOrders\RepairOrderConcernDisposition;
use App\Ark\Operations\RepairOrders\RepairOrderLine;
use App\Ark\Operations\RepairOrders\RepairOrderLineType;
use App\Ark\Operations\RepairOrders\RepairOrderWorkGroup;
use App\Ark\Operations\Vehicles\Vehicle;
use App\Ark\Vehicles\VehicleText;
use Illuminate\Support\Collection;

/**
 * Read-only Historical Work Recall resolver.
 * Observation unit = complete eligible Repair Action (work group) sold labor hours.
 * Never OEM / factory / book time.
 */
final class ResolveHistoricalWorkRecall
{
    private const YEAR_NEARBY = 1;

    private const SAMPLE_GROUP_LIMIT = 100;

    public function __construct(
        private readonly AllocateHistoricalLaborHours $allocateHours = new AllocateHistoricalLaborHours,
    ) {}

    public function for(RepairOrder $repairOrder, WorkTemplate $template): HistoricalWorkRecallProjection
    {
        $template->loadMissing('lines');
        $templateDefault = $this->templateLaborHours($template);
        $vehicle = $repairOrder->vehicle;

        if ($vehicle === null) {
            return HistoricalWorkRecallProjection::none($templateDefault);
        }

        $groups = $this->candidateWorkGroups($template->id, (int) $repairOrder->id);

        if ($groups->isEmpty()) {
            return HistoricalWorkRecallProjection::none($templateDefault);
        }

        $classified = $groups
            ->map(fn (array $group): array => $this->classifyGroup($vehicle, $group))
            ->filter(fn (array $row): bool => $row['tier'] !== null);

        if ($classified->isEmpty()) {
            return HistoricalWorkRecallProjection::none($templateDefault);
        }

        foreach ([HistoricalMatchTier::Exact, HistoricalMatchTier::Likely, HistoricalMatchTier::Possible] as $tier) {
            $bucket = $classified->filter(fn (array $row): bool => $row['tier'] === $tier);

            if ($bucket->isEmpty()) {
                continue;
            }

            return $this->buildProjection($tier, $bucket, $template, $templateDefault);
        }

        return HistoricalWorkRecallProjection::none($templateDefault);
    }

    /**
     * @return Collection<int, array{work_group: RepairOrderWorkGroup, hours: float, labor_lines: Collection<int, RepairOrderLine>, posted_at: mixed, vehicle: Vehicle}>
     */
    private function candidateWorkGroups(int $templateId, int $excludeRepairOrderId): Collection
    {
        $groups = RepairOrderWorkGroup::query()
            ->where('created_from_template_id', $templateId)
            ->whereHas('concern', function ($query) use ($excludeRepairOrderId): void {
                $query->where('disposition', RepairOrderConcernDisposition::Approved->value)
                    ->whereHas('repairOrder', function ($ro) use ($excludeRepairOrderId): void {
                        $ro->where('id', '!=', $excludeRepairOrderId)
                            ->whereNotNull('posted_at')
                            ->where(function ($inner): void {
                                $inner->whereNull('close_variant_key')
                                    ->orWhere('close_variant_key', '!=', 'lost');
                            });
                    });
            })
            ->with([
                'concern.repairOrder.vehicle',
                'lines' => function ($query): void {
                    $query->where('type', RepairOrderLineType::Labor->value)
                        ->where('quantity', '>', 0);
                },
            ])
            ->get()
            ->sortByDesc(fn (RepairOrderWorkGroup $group) => $group->concern?->repairOrder?->posted_at)
            ->take(self::SAMPLE_GROUP_LIMIT)
            ->values();

        return $groups
            ->map(function (RepairOrderWorkGroup $group): ?array {
                $laborLines = $group->lines;
                if ($laborLines->isEmpty()) {
                    return null;
                }

                $repairOrder = $group->concern?->repairOrder;
                $vehicle = $repairOrder?->vehicle;
                if ($vehicle === null || $repairOrder === null) {
                    return null;
                }

                return [
                    'work_group' => $group,
                    'hours' => round((float) $laborLines->sum(fn (RepairOrderLine $line): float => (float) $line->quantity), 2),
                    'labor_lines' => $laborLines->values(),
                    'posted_at' => $repairOrder->posted_at,
                    'vehicle' => $vehicle,
                ];
            })
            ->filter()
            ->values();
    }

    /**
     * @param  array{work_group: RepairOrderWorkGroup, hours: float, labor_lines: Collection<int, RepairOrderLine>, posted_at: mixed, vehicle: Vehicle}  $group
     * @return array{tier: HistoricalMatchTier|null, hours: float, group: array, reasons: list<string>, vehicle_summary: string, labor_line_count: int, labor_signatures: list<string>}
     */
    private function classifyGroup(Vehicle $current, array $group): array
    {
        $historical = $group['vehicle'];
        $hours = $group['hours'];
        $summary = $this->vehicleSummary($historical);
        $laborLines = $group['labor_lines'];
        $signatures = $laborLines->map(fn (RepairOrderLine $line): string => $this->laborSignature($line))->all();

        if ($hours <= 0) {
            return ['tier' => null, 'hours' => 0.0, 'group' => $group, 'reasons' => [], 'vehicle_summary' => $summary, 'labor_line_count' => 0, 'labor_signatures' => []];
        }

        if (! $this->sameMakeModel($current, $historical)) {
            return ['tier' => null, 'hours' => $hours, 'group' => $group, 'reasons' => [], 'vehicle_summary' => $summary, 'labor_line_count' => $laborLines->count(), 'labor_signatures' => $signatures];
        }

        $reasons = [];
        $yearDelta = $this->yearDelta($current, $historical);
        $engineState = $this->engineComparison($current, $historical);
        $driveState = $this->drivetrainComparison($current, $historical);

        if ($engineState === 'different') {
            $reasons[] = 'Engine differs from historical repair.';

            return [
                'tier' => HistoricalMatchTier::Possible,
                'hours' => $hours,
                'group' => $group,
                'reasons' => $reasons,
                'vehicle_summary' => $summary,
                'labor_line_count' => $laborLines->count(),
                'labor_signatures' => $signatures,
            ];
        }

        if ($driveState === 'different') {
            $reasons[] = 'Drivetrain differs from historical repair ('.$this->drivetrainLabel($historical).' vs '.$this->drivetrainLabel($current).').';

            return [
                'tier' => HistoricalMatchTier::Possible,
                'hours' => $hours,
                'group' => $group,
                'reasons' => $reasons,
                'vehicle_summary' => $summary,
                'labor_line_count' => $laborLines->count(),
                'labor_signatures' => $signatures,
            ];
        }

        if ($yearDelta === null || $yearDelta > self::YEAR_NEARBY + 1) {
            $reasons[] = 'Model year / generation cannot be proven comparable.';

            return [
                'tier' => HistoricalMatchTier::Possible,
                'hours' => $hours,
                'group' => $group,
                'reasons' => $reasons,
                'vehicle_summary' => $summary,
                'labor_line_count' => $laborLines->count(),
                'labor_signatures' => $signatures,
            ];
        }

        $unknowns = [];
        if ($engineState === 'unknown') {
            $unknowns[] = 'engine';
            $reasons[] = 'Engine unknown on current or historical vehicle.';
        }
        if ($driveState === 'unknown') {
            $unknowns[] = 'drivetrain';
            $reasons[] = 'Drivetrain unknown on current or historical vehicle.';
        }
        if ($yearDelta === 1) {
            $reasons[] = 'Nearby model year (±1) - generation equivalence not proven.';
        }

        $exactCapable = $yearDelta === 0
            && $engineState === 'same'
            && $driveState === 'same';

        if ($exactCapable && $unknowns === []) {
            return [
                'tier' => HistoricalMatchTier::Exact,
                'hours' => $hours,
                'group' => $group,
                'reasons' => ['Same make, model, year, engine, and drivetrain.'],
                'vehicle_summary' => $summary,
                'labor_line_count' => $laborLines->count(),
                'labor_signatures' => $signatures,
            ];
        }

        if (($yearDelta <= self::YEAR_NEARBY) && ($engineState === 'same' || $engineState === 'unknown') && ($driveState === 'same' || $driveState === 'unknown')) {
            if ($reasons === []) {
                $reasons[] = 'Strong similarity with incomplete configuration.';
            }

            return [
                'tier' => HistoricalMatchTier::Likely,
                'hours' => $hours,
                'group' => $group,
                'reasons' => $reasons,
                'vehicle_summary' => $summary,
                'labor_line_count' => $laborLines->count(),
                'labor_signatures' => $signatures,
            ];
        }

        $reasons[] = 'Comparable model-level history only.';

        return [
            'tier' => HistoricalMatchTier::Possible,
            'hours' => $hours,
            'group' => $group,
            'reasons' => $reasons,
            'vehicle_summary' => $summary,
            'labor_line_count' => $laborLines->count(),
            'labor_signatures' => $signatures,
        ];
    }

    /**
     * @param  Collection<int, array{tier: HistoricalMatchTier, hours: float, group: array, reasons: list<string>, vehicle_summary: string, labor_line_count: int, labor_signatures: list<string>}>  $bucket
     */
    private function buildProjection(
        HistoricalMatchTier $tier,
        Collection $bucket,
        WorkTemplate $template,
        ?float $templateDefault,
    ): HistoricalWorkRecallProjection {
        $hours = $bucket->map(fn (array $row): float => $row['hours'])->sort()->values();
        $median = $this->median($hours->all());
        $min = $hours->min();
        $max = $hours->max();

        $samples = $bucket->map(function (array $row): array {
            $group = $row['group']['work_group'];
            $posted = $row['group']['posted_at'];

            return [
                'hours' => $row['hours'],
                'repair_order_id' => (int) ($group->concern?->repair_order_id ?? 0),
                'work_group_id' => (int) $group->id,
                'vehicle_summary' => $row['vehicle_summary'],
                'posted_at' => $posted?->toDateString(),
            ];
        })->values()->all();

        $reasons = $bucket
            ->flatMap(fn (array $row): array => $row['reasons'])
            ->unique()
            ->values()
            ->all();

        $mostRecent = $bucket
            ->map(fn (array $row) => $row['group']['posted_at'])
            ->filter()
            ->sortDesc()
            ->first();

        $summary = $bucket->first()['vehicle_summary'] ?? null;
        $comparableStructure = $this->structureIsComparable($template, $bucket);
        if (! $comparableStructure) {
            $reasons[] = 'Historical labor structure is not comparable to this canned job — hours shown for reference only.';
        }

        $preparesLabor = $tier->mayPrepareLabor() && $comparableStructure && $median !== null;
        $allocations = null;
        if ($preparesLabor) {
            $laborLines = $template->lines
                ->filter(fn (WorkTemplateLine $line): bool => $line->type->isLabor())
                ->values();
            $weights = $laborLines->map(fn (WorkTemplateLine $line): float => (float) $line->quantity)->all();
            $allocated = $this->allocateHours->proportionally($weights, $median);
            $allocations = [];
            foreach ($laborLines as $index => $line) {
                $allocations[(int) $line->id] = $allocated[$index] ?? 0.0;
            }
        }

        return new HistoricalWorkRecallProjection(
            tier: $tier,
            sampleCount: $bucket->count(),
            medianHours: $median,
            minHours: is_numeric($min) ? (float) $min : null,
            maxHours: is_numeric($max) ? (float) $max : null,
            mostRecentAt: $mostRecent?->toDateString(),
            comparableVehicleSummary: $summary,
            reasons: $reasons,
            samples: $samples,
            templateDefaultHours: $templateDefault,
            preparesLabor: $preparesLabor,
            hoursByTemplateLineId: $allocations,
        );
    }

    /**
     * Equal labor-line count is necessary but not sufficient.
     *
     * @param  Collection<int, array{labor_line_count: int, labor_signatures: list<string>}>  $bucket
     */
    private function structureIsComparable(WorkTemplate $template, Collection $bucket): bool
    {
        $templateLabor = $template->lines
            ->filter(fn (WorkTemplateLine $line): bool => $line->type->isLabor())
            ->values();
        $count = $templateLabor->count();

        if ($count === 0) {
            return false;
        }

        $templateSignatures = $templateLabor
            ->map(fn (WorkTemplateLine $line): string => $this->normalizeText($line->description) ?? '')
            ->all();

        // Equal line count alone is never sufficient — including single-labor templates.
        return $bucket->every(function (array $row) use ($count, $templateSignatures): bool {
            if ($row['labor_line_count'] !== $count) {
                return false;
            }

            // Require pairwise description signatures (order-sensitive). Without matching
            // descriptions/operation identity, present history for reference only.
            return $row['labor_signatures'] === $templateSignatures;
        });
    }

    private function laborSignature(RepairOrderLine $line): string
    {
        return $this->normalizeText($line->description) ?? '';
    }

    /**
     * @param  list<float>  $sorted
     */
    private function median(array $sorted): ?float
    {
        $n = count($sorted);

        if ($n === 0) {
            return null;
        }

        $mid = intdiv($n, 2);

        if ($n % 2 === 1) {
            return round($sorted[$mid], 2);
        }

        return round(($sorted[$mid - 1] + $sorted[$mid]) / 2, 2);
    }

    private function templateLaborHours(WorkTemplate $template): ?float
    {
        $hours = $template->lines
            ->filter(fn (WorkTemplateLine $line): bool => $line->type->isLabor())
            ->sum(fn (WorkTemplateLine $line): float => (float) $line->quantity);

        return $hours > 0 ? round((float) $hours, 2) : null;
    }

    private function sameMakeModel(Vehicle $a, Vehicle $b): bool
    {
        $makeA = $this->normalizeText($a->make);
        $makeB = $this->normalizeText($b->make);
        $modelA = $this->normalizeText($a->model);
        $modelB = $this->normalizeText($b->model);

        return $makeA !== null && $makeB !== null && $makeA === $makeB
            && $modelA !== null && $modelB !== null && $modelA === $modelB;
    }

    private function yearDelta(Vehicle $a, Vehicle $b): ?int
    {
        if ($a->year === null || $b->year === null) {
            return null;
        }

        return abs((int) $a->year - (int) $b->year);
    }

    /**
     * @return 'same'|'different'|'unknown'
     */
    private function engineComparison(Vehicle $a, Vehicle $b): string
    {
        $keyA = $this->engineKey($a);
        $keyB = $this->engineKey($b);

        if ($keyA === null || $keyB === null) {
            return 'unknown';
        }

        return $keyA === $keyB ? 'same' : 'different';
    }

    /**
     * @return 'same'|'different'|'unknown'
     */
    private function drivetrainComparison(Vehicle $a, Vehicle $b): string
    {
        return HistoricalDrivetrainKey::compare(
            HistoricalDrivetrainKey::fromVehicle($a),
            HistoricalDrivetrainKey::fromVehicle($b),
        );
    }

    private function engineKey(Vehicle $vehicle): ?string
    {
        if ($vehicle->displacement_liters !== null) {
            $liters = number_format((float) $vehicle->displacement_liters, 1, '.', '');
            $code = $this->normalizeText($vehicle->engine_code);

            return $code !== null ? $liters.'|'.$code : $liters;
        }

        foreach ([$vehicle->engine_display, $vehicle->engine_code, $vehicle->engine] as $candidate) {
            $norm = $this->normalizeText($candidate);
            if ($norm !== null) {
                return $norm;
            }
        }

        return null;
    }

    private function drivetrainLabel(Vehicle $vehicle): string
    {
        return HistoricalDrivetrainKey::label(HistoricalDrivetrainKey::fromVehicle($vehicle));
    }

    private function vehicleSummary(Vehicle $vehicle): string
    {
        $bits = array_filter([
            $vehicle->year,
            $vehicle->make,
            $vehicle->model,
            $vehicle->engine_display ?: $vehicle->engine,
            $this->drivetrainLabel($vehicle) !== 'Unknown' ? $this->drivetrainLabel($vehicle) : null,
        ], fn ($v) => filled($v));

        return implode(' ', $bits);
    }

    private function normalizeText(?string $value): ?string
    {
        $clean = VehicleText::clean($value);

        return $clean !== null ? strtolower($clean) : null;
    }
}

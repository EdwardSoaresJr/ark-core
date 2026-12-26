<?php

namespace App\Ark\Operations\Settings;

use App\Ark\Operations\Financial\EstimateTotalsCalculator;
use App\Ark\Operations\PartsPricing\PartsPricingCalculator;
use App\Ark\Operations\PartsPricing\PartsPricingCategoryCatalog;
use App\Ark\Operations\PartsPricing\PartsPricingCommodityClassifier;
use App\Ark\Operations\PartsPricing\PartsPricingConfiguration;
use App\Ark\Operations\PartsPricing\PartsPricingHistoricalSimulator;
use App\Ark\Operations\PartsPricing\PartsPricingMethod;
use App\Ark\Operations\PartsPricing\PartsPricingPresets;
use App\Ark\Operations\PartsPricing\PartsPricingScenarioComparator;
use App\Ark\Operations\PartsPricing\PartsPricingTargetRecommender;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class PartsPricingSettingsController
{
    use Concerns\NormalizesShopPartsMatrices;

    public function __construct(
        private readonly PartsPricingCalculator $calculator,
        private readonly PartsPricingHistoricalSimulator $simulator,
        private readonly PartsPricingTargetRecommender $recommender,
        private readonly PartsPricingScenarioComparator $comparator,
        private readonly ShopFinancialSettingsController $financialSettings,
        private readonly EstimateTotalsCalculator $totals,
        private readonly PartsPricingCommodityClassifier $classifier,
    ) {}

    public function preview(Request $request): JsonResponse
    {
        $matrix = $this->matrixFromRequest($request);
        $errors = $this->calculator->validationErrors($matrix);

        if ($errors !== []) {
            return response()->json(['ok' => false, 'errors' => $errors], 422);
        }

        $cost = $request->validate([
            'acquisition_cost' => ['required', 'numeric', 'min:0', 'max:999999.99'],
            'chart_range' => ['nullable', Rule::in(['inexpensive', 'replacement', 'expensive', 'all'])],
            'include_active' => ['nullable', 'boolean'],
            'reference_points' => ['nullable', 'array', 'max:30'],
            'reference_points.*.cost' => ['nullable', 'numeric', 'min:0'],
            'reference_points.*.sell' => ['nullable', 'numeric', 'min:0'],
        ]);
        $costCents = $this->totals->unitPriceCents($cost['acquisition_cost']);
        $suggestion = $this->calculator->suggest($costCents, $matrix);

        if ($suggestion === null) {
            return response()->json([
                'ok' => false,
                'errors' => ['Enter a positive acquisition cost to preview this pricing method.'],
            ], 422);
        }

        $range = $cost['chart_range'] ?? 'replacement';
        $curve = $this->chartCurve($matrix, $range);
        $baseline = $curve;
        if (($matrix['pricing_method'] ?? null) === PartsPricingMethod::Progressive->value
            && (string) ($matrix['gross_profit_adjustment'] ?? '100.00') !== '100.00') {
            $baseline = $this->chartCurve([
                ...$matrix,
                'gross_profit_adjustment' => '100.00',
            ], $range);
        }

        $activeCurve = [];
        if ($request->boolean('include_active')) {
            $active = ShopSettings::current()->partsMatrixByKey($matrix['key'] ?? null);
            if (is_array($active)) {
                $activeCurve = $this->chartCurve($active, $range);
            }
        }

        $pointPreviews = [];
        foreach (array_values($cost['reference_points'] ?? []) as $index => $point) {
            if (! is_array($point) || ! is_numeric($point['cost'] ?? null)) {
                continue;
            }
            $pointSuggestion = $this->referencePointPreview($point, $matrix);
            if ($pointSuggestion !== null) {
                $pointPreviews[] = [
                    'index' => $index,
                    ...$pointSuggestion,
                ];
            }
        }

        return response()->json([
            'ok' => true,
            'preview' => $suggestion,
            'curve' => $curve,
            'baseline_curve' => $baseline,
            'active_curve' => $activeCurve,
            'chart_range' => $range,
            'point_previews' => $pointPreviews,
            'adjustment_example' => $this->adjustmentExample($matrix),
        ]);
    }

    public function classifyPreview(Request $request): JsonResponse
    {
        $data = $request->validate([
            'description' => ['required', 'string', 'max:240'],
            'matrix_key' => ['nullable', 'string', 'max:80'],
            'category_policies' => ['nullable', 'array'],
        ]);

        $policies = isset($data['category_policies'])
            ? PartsPricingCategoryCatalog::normalizePolicies($data['category_policies'])
            : ShopSettings::current()->categoryPolicyDraft();

        $explained = $this->classifier->explain(
            $data['matrix_key'] ?? null,
            $data['description'],
            [],
            $policies,
        );
        $explained['reason'] = $this->classificationReasonLabel((string) ($explained['reason'] ?? ''));
        $explained['overlaps'] = collect($explained['overlaps'] ?? [])
            ->map(function (array $overlap): array {
                $overlap['reason'] = $this->classificationReasonLabel((string) ($overlap['reason'] ?? ''));

                return $overlap;
            })
            ->all();

        $policy = PartsPricingCategoryCatalog::keyed($policies)[$explained['category']] ?? null;
        $assigned = ShopSettings::current()->partsMatrixByKey($data['matrix_key'] ?? null)
            ?? ShopSettings::current()->defaultPartsMatrix();

        return response()->json([
            'ok' => true,
            'classification' => $explained,
            'category_name' => is_array($policy) ? ($policy['name'] ?? $explained['category']) : 'Unclassified',
            'fallback_rule' => is_array($policy) && PartsPricingCategoryCatalog::appliesOverlay($policy)
                ? $this->policyRuleLabel($policy, $assigned)
                : $this->matrixRuleLabel($assigned),
        ]);
    }

    public function partPreview(Request $request): JsonResponse
    {
        $data = $request->validate([
            'acquisition_cost' => ['required', 'numeric', 'min:0.01', 'max:999999.99'],
            'matrix_key' => ['nullable', 'string', 'max:80'],
            'category_key' => ['nullable', 'string', 'max:80'],
            'description' => ['nullable', 'string', 'max:240'],
            'proposed_matrix' => ['nullable', 'array'],
            'category_policies' => ['nullable', 'array'],
        ]);

        $settings = ShopSettings::current();
        $matrixKey = $data['matrix_key'] ?? $settings->defaultPartsMatrix()['key'];
        $activeMatrix = $settings->partsMatrixByKey($matrixKey) ?? $settings->defaultPartsMatrix();
        $proposedMatrix = isset($data['proposed_matrix'])
            ? $this->matrixFromPayload($data['proposed_matrix'])
            : ($settings->parts_pricing_draft && ($settings->parts_pricing_draft['key'] ?? null) === $matrixKey
                ? $this->matrixFromPayload([...$activeMatrix, ...$settings->parts_pricing_draft])
                : $activeMatrix);

        $costCents = $this->totals->unitPriceCents($data['acquisition_cost']);
        $activePolicies = $settings->categoryPolicies();
        $draftPolicies = isset($data['category_policies'])
            ? PartsPricingCategoryCatalog::normalizePolicies($data['category_policies'])
            : $settings->categoryPolicyDraft();

        $description = $data['description'] ?? null;
        $categoryKey = $data['category_key'] ?? null;
        if ($categoryKey === null && filled($description)) {
            $categoryKey = $this->classifier->classify($matrixKey, $description, [], $draftPolicies)['category'];
        }

        $current = $this->pricedPart($costCents, $activeMatrix, $categoryKey, $description, $activePolicies);
        $proposed = $this->pricedPart($costCents, $proposedMatrix, $categoryKey, $description, $draftPolicies);

        if ($current === null || $proposed === null) {
            return response()->json([
                'ok' => false,
                'errors' => ['Enter a positive acquisition cost to compare this part.'],
            ], 422);
        }

        $delta = $proposed['suggested_price_cents'] - $current['suggested_price_cents'];
        $percent = $current['suggested_price_cents'] > 0
            ? number_format(($delta / $current['suggested_price_cents']) * 100, 2, '.', '')
            : null;

        return response()->json([
            'ok' => true,
            'category' => $categoryKey,
            'current' => $current,
            'proposed' => $proposed,
            'delta_cents' => $delta,
            'delta_percent' => $percent,
        ]);
    }

    public function saveDraft(Request $request, string $matrixKey): JsonResponse
    {
        $draft = $this->validatedDraft($request, $matrixKey);
        $errors = $this->calculator->validationErrors($draft);

        if ($errors !== []) {
            throw ValidationException::withMessages(['parts_pricing' => $errors]);
        }

        $settings = ShopSettings::current();
        $settings->update([
            'parts_pricing_draft' => [
                ...$draft,
                'saved_at' => now()->toIso8601String(),
            ],
        ]);
        ShopSettings::forgetCurrent();

        return response()->json([
            'ok' => true,
            'committed' => true,
            'draft' => ShopSettings::current()->parts_pricing_draft,
            'message' => 'Draft saved. Active pricing is unchanged.',
        ]);
    }

    public function activate(Request $request, string $matrixKey): JsonResponse
    {
        $draft = $this->validatedDraft($request, $matrixKey);
        $errors = $this->calculator->validationErrors($draft);

        if ($errors !== []) {
            throw ValidationException::withMessages(['parts_pricing' => $errors]);
        }

        DB::transaction(function () use ($draft, $matrixKey): void {
            ShopSettings::forgetCurrent();
            $settings = ShopSettings::query()->lockForUpdate()->first() ?? ShopSettings::current();
            ShopSettings::bindCurrent($settings);

            $this->financialSettings->stampLivingRepairOrdersWithCurrentCommercialPricingProfile($settings);
            $this->financialSettings->ensureLivingCommercialProfilesIncludePartsMatrices($settings);
            $this->financialSettings->ensureLivingCommercialProfilesIncludeCategoryPolicies($settings);

            $matrices = collect($settings->parts_matrices ?: ShopSettings::DEFAULT_PARTS_MATRICES)
                ->map(function (array $matrix) use ($draft, $matrixKey): array {
                    if (($matrix['key'] ?? null) !== $matrixKey) {
                        return $matrix;
                    }

                    $revision = max(1, (int) ($matrix['pricing_revision'] ?? 1)) + 1;

                    $activated = [
                        ...$matrix,
                        ...PartsPricingConfiguration::methodFields([
                            ...$draft,
                            'pricing_revision' => $revision,
                        ]),
                    ];

                    if (($draft['pricing_method'] ?? null) === PartsPricingMethod::Matrix->value && filled($draft['rows'] ?? null)) {
                        $activated['rows'] = $draft['rows'];
                    }

                    return $activated;
                })
                ->values()
                ->all();

            $revisions = collect($settings->parts_pricing_revisions ?: [])
                ->prepend([
                    'matrix_key' => $matrixKey,
                    'pricing_method' => $draft['pricing_method'],
                    'pricing_revision' => collect($matrices)->firstWhere('key', $matrixKey)['pricing_revision'] ?? 1,
                    'activated_at' => now()->toIso8601String(),
                    'configuration' => $draft,
                ])
                ->take(20)
                ->values()
                ->all();

            $settings->update([
                'parts_matrices' => $this->normalizePartsMatrices($matrices, $settings->defaultPartsMatrix()['key']),
                'parts_pricing_draft' => null,
                'parts_pricing_revisions' => $revisions,
                'commercial_pricing_profile_version' => max(1, (int) ($settings->commercial_pricing_profile_version ?? 0) + 1),
            ]);
            ShopSettings::forgetCurrent();
        });

        return response()->json([
            'ok' => true,
            'committed' => true,
            'parts_matrices' => ShopSettings::current()->partsMatrices(),
            'message' => 'Pricing method activated for new work. Existing repair orders keep their stored prices.',
        ]);
    }

    public function simulate(Request $request): JsonResponse
    {
        $data = $request->validate([
            'from' => ['required', 'date'],
            'to' => ['required', 'date', 'after_or_equal:from'],
            'reprice_overrides' => ['nullable', 'boolean'],
            'population' => ['nullable', Rule::in(['completed_sold', 'posted_sales', 'payment_based'])],
            'matrix' => ['required', 'array'],
        ]);

        $matrix = $this->matrixFromPayload($data['matrix']);
        $result = $this->simulator->simulate(
            Carbon::parse($data['from'])->startOfDay(),
            Carbon::parse($data['to'])->endOfDay(),
            $matrix,
            [
                'reprice_overrides' => (bool) ($data['reprice_overrides'] ?? true),
                'population' => $data['population'] ?? 'completed_sold',
            ],
        );

        return response()->json($result, ($result['ok'] ?? false) ? 200 : 422);
    }

    public function compare(Request $request): JsonResponse
    {
        $data = $request->validate([
            'from' => ['required', 'date'],
            'to' => ['required', 'date', 'after_or_equal:from'],
            'reprice_overrides' => ['nullable', 'boolean'],
            'population' => ['nullable', Rule::in(['completed_sold', 'posted_sales', 'payment_based'])],
            'matrix_key' => ['nullable', 'string'],
            'progressive_points' => ['nullable', 'array', 'max:30'],
            'progressive_points.*.cost' => ['nullable', 'numeric', 'min:0'],
            'progressive_points.*.sell' => ['nullable', 'numeric', 'min:0'],
            'gross_profit_adjustment' => ['nullable', 'numeric', 'min:50', 'max:150'],
            'target_gross_margin' => ['nullable', 'numeric', 'min:0', 'max:99.99'],
            'blended_target_margin' => ['nullable', 'numeric', 'min:0', 'max:99.99'],
            'blended_scope' => ['nullable', Rule::in(['repriceable_retail', 'entire_population'])],
            'include_low_confidence' => ['nullable', 'boolean'],
            'category_policies' => ['nullable', 'array'],
        ]);

        $categoryPolicies = isset($data['category_policies'])
            ? PartsPricingCategoryCatalog::normalizePolicies($data['category_policies'])
            : ShopSettings::current()->categoryPolicyDraft();

        $result = $this->comparator->compare(
            Carbon::parse($data['from'])->startOfDay(),
            Carbon::parse($data['to'])->endOfDay(),
            [
                'population' => $data['population'] ?? 'completed_sold',
                'reprice_overrides' => (bool) ($data['reprice_overrides'] ?? true),
                'matrix_key' => $data['matrix_key'] ?? null,
                'progressive_points' => $data['progressive_points'] ?? null,
                'gross_profit_adjustment' => isset($data['gross_profit_adjustment']) ? (string) $data['gross_profit_adjustment'] : null,
                'target_gross_margin' => isset($data['target_gross_margin']) ? (string) $data['target_gross_margin'] : null,
                'blended_target_margin' => isset($data['blended_target_margin']) ? (string) $data['blended_target_margin'] : '40.00',
                'blended_scope' => $data['blended_scope'] ?? 'entire_population',
                'include_low_confidence' => (bool) ($data['include_low_confidence'] ?? false),
                'category_policies' => $categoryPolicies,
            ],
        );

        return response()->json($result, ($result['ok'] ?? false) ? 200 : 422);
    }

    public function saveCategoryDraft(Request $request): JsonResponse
    {
        $policies = $this->validatedCategoryPolicies($request);
        $settings = ShopSettings::current();
        $settings->update([
            'parts_category_pricing_draft' => [
                'policies' => $policies,
                'saved_at' => now()->toIso8601String(),
            ],
        ]);
        ShopSettings::forgetCurrent();

        return response()->json([
            'ok' => true,
            'committed' => true,
            'draft' => ShopSettings::current()->parts_category_pricing_draft,
            'policies' => ShopSettings::current()->categoryPolicyDraft(),
            'message' => 'Category pricing draft saved. Active pricing is unchanged.',
        ]);
    }

    public function activateCategoryPolicies(Request $request): JsonResponse
    {
        $policies = $this->validatedCategoryPolicies($request);

        DB::transaction(function () use ($policies): void {
            ShopSettings::forgetCurrent();
            $settings = ShopSettings::query()->lockForUpdate()->first() ?? ShopSettings::current();
            ShopSettings::bindCurrent($settings);

            $this->financialSettings->stampLivingRepairOrdersWithCurrentCommercialPricingProfile($settings);
            $this->financialSettings->ensureLivingCommercialProfilesIncludePartsMatrices($settings);
            $this->financialSettings->ensureLivingCommercialProfilesIncludeCategoryPolicies($settings);

            $revisions = collect($settings->parts_category_pricing_revisions ?: [])
                ->prepend([
                    'activated_at' => now()->toIso8601String(),
                    'policies' => $policies,
                ])
                ->take(20)
                ->values()
                ->all();

            $settings->update([
                'parts_category_policies' => $policies,
                'parts_category_pricing_draft' => null,
                'parts_category_pricing_revisions' => $revisions,
                'commercial_pricing_profile_version' => max(1, (int) ($settings->commercial_pricing_profile_version ?? 0) + 1),
            ]);
            ShopSettings::forgetCurrent();
        });

        return response()->json([
            'ok' => true,
            'committed' => true,
            'policies' => ShopSettings::current()->categoryPolicies(),
            'message' => 'Category pricing activated for new work. Existing repair orders keep their stored prices.',
        ]);
    }

    public function recommend(Request $request): JsonResponse
    {
        $data = $request->validate([
            'from' => ['required', 'date'],
            'to' => ['required', 'date', 'after_or_equal:from'],
            'target_margin' => ['required', 'numeric', 'min:0', 'max:99.99'],
            'scope' => ['required', Rule::in(['repriceable_retail', 'entire_population'])],
            'reprice_overrides' => ['nullable', 'boolean'],
            'matrix' => ['required', 'array'],
        ]);

        $result = $this->recommender->recommend(
            Carbon::parse($data['from'])->startOfDay(),
            Carbon::parse($data['to'])->endOfDay(),
            $this->matrixFromPayload($data['matrix']),
            (string) $data['target_margin'],
            $data['scope'],
            (bool) ($data['reprice_overrides'] ?? true),
        );

        if (($result['ok'] ?? false) === true && isset($result['draft'])) {
            ShopSettings::current()->update(['parts_pricing_draft' => $result['draft']]);
            ShopSettings::forgetCurrent();
        }

        return response()->json($result, ($result['ok'] ?? false) ? 200 : 422);
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function validatedCategoryPolicies(Request $request): array
    {
        $data = $request->validate([
            'policies' => ['required', 'array', 'min:1'],
            'policies.*.key' => ['required', 'string', 'max:80'],
            'policies.*.name' => ['nullable', 'string', 'max:120'],
            'policies.*.enabled' => ['nullable', 'boolean'],
            'policies.*.policy' => ['nullable', 'string', Rule::in(PartsPricingCategoryCatalog::policyMethods())],
            'policies.*.assigned_matrix_key' => ['nullable', 'string', 'max:80'],
            'policies.*.match_matrix_keys' => ['nullable'],
            'policies.*.classification_keywords' => ['nullable'],
            'policies.*.include_low_confidence' => ['nullable', 'boolean'],
            'policies.*.markup_percentage' => ['nullable', 'numeric', 'min:0', 'max:400'],
            'policies.*.rows' => ['nullable', 'array'],
            'policies.*.target_gross_margin' => ['nullable', 'numeric', 'min:0', 'max:99.99'],
            'policies.*.progressive_points' => ['nullable', 'array', 'max:30'],
            'policies.*.gross_profit_adjustment' => ['nullable', 'numeric', 'min:50', 'max:150'],
            'policies.*.custom' => ['nullable', 'boolean'],
            'policies.*.archived' => ['nullable', 'boolean'],
            'policies.*.system' => ['nullable', 'boolean'],
        ]);

        $policies = PartsPricingCategoryCatalog::normalizePolicies($data['policies']);
        $incomingKeys = collect($policies)->pluck('key')->all();
        foreach (ShopSettings::current()->categoryPolicies() ?? [] as $activePolicy) {
            if (($activePolicy['custom'] ?? false) !== true) {
                continue;
            }
            if (! in_array($activePolicy['key'], $incomingKeys, true)) {
                throw ValidationException::withMessages([
                    'parts_category_pricing' => [($activePolicy['name'] ?? $activePolicy['key']).' is an active shop category. Archive it instead of deleting it so historical references stay intact.'],
                ]);
            }
        }
        $errors = [];
        foreach ($policies as $policy) {
            if (! PartsPricingCategoryCatalog::appliesOverlay($policy)) {
                continue;
            }
            if (($policy['policy'] ?? '') === PartsPricingCategoryCatalog::POLICY_PRESERVE_HISTORICAL) {
                continue;
            }
            $matrix = PartsPricingCategoryCatalog::calculatorMatrix($policy, [
                'key' => $policy['key'],
                'name' => $policy['name'],
                'rows' => $policy['rows'] ?? [],
            ]);
            foreach ($this->calculator->validationErrors($matrix) as $error) {
                $errors[] = ($policy['name'] ?? $policy['key']).': '.$error;
            }
        }

        if ($errors !== []) {
            throw ValidationException::withMessages(['parts_category_pricing' => $errors]);
        }

        return $policies;
    }

    /**
     * @return array<string, mixed>
     */
    private function validatedDraft(Request $request, string $matrixKey): array
    {
        $data = $request->validate([
            'pricing_method' => ['required', Rule::enum(PartsPricingMethod::class)],
            'target_gross_margin' => ['nullable', 'numeric', 'min:0', 'max:99.99'],
            'progressive_points' => ['nullable', 'array', 'max:30'],
            'progressive_points.*.cost' => ['nullable', 'numeric', 'min:0'],
            'progressive_points.*.sell' => ['nullable', 'numeric', 'min:0'],
            'gross_profit_adjustment' => ['nullable', 'numeric', 'min:50', 'max:150'],
            'rows' => ['nullable', 'array'],
            'rows.*.min_cost' => ['nullable', 'numeric', 'min:0'],
            'rows.*.max_cost' => ['nullable', 'numeric', 'min:0'],
            'rows.*.markup_percentage' => ['nullable', 'numeric', 'min:0'],
            'rows.*.sort_order' => ['nullable', 'integer', 'min:1'],
            'preset_key' => ['nullable', 'string', Rule::in(PartsPricingPresets::acceptedKeys())],
        ]);

        $matrix = ShopSettings::current()->partsMatrixByKey($matrixKey);
        abort_unless(is_array($matrix), 404);

        if (filled($data['preset_key'] ?? null) && ($data['pricing_method'] ?? null) === PartsPricingMethod::Progressive->value) {
            $preset = PartsPricingPresets::find($data['preset_key']);
            $data['progressive_points'] = $data['progressive_points'] ?? $preset['points'] ?? [];
        }

        if (($data['pricing_method'] ?? null) === PartsPricingMethod::Matrix->value && empty($data['rows'])) {
            $data['rows'] = $matrix['rows'] ?? [];
        }

        return $this->matrixFromPayload([
            ...$matrix,
            ...$data,
            'key' => $matrixKey,
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function matrixFromRequest(Request $request): array
    {
        $data = $request->validate([
            'matrix' => ['required', 'array'],
            'matrix.key' => ['nullable', 'string'],
            'matrix.name' => ['nullable', 'string'],
            'matrix.pricing_method' => ['required', Rule::enum(PartsPricingMethod::class)],
            'matrix.rows' => ['nullable', 'array'],
            'matrix.target_gross_margin' => ['nullable', 'numeric'],
            'matrix.progressive_points' => ['nullable', 'array'],
            'matrix.gross_profit_adjustment' => ['nullable', 'numeric'],
            'matrix.extrapolation' => ['nullable', 'string'],
        ]);

        return $this->matrixFromPayload($data['matrix']);
    }

    /**
     * @param  array<string, mixed>  $matrix
     * @return array<string, mixed>
     */
    private function matrixFromPayload(array $matrix): array
    {
        $stored = ShopSettings::current()->partsMatrixByKey($matrix['key'] ?? null) ?? [];

        return [
            ...$stored,
            ...$matrix,
            'rows' => $matrix['rows'] ?? $stored['rows'] ?? [],
            ...PartsPricingConfiguration::methodFields([...$stored, ...$matrix]),
        ];
    }

    /**
     * Representative $100 example from the current curve.
     * Original uses a 100% gross profit adjustment. Adjusted uses the entered adjustment.
     *
     * @param  array<string, mixed>  $matrix
     * @return array<string, mixed>|null
     */
    private function adjustmentExample(array $matrix): ?array
    {
        if (($matrix['pricing_method'] ?? null) !== PartsPricingMethod::Progressive->value) {
            return null;
        }

        $costCents = 10000;
        $original = $this->calculator->suggest($costCents, [
            ...$matrix,
            'gross_profit_adjustment' => '100.00',
        ]);
        $adjusted = $this->calculator->suggest($costCents, $matrix);

        if ($original === null || $adjusted === null) {
            return null;
        }

        return [
            'acquisition_cost_cents' => $costCents,
            'adjustment' => (string) ($matrix['gross_profit_adjustment'] ?? '100.00'),
            'original' => [
                'suggested_price_cents' => $original['suggested_price_cents'],
                'gross_profit_cents' => $original['gross_profit_cents'],
                'margin_percentage' => $original['margin_percentage'],
            ],
            'adjusted' => [
                'suggested_price_cents' => $adjusted['suggested_price_cents'],
                'gross_profit_cents' => $adjusted['gross_profit_cents'],
                'margin_percentage' => $adjusted['margin_percentage'],
            ],
        ];
    }

    /**
     * @param  array<string, mixed>  $matrix
     * @return list<array<string, mixed>>
     */
    private function chartCurve(array $matrix, string $range): array
    {
        $curve = [];
        foreach ($this->chartSamples($matrix, $range) as $sample) {
            $point = $this->calculator->suggest($sample, $matrix);
            if ($point === null) {
                continue;
            }
            $curve[] = [
                'cost_cents' => $sample,
                'sell_cents' => $point['suggested_price_cents'],
                'gross_profit_cents' => $point['gross_profit_cents'],
                'margin' => $point['margin_percentage'],
                'markup' => $point['markup_percentage'],
            ];
        }

        return $curve;
    }

    /**
     * @param  array<string, mixed>  $matrix
     * @return list<int>
     */
    private function chartSamples(array $matrix, string $range): array
    {
        [$min, $max, $steps] = match ($range) {
            'inexpensive' => [100, 2500, 24],
            'expensive' => [25000, 500000, 24],
            'all' => [100, 500000, 36],
            default => [2500, 25000, 24],
        };

        $samples = [];
        for ($index = 0; $index <= $steps; $index++) {
            $samples[] = (int) round($min + (($max - $min) * ($index / $steps)));
        }

        foreach ($matrix['rows'] ?? [] as $row) {
            if (! is_array($row)) {
                continue;
            }
            foreach (['min_cost', 'max_cost'] as $field) {
                if (! filled($row[$field] ?? null)) {
                    continue;
                }
                $cents = $this->totals->unitPriceCents($row[$field]);
                if ($cents >= $min && $cents <= $max) {
                    $samples[] = $cents;
                    if ($field === 'max_cost' && $cents + 1 <= $max) {
                        $samples[] = $cents + 1;
                    }
                }
            }
        }

        foreach ($matrix['progressive_points'] ?? [] as $point) {
            if (! is_array($point) || ! filled($point['cost'] ?? null)) {
                continue;
            }
            $cents = $this->totals->unitPriceCents($point['cost']);
            if ($cents >= $min && $cents <= $max && $cents > 0) {
                $samples[] = $cents;
            }
        }

        $samples = array_values(array_unique(array_filter($samples, fn (int $cents): bool => $cents > 0)));
        sort($samples);

        return $samples;
    }

    /**
     * @param  array<string, mixed>  $matrix
     * @param  list<array<string, mixed>>  $policies
     * @return array<string, mixed>|null
     */
    private function pricedPart(
        int $costCents,
        array $matrix,
        ?string $categoryKey,
        ?string $description,
        array $policies,
    ): ?array {
        $resolvedMatrix = $matrix;
        $rule = $this->matrixRuleLabel($matrix);
        $applied = false;

        if (! filled($categoryKey) && filled($description)) {
            $categoryKey = $this->classifier->classify(
                isset($matrix['key']) ? (string) $matrix['key'] : null,
                $description,
                [],
                $policies,
            )['category'];
        }

        if (filled($categoryKey) && $categoryKey !== PartsPricingCommodityClassifier::UNCLASSIFIED) {
            $policy = PartsPricingCategoryCatalog::keyed($policies)[$categoryKey] ?? null;
            if (is_array($policy) && PartsPricingCategoryCatalog::appliesOverlay($policy)
                && ($policy['policy'] ?? '') !== PartsPricingCategoryCatalog::POLICY_PRESERVE_HISTORICAL) {
                $resolvedMatrix = PartsPricingCategoryCatalog::calculatorMatrix($policy, $matrix);
                $rule = $this->policyRuleLabel($policy, $matrix);
                $applied = true;
            }
        }

        $suggestion = $this->calculator->suggest($costCents, $resolvedMatrix);
        if ($suggestion === null) {
            return null;
        }

        return [
            ...$suggestion,
            'category_policy_applied' => $applied,
            'rule' => $rule,
        ];
    }

    /**
     * @param  array<string, mixed>  $point
     * @param  array<string, mixed>  $matrix
     * @return array<string, mixed>|null
     */
    private function referencePointPreview(array $point, array $matrix): ?array
    {
        $costCents = $this->totals->unitPriceCents($point['cost']);
        $suggestion = $this->calculator->suggest($costCents, $matrix);
        if ($suggestion !== null) {
            return $suggestion;
        }

        if ($costCents !== 0 || ! is_numeric($point['sell'] ?? null)) {
            return null;
        }

        $baselineSellCents = $this->totals->unitPriceCents($point['sell']);
        $sellCents = $this->calculator->applyGrossProfitAdjustment(
            0,
            $baselineSellCents,
            (string) ($matrix['gross_profit_adjustment'] ?? '100.00'),
        );

        return [
            'matrix_key' => (string) ($matrix['key'] ?? ''),
            'matrix_name' => (string) ($matrix['name'] ?? ''),
            'pricing_method' => (string) ($matrix['pricing_method'] ?? PartsPricingMethod::Matrix->value),
            'pricing_revision' => (int) ($matrix['pricing_revision'] ?? 1),
            'markup_percentage' => null,
            'margin_percentage' => $sellCents > 0 ? round((($sellCents - $costCents) / $sellCents) * 100, 2) : null,
            'suggested_price_cents' => $sellCents,
            'gross_profit_cents' => $sellCents - $costCents,
            'acquisition_cost_cents' => $costCents,
        ];
    }

    private function classificationReasonLabel(string $reason): string
    {
        if (str_starts_with($reason, '/') || str_contains($reason, '\\b')) {
            return 'the part description matched this category';
        }

        return match ($reason) {
            'pricing_matrix_key=fluids' => 'the part is assigned to the fluids pricing group',
            'pricing_matrix_key=filters' => 'the part is assigned to the filters pricing group',
            'filters matrix is not a fluids overlay' => 'the filters group does not treat this as a fluid',
            'warranty-no-markup matrix preserved' => 'warranty pricing stays on the assigned group',
            'structured supplier metadata' => 'supplier details identified this category',
            'filter description' => 'the description identifies a filter',
            'high-cost assembly description' => 'the description identifies a high-cost assembly',
            'ambiguous commodity description' => 'the description is ambiguous, so no category rule applies',
            'empty description' => 'no description was entered',
            'no commodity pattern matched' => 'no category rule matched this description',
            'custom category matrix assignment' => 'a shop category is assigned to this pricing group',
            default => $reason,
        };
    }

    /**
     * @param  array<string, mixed>  $matrix
     */
    private function matrixRuleLabel(array $matrix): string
    {
        $method = $matrix['pricing_method'] ?? PartsPricingMethod::Matrix->value;
        $name = $matrix['name'] ?? 'Pricing group';

        return match ($method) {
            PartsPricingMethod::TargetGrossMargin->value => $name.' · Target Gross Margin'.(filled($matrix['target_gross_margin'] ?? null) ? ' · '.$matrix['target_gross_margin'].'%' : ''),
            PartsPricingMethod::Progressive->value => $name.' · Progressive Pricing'.(filled($matrix['gross_profit_adjustment'] ?? null) ? ' · '.$matrix['gross_profit_adjustment'].'% gross profit adjustment' : ''),
            default => $name.' · Parts Matrix',
        };
    }

    /**
     * @param  array<string, mixed>  $policy
     * @param  array<string, mixed>  $assignedMatrix
     */
    private function policyRuleLabel(array $policy, array $assignedMatrix): string
    {
        $name = $policy['name'] ?? $policy['key'] ?? 'Category';
        $method = $policy['policy'] ?? PartsPricingCategoryCatalog::POLICY_INHERIT;

        return match ($method) {
            PartsPricingCategoryCatalog::POLICY_MATRIX => $name.' · '.(($policy['rows'][0]['markup_percentage'] ?? $policy['markup_percentage'] ?? null) ? (($policy['rows'][0]['markup_percentage'] ?? $policy['markup_percentage']).'% markup') : 'Parts Matrix'),
            PartsPricingCategoryCatalog::POLICY_TARGET_GROSS_MARGIN => $name.' · Target Gross Margin'.(filled($policy['target_gross_margin'] ?? null) ? ' · '.$policy['target_gross_margin'].'%' : ''),
            PartsPricingCategoryCatalog::POLICY_PROGRESSIVE => $name.' · Progressive Pricing'.(filled($policy['gross_profit_adjustment'] ?? null) ? ' · '.$policy['gross_profit_adjustment'].'% gross profit adjustment' : ''),
            PartsPricingCategoryCatalog::POLICY_PRESERVE_HISTORICAL => $name.' · Preserve Historical Prices',
            default => $name.' · Use assigned pricing rule · '.$this->matrixRuleLabel($assignedMatrix),
        };
    }
}

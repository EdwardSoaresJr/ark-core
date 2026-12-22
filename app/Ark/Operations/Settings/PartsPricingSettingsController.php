<?php

namespace App\Ark\Operations\Settings;

use App\Ark\Operations\Financial\EstimateTotalsCalculator;
use App\Ark\Operations\PartsPricing\PartsPricingCalculator;
use App\Ark\Operations\PartsPricing\PartsPricingCategoryCatalog;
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
        ]);
        $costCents = $this->totals->unitPriceCents($cost['acquisition_cost']);
        $suggestion = $this->calculator->suggest($costCents, $matrix);

        if ($suggestion === null) {
            return response()->json([
                'ok' => false,
                'errors' => ['Enter a positive acquisition cost to preview this pricing method.'],
            ], 422);
        }

        $curve = [];
        foreach ([100, 500, 1000, 2500, 5000, 10000, 25000, 50000, 100000, 250000, 500000] as $sample) {
            $point = $this->calculator->suggest($sample, $matrix);
            if ($point !== null) {
                $curve[] = [
                    'cost_cents' => $sample,
                    'sell_cents' => $point['suggested_price_cents'],
                    'margin' => $point['margin_percentage'],
                ];
            }
        }

        return response()->json([
            'ok' => true,
            'preview' => $suggestion,
            'curve' => $curve,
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

                    return [
                        ...$matrix,
                        ...PartsPricingConfiguration::methodFields([
                            ...$draft,
                            'pricing_revision' => $revision,
                        ]),
                    ];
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
        ]);

        $policies = PartsPricingCategoryCatalog::normalizePolicies($data['policies']);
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
            'preset_key' => ['nullable', 'string', Rule::in(array_keys(PartsPricingPresets::all()))],
        ]);

        $matrix = ShopSettings::current()->partsMatrixByKey($matrixKey);
        abort_unless(is_array($matrix), 404);

        if (filled($data['preset_key'] ?? null) && ($data['pricing_method'] ?? null) === PartsPricingMethod::Progressive->value) {
            $preset = PartsPricingPresets::find($data['preset_key']);
            $data['progressive_points'] = $data['progressive_points'] ?? $preset['points'] ?? [];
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
}

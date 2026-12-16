<?php

namespace App\Ark\Operations\WorkTemplates;

use App\Ark\Operations\RepairOrders\RecommendationIntent;
use App\Ark\Operations\RepairOrders\RecommendationPriority;
use App\Ark\Operations\RepairOrders\RepairOrderLineType;
use App\Ark\Runtime\Authorization\CannedJobCatalogAccess;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * Catalog create, duplicate, identity-safe update, retire, and restore.
 */
final class WorkTemplateSettingsController
{
    public function __construct(
        private readonly CannedJobCatalogWriter $writer,
    ) {}

    public function store(Request $request): View|RedirectResponse
    {
        abort_unless(CannedJobCatalogAccess::canCreate($request->user()), 403);

        $payload = $this->validated($request);
        $this->writer->assertCreateMoneyAllowed($payload['lines'], $request->user());

        if (CannedJobCatalogAccess::requiresCreateReview($request->user()) && ! $request->boolean('review_confirmed')) {
            return view('operations.canned-jobs.review', [
                'payload' => $payload,
                'storeAction' => $this->storeAction($request),
            ]);
        }

        $template = $this->writer->create($payload, $request->user());

        $status = CannedJobCatalogAccess::canManage($request->user())
            ? 'Canned job saved.'
            : 'Canned job saved. Editing it requires Manage canned jobs.';

        return $this->afterWrite($request, $template, $status);
    }

    public function update(Request $request, WorkTemplate $workTemplate): RedirectResponse
    {
        abort_unless(CannedJobCatalogAccess::canManage($request->user()), 403);

        $payload = $this->validated($request, updating: true);
        $template = $this->writer->update($workTemplate, $payload, $request->user());

        return $this->afterWrite($request, $template, 'Canned job updated.');
    }

    public function duplicate(Request $request, WorkTemplate $workTemplate): View|RedirectResponse
    {
        abort_unless(CannedJobCatalogAccess::canCreate($request->user()), 403);

        if (CannedJobCatalogAccess::requiresCreateReview($request->user()) && ! $request->boolean('review_confirmed')) {
            $workTemplate->loadMissing('lines');
            $copyMoney = CannedJobCatalogAccess::canPrice($request->user());

            return view('operations.canned-jobs.review', [
                'payload' => [
                    'title' => $workTemplate->title.' (copy)',
                    'description' => $workTemplate->description,
                    'internal_note' => $workTemplate->internal_note,
                    'recommendation_intent' => $workTemplate->recommendationIntent()?->value,
                    'recommendation_priority' => $workTemplate->recommendationPriority()?->value,
                    'information_only' => $workTemplate->isInformationOnly(),
                    'lines' => $workTemplate->lines->map(fn ($line) => [
                        'type' => $line->type->value,
                        'description' => $line->description,
                        'quantity' => $line->quantity,
                        'unit_price' => $copyMoney && $line->unit_price_cents !== null
                            ? number_format($line->unit_price_cents / 100, 2, '.', '')
                            : null,
                        'part_cost' => $copyMoney && $line->part_cost_cents !== null
                            ? number_format($line->part_cost_cents / 100, 2, '.', '')
                            : null,
                    ])->all(),
                ],
                'storeAction' => $request->routeIs('operations.canned-jobs.*')
                    ? route('operations.canned-jobs.duplicate', $workTemplate)
                    : route('operations.settings.shop.work-templates.duplicate', $workTemplate),
            ]);
        }

        $copy = $this->writer->duplicate($workTemplate, $request->user());
        $status = CannedJobCatalogAccess::canPrice($request->user())
            ? 'Canned job duplicated.'
            : 'This copy keeps the work steps. Catalog prices stay blank until someone with catalog pricing authority sets them.';

        if (CannedJobCatalogAccess::requiresCreateReview($request->user())) {
            $status .= ' Editing it requires Manage canned jobs.';
        }

        return $this->afterWrite($request, $copy, $status);
    }

    public function retire(Request $request, WorkTemplate $workTemplate): RedirectResponse
    {
        abort_unless(CannedJobCatalogAccess::canManage($request->user()), 403);

        $workTemplate->retire();

        return $this->afterWrite($request, $workTemplate, 'Canned job retired.');
    }

    public function restore(Request $request, WorkTemplate $workTemplate): RedirectResponse
    {
        abort_unless(CannedJobCatalogAccess::canManage($request->user()), 403);

        $workTemplate->restoreFromRetirement();

        return $this->afterWrite($request, $workTemplate, 'Canned job restored.');
    }

    /**
     * @return array{title: string, description: ?string, internal_note: ?string, recommendation_intent: ?string, recommendation_priority: ?string, information_only: bool, updated_at?: string, lines: list<array<string, mixed>>}
     */
    public function validated(Request $request, bool $updating = false): array
    {
        $rules = [
            'title' => ['required', 'string', 'max:191'],
            'description' => ['nullable', 'string', 'max:1000'],
            'internal_note' => ['nullable', 'string', 'max:2000'],
            'recommendation_intent' => ['nullable', 'string', 'max:32'],
            'recommendation_posture' => ['nullable', Rule::in(['must_do', 'should_do', 'could_do', 'information_only'])],
            'review_confirmed' => ['nullable', 'boolean'],
            'lines' => ['required', 'array', 'min:1'],
            'lines.*.type' => ['required', Rule::in([
                RepairOrderLineType::Labor->value,
                RepairOrderLineType::Part->value,
                RepairOrderLineType::Fee->value,
                RepairOrderLineType::Note->value,
            ])],
            'lines.*.description' => ['required', 'string', 'max:2000'],
            'lines.*.quantity' => ['nullable', 'numeric', 'min:0', 'max:99999.99'],
            'lines.*.unit_price' => ['nullable', 'string', 'max:32'],
            'lines.*.part_cost' => ['nullable', 'string', 'max:32'],
        ];

        if ($updating) {
            $rules['updated_at'] = ['required', 'string', 'max:64'];
            $rules['lock_version'] = ['required', 'integer', 'min:1'];
            $rules['lines.*.id'] = ['nullable', 'integer', 'min:1'];
        }

        $data = $request->validate($rules);
        $assignment = $this->assignment($data);
        $inputLines = array_values($request->input('lines', []));
        $lines = [];

        foreach (array_values($data['lines']) as $index => $row) {
            $input = is_array($inputLines[$index] ?? null) ? $inputLines[$index] : [];
            $line = [
                'type' => $row['type'],
                'description' => $row['description'],
                'quantity' => $row['quantity'] ?? null,
            ];

            if (array_key_exists('id', $input)) {
                $line['id'] = $input['id'];
            }
            if (array_key_exists('unit_price', $input)) {
                $line['unit_price'] = $input['unit_price'];
            }
            if (array_key_exists('part_cost', $input)) {
                $line['part_cost'] = $input['part_cost'];
            }

            $lines[] = $line;
        }

        $payload = [
            'title' => trim($data['title']),
            'description' => filled($data['description'] ?? null) ? trim((string) $data['description']) : null,
            'internal_note' => filled($data['internal_note'] ?? null) ? trim((string) $data['internal_note']) : null,
            'recommendation_intent' => $assignment['recommendation_intent'],
            'recommendation_priority' => $assignment['recommendation_priority'],
            'recommendation_posture' => $data['recommendation_posture'] ?? null,
            'information_only' => $assignment['information_only'],
            'lines' => $lines,
        ];

        if ($updating) {
            $payload['updated_at'] = (string) $data['updated_at'];
            $payload['lock_version'] = (int) $data['lock_version'];
        }

        return $payload;
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array{recommendation_intent: ?string, recommendation_priority: ?string, information_only: bool}
     */
    private function assignment(array $data): array
    {
        $semantic = RecommendationIntent::trySemantic(isset($data['recommendation_intent']) ? (string) $data['recommendation_intent'] : null);
        $posture = isset($data['recommendation_posture']) ? (string) $data['recommendation_posture'] : '';

        if ($posture === '' && $semantic === null) {
            $legacy = isset($data['recommendation_intent']) ? (string) $data['recommendation_intent'] : '';
            if (RecommendationPriority::isHistoricalInformationOnly($legacy)) {
                return [
                    'recommendation_intent' => null,
                    'recommendation_priority' => null,
                    'information_only' => true,
                ];
            }

            $priority = RecommendationPriority::fromHistoricalIntent($legacy);

            return [
                'recommendation_intent' => null,
                'recommendation_priority' => $priority?->value,
                'information_only' => false,
            ];
        }

        if ($posture === 'information_only') {
            return [
                'recommendation_intent' => $semantic?->value,
                'recommendation_priority' => null,
                'information_only' => true,
            ];
        }

        return [
            'recommendation_intent' => $semantic?->value ?? RecommendationIntent::Maintenance->value,
            'recommendation_priority' => $posture !== '' ? $posture : null,
            'information_only' => false,
        ];
    }

    private function afterWrite(Request $request, WorkTemplate $template, string $status): RedirectResponse
    {
        if ($request->routeIs('operations.canned-jobs.*')) {
            return redirect()
                ->route('operations.canned-jobs.show', $template)
                ->with('status', $status);
        }

        return redirect()
            ->route('operations.settings.shop.edit', ['section' => 'workflow', 'workflow-tab' => 'saved-work'])
            ->with('status', $status);
    }

    private function storeAction(Request $request): string
    {
        return $request->routeIs('operations.canned-jobs.*')
            ? route('operations.canned-jobs.store')
            : route('operations.settings.shop.work-templates.store');
    }
}

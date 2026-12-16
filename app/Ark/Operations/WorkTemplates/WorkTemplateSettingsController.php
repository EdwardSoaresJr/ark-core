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
        private readonly CannedJobCreateReview $review,
    ) {}

    public function store(Request $request): View|RedirectResponse
    {
        abort_unless(CannedJobCatalogAccess::canCreate($request->user()), 403);

        $payload = $this->validated($request);
        $this->writer->assertCreateMoneyAllowed($payload['lines'], $request->user());
        CatalogMoney::assertLines($payload['lines']);

        if (CannedJobCatalogAccess::requiresCreateReview($request->user())) {
            if ($this->review->hasToken($request)) {
                $this->review->consume($request, $payload, 'create');
            } else {
                WorkTemplateCategoryCatalog::resolveNewAssignment($payload['category_id'] ?? null);
                $this->review->rememberDraft($request, $payload, 'create');

                return view('operations.canned-jobs.review', [
                    'payload' => $payload,
                    'storeAction' => $this->storeAction($request),
                    'reviewToken' => $this->review->issue($request, $payload, 'create'),
                    'categoryLabel' => $this->categoryLabel($payload['category_id'] ?? null),
                    'backUrl' => route('operations.canned-jobs.create', ['resume' => 1]),
                ]);
            }
        }

        if (CannedJobCatalogAccess::requiresCreateReview($request->user())) {
            WorkTemplateCategoryCatalog::resolveNewAssignment($payload['category_id'] ?? null);
        }

        $template = $this->writer->create($payload, $request->user());
        $this->review->clearDraft($request);

        $status = CannedJobCatalogAccess::canManage($request->user())
            ? 'Canned job saved.'
            : 'Canned job saved. Editing it requires Manage canned jobs.';

        return $this->afterWrite($request, $template, $status);
    }

    public function update(Request $request, WorkTemplate $workTemplate): RedirectResponse
    {
        abort_unless(CannedJobCatalogAccess::canManage($request->user()), 403);

        $payload = $this->validated($request, updating: true);
        CatalogMoney::assertLines($payload['lines']);
        $template = $this->writer->update($workTemplate, $payload, $request->user());

        return $this->afterWrite($request, $template, 'Canned job updated.');
    }

    public function duplicate(Request $request, WorkTemplate $workTemplate): View|RedirectResponse
    {
        abort_unless(CannedJobCatalogAccess::canCreate($request->user()), 403);

        $expectedLockVersion = null;
        $expectedUpdatedAt = null;

        $categorySubmitted = $request->exists('category_id');
        $categoryId = $request->input('category_id');

        if (CannedJobCatalogAccess::requiresCreateReview($request->user())) {
            $payload = $this->duplicateReviewPayload($workTemplate, $request->user(), $categorySubmitted ? $categoryId : null);

            if ($this->review->hasToken($request)) {
                $confirmed = $this->validated($request);
                CatalogMoney::assertLines($confirmed['lines']);
                $state = $this->review->consume($request, $confirmed, 'duplicate', $workTemplate->fresh());
                $expectedLockVersion = (int) ($state['lock_version'] ?? 0);
                $expectedUpdatedAt = is_string($state['updated_at'] ?? null) ? $state['updated_at'] : null;
                $categorySubmitted = true;
                $categoryId = $confirmed['category_id'] ?? null;
            } else {
                WorkTemplateCategoryCatalog::resolveNewAssignment($payload['category_id'] ?? null);
                $this->review->rememberDraft($request, $payload, 'duplicate', $workTemplate);
                $backUrl = route('operations.canned-jobs.show', $workTemplate);
                $backUrl .= (str_contains($backUrl, '?') ? '&' : '?').http_build_query([
                    'duplicate_category' => $payload['category_id'] ?? '',
                ]);

                return view('operations.canned-jobs.review', [
                    'payload' => $payload,
                    'storeAction' => $request->routeIs('operations.canned-jobs.*')
                        ? route('operations.canned-jobs.duplicate', $workTemplate)
                        : route('operations.settings.shop.work-templates.duplicate', $workTemplate),
                    'reviewToken' => $this->review->issue($request, $payload, 'duplicate', $workTemplate),
                    'categoryLabel' => $this->categoryLabel($payload['category_id'] ?? null),
                    'backUrl' => $backUrl,
                ]);
            }
        }

        $copy = $this->writer->duplicate(
            $workTemplate,
            $request->user(),
            $expectedLockVersion,
            $expectedUpdatedAt,
            $categoryId,
            $categorySubmitted && CannedJobCatalogAccess::requiresCreateReview($request->user()),
        );
        $this->review->clearDraft($request);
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
     * @return array{title: string, description: ?string, internal_note: ?string, recommendation_intent: ?string, recommendation_priority: ?string, information_only: bool, category_id: ?int, updated_at?: string, lines: list<array<string, mixed>>}
     */
    public function validated(Request $request, bool $updating = false): array
    {
        $rules = [
            'title' => ['required', 'string', 'max:191'],
            'description' => ['nullable', 'string', 'max:1000'],
            'internal_note' => ['nullable', 'string', 'max:2000'],
            'recommendation_intent' => ['nullable', 'string', 'max:32'],
            'recommendation_posture' => ['nullable', Rule::in(['must_do', 'should_do', 'could_do', 'information_only'])],
            'review_token' => ['nullable', 'string', 'size:64'],
            'category_id' => ['nullable'],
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
            $rules['lock_version'] = ['required'];
            $rules['lines.*.id'] = ['nullable'];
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

            if (array_key_exists('id', $input) && $input['id'] !== null && $input['id'] !== '') {
                $line['id'] = WorkTemplateCategoryCatalog::positiveInt(
                    $input['id'],
                    'lines',
                    'Each canned job line needs a valid identity.',
                );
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

        if (! $updating || $request->exists('category_id')) {
            $payload['category_id'] = WorkTemplateCategoryCatalog::nullableId($request->input('category_id'));
        }

        if ($updating) {
            $payload['updated_at'] = (string) $data['updated_at'];
            $payload['lock_version'] = WorkTemplateCategoryCatalog::lockVersion($request->input('lock_version'));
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
        return redirect()
            ->route('operations.canned-jobs.show', $template)
            ->with('status', $status);
    }

    private function categoryLabel(mixed $categoryId): string
    {
        if (! WorkTemplateCategoryCatalog::schemaReady() || $categoryId === null || $categoryId === '') {
            return 'Uncategorized';
        }

        if (! is_int($categoryId) && ! (is_string($categoryId) && preg_match('/^[1-9][0-9]*$/', $categoryId) === 1)) {
            return 'Uncategorized';
        }

        $category = WorkTemplateCategory::query()->find((int) $categoryId);

        return $category instanceof WorkTemplateCategory ? $category->name : 'Uncategorized';
    }

    private function storeAction(Request $request): string
    {
        return $request->routeIs('operations.canned-jobs.*')
            ? route('operations.canned-jobs.store')
            : route('operations.settings.shop.work-templates.store');
    }

    /**
     * @return array{title: string, description: ?string, internal_note: ?string, recommendation_intent: ?string, recommendation_priority: ?string, recommendation_posture: string, information_only: bool, category_id: ?int, lines: list<array<string, mixed>>}
     */
    private function duplicateReviewPayload(WorkTemplate $workTemplate, mixed $user, mixed $requestedCategory = null): array
    {
        $relations = ['lines'];
        if (WorkTemplateCategoryCatalog::schemaReady()) {
            $relations[] = 'category';
        }
        $workTemplate->loadMissing($relations);
        $copyMoney = CannedJobCatalogAccess::canPrice($user);
        $categoryId = $requestedCategory !== null
            ? WorkTemplateCategoryCatalog::nullableId($requestedCategory)
            : WorkTemplateCategoryCatalog::defaultDuplicateCategory(
                WorkTemplateCategoryCatalog::schemaReady() ? $workTemplate->category : null,
            );
        $informationOnly = $workTemplate->isInformationOnly();
        $priority = $workTemplate->recommendationPriority()?->value;
        $intent = $workTemplate->recommendationIntent()?->value ?? RecommendationIntent::Maintenance->value;

        return [
            'title' => trim($workTemplate->title.' (copy)'),
            'description' => filled($workTemplate->description) ? trim((string) $workTemplate->description) : null,
            'internal_note' => filled($workTemplate->internal_note) ? trim((string) $workTemplate->internal_note) : null,
            'recommendation_intent' => $intent,
            'recommendation_priority' => $informationOnly ? null : $priority,
            'recommendation_posture' => $informationOnly ? 'information_only' : (string) ($priority ?? ''),
            'information_only' => $informationOnly,
            'category_id' => $categoryId,
            'lines' => $workTemplate->lines->map(fn ($line) => [
                'type' => $line->type->value,
                'description' => $line->description,
                'quantity' => (string) $line->quantity,
                'unit_price' => $copyMoney && $line->unit_price_cents !== null
                    ? number_format($line->unit_price_cents / 100, 2, '.', '')
                    : null,
                'part_cost' => $copyMoney && $line->part_cost_cents !== null
                    ? number_format($line->part_cost_cents / 100, 2, '.', '')
                    : null,
            ])->all(),
        ];
    }
}

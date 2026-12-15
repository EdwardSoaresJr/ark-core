<?php

namespace App\Ark\Operations\WorkTemplates;

use App\Ark\Operations\RepairOrders\RecommendationIntent;
use App\Ark\Operations\RepairOrders\RecommendationPriority;
use App\Ark\Operations\RepairOrders\RepairOrder;
use App\Ark\Operations\RepairOrders\RepairOrderConcern;
use App\Ark\Operations\RepairOrders\RepairOrderConcurrency;
use App\Ark\Operations\RepairOrders\RepairOrderLine;
use App\Ark\Operations\RepairOrders\WorksheetMutationIdempotency;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

final class ApplyWorkTemplateController
{
    public function __invoke(
        Request $request,
        RepairOrder $repairOrder,
        ApplyWorkTemplateAction $apply,
        RepairOrderConcurrency $concurrency,
        ResolveHistoricalWorkRecall $historicalRecall,
    ): RedirectResponse {
        $repairOrder->ensureOpenForEditing();
        $concurrency->guard($request, $repairOrder);

        $idempotencyKey = WorksheetMutationIdempotency::keyFrom($request);
        $cached = WorksheetMutationIdempotency::recall($repairOrder, 'work_template.apply', $idempotencyKey);
        if (is_array($cached) && isset($cached['work_group_id'])) {
            return redirect()
                ->route('operations.repair-orders.show', $repairOrder)
                ->withFragment('repair-action-'.$cached['work_group_id'])
                ->with('status', 'Saved work added.');
        }

        $data = $request->validate([
            'work_template_id' => ['required', 'integer', 'exists:work_templates,id'],
            'repair_order_concern_id' => [
                'nullable',
                'integer',
                'exists:repair_order_concerns,id',
            ],
            'historical_labor_hours' => ['nullable', 'numeric', 'min:0', 'max:999.99'],
            'historical_match_tier' => ['nullable', 'string', 'in:exact,likely,possible,none'],
            'historical_labor_confirmed' => ['nullable', 'boolean'],
            'apply_historical_labor' => ['nullable', 'boolean'],
            'acknowledge_unknown_part_costs' => ['nullable', 'boolean'],
            'recommendation_intent' => ['nullable', Rule::enum(RecommendationIntent::class)],
            'recommendation_posture' => ['nullable', Rule::in(['must_do', 'should_do', 'could_do', 'information_only'])],
            WorksheetMutationIdempotency::FIELD => ['nullable', 'string', 'max:80'],
        ]);

        $template = WorkTemplate::query()->findOrFail($data['work_template_id']);

        $concern = null;
        if (filled($data['repair_order_concern_id'] ?? null)) {
            $concern = RepairOrderConcern::query()->findOrFail($data['repair_order_concern_id']);
            abort_unless((int) $concern->repair_order_id === (int) $repairOrder->id, 404);
        }

        $laborOverride = $this->resolveLaborOverride(
            $repairOrder,
            $template,
            $data,
            $historicalRecall,
        );

        $newConcernIntent = $concern === null && filled($data['recommendation_intent'] ?? null)
            ? RecommendationIntent::from($data['recommendation_intent'])
            : null;
        $newConcernPriority = null;
        $newConcernInformationOnly = null;

        if ($concern === null && ($data['recommendation_posture'] ?? null) === 'information_only') {
            $newConcernInformationOnly = true;
        } elseif ($concern === null && filled($data['recommendation_posture'] ?? null)) {
            $newConcernPriority = RecommendationPriority::from($data['recommendation_posture']);
            $newConcernInformationOnly = false;
        }

        $result = $apply->handle(
            $repairOrder,
            $template,
            $request->user(),
            $concern,
            $laborOverride,
            $newConcernIntent,
            $newConcernPriority,
            $newConcernInformationOnly,
            (bool) ($data['acknowledge_unknown_part_costs'] ?? false),
        );

        WorksheetMutationIdempotency::remember($repairOrder, 'work_template.apply', $idempotencyKey, [
            'work_group_id' => $result['work_group']->id,
        ]);

        return redirect()
            ->route('operations.repair-orders.show', $repairOrder)
            ->withFragment('repair-action-'.$result['work_group']->id)
            ->with('status', self::statusMessage($result));
    }

    /**
     * Re-resolve historical recall server-side. Client hours/tier are not authoritative.
     *
     * @param  array<string, mixed>  $data
     * @return array{tier: string, hours_by_template_line_id: array<int, float>}|null
     */
    private function resolveLaborOverride(
        RepairOrder $repairOrder,
        WorkTemplate $template,
        array $data,
        ResolveHistoricalWorkRecall $historicalRecall,
    ): ?array {
        $wantsHistorical = (bool) ($data['apply_historical_labor'] ?? false)
            || filled($data['historical_labor_hours'] ?? null);

        if (! $wantsHistorical) {
            return null;
        }

        $projection = $historicalRecall->for($repairOrder, $template);

        if (! $projection->preparesLabor || $projection->hoursByTemplateLineId === null) {
            if (filled($data['historical_labor_hours'] ?? null)) {
                throw ValidationException::withMessages([
                    'historical_labor_hours' => 'Historical labor is not available to prepare for this canned job. Review the guidance and use template defaults, or edit hours after adding.',
                ]);
            }

            return null;
        }

        if ($projection->tier->requiresReviewBeforeApply() && ! (bool) ($data['historical_labor_confirmed'] ?? false)) {
            throw ValidationException::withMessages([
                'historical_labor_confirmed' => 'Confirm the historical labor suggestion before applying it.',
            ]);
        }

        $clientTier = HistoricalMatchTier::tryFrom((string) ($data['historical_match_tier'] ?? ''));
        if ($clientTier !== null && $this->tierRank($clientTier) > $this->tierRank($projection->tier)) {
            throw ValidationException::withMessages([
                'historical_match_tier' => 'Historical match tier is stale. Refresh canned job guidance and try again.',
            ]);
        }

        if (filled($data['historical_labor_hours'] ?? null)) {
            $clientHours = round((float) $data['historical_labor_hours'], 2);
            $serverHours = round((float) $projection->medianHours, 2);
            if (abs($clientHours - $serverHours) > 0.011) {
                throw ValidationException::withMessages([
                    'historical_labor_hours' => 'Historical labor hours are stale. Refresh canned job guidance and try again.',
                ]);
            }
        }

        // If the advisor reviewed a per-line map that no longer matches server allocation, require renewed review.
        $clientMap = $data['hours_by_template_line_id'] ?? null;
        if (is_array($clientMap) && $clientMap !== []) {
            foreach ($projection->hoursByTemplateLineId as $templateLineId => $hours) {
                $clientValue = $clientMap[$templateLineId] ?? $clientMap[(string) $templateLineId] ?? null;
                if ($clientValue === null || abs(round((float) $clientValue, 2) - round((float) $hours, 2)) > 0.011) {
                    throw ValidationException::withMessages([
                        'historical_labor_hours' => 'Historical labor preparation changed since preview. Refresh canned job guidance and review again.',
                    ]);
                }
            }
        }

        return [
            'tier' => $projection->tier->value,
            'hours_by_template_line_id' => $projection->hoursByTemplateLineId,
        ];
    }

    private function tierRank(HistoricalMatchTier $tier): int
    {
        return match ($tier) {
            HistoricalMatchTier::Exact => 3,
            HistoricalMatchTier::Likely => 2,
            HistoricalMatchTier::Possible => 1,
            HistoricalMatchTier::None => 0,
        };
    }

    /**
     * @param  array{concern: RepairOrderConcern, line_ids: list<int>}  $result
     */
    private static function statusMessage(array $result): string
    {
        $conflict = RepairOrderLine::query()
            ->whereIn('id', $result['line_ids'])
            ->get()
            ->map(fn (RepairOrderLine $line): ?array => $line->programPricingConflict($result['concern']->billing_posture))
            ->filter()
            ->first();

        if ($conflict === null) {
            return 'Saved work added.';
        }

        return sprintf(
            'Saved work added. Its labor price of $%s/hr differs from the %s labor rate of $%s/hr; confirm which rate to bill.',
            number_format($conflict['quoted_cents'] / 100, 2),
            $conflict['billing'],
            number_format($conflict['program_cents'] / 100, 2),
        );
    }
}

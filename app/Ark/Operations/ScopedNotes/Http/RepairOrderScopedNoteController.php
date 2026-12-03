<?php

declare(strict_types=1);

namespace App\Ark\Operations\ScopedNotes\Http;

use App\Ark\Operations\RepairOrders\RepairOrder;
use App\Ark\Operations\ScopedNotes\Actions\CreateScopedNote;
use App\Ark\Operations\ScopedNotes\Actions\LinkScopedNoteToRepairOrder;
use App\Ark\Operations\ScopedNotes\Enums\ScopedNoteScope;
use App\Ark\Operations\ScopedNotes\Enums\ScopedNoteVisibility;
use App\Ark\Operations\ScopedNotes\ScopedNote;
use App\Ark\Operations\ScopedNotes\ScopedNoteAuthorization;
use App\Ark\Operations\ScopedNotes\ScopedNoteTargets;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use InvalidArgumentException;

/**
 * Repair-order entry points: add a note with an explicit scope, and link an existing note to this order.
 * The target of the vehicle, customer, and repair-order scopes comes from the order, never from the form.
 */
final class RepairOrderScopedNoteController
{
    use RespondsToScopedNoteRequests;

    public function __construct(
        private readonly ScopedNoteAuthorization $authorization,
        private readonly ScopedNoteTargets $targets,
    ) {}

    public function store(Request $request, RepairOrder $repairOrder, CreateScopedNote $create, LinkScopedNoteToRepairOrder $link): JsonResponse|RedirectResponse
    {
        // The form posts one picker value: "vehicle", "repair_order", "customer", "organization:12", or "person:3".
        if (is_string($request->input('target')) && $request->input('target') !== '') {
            [$targetScope, $targetId] = array_pad(explode(':', (string) $request->input('target'), 2), 2, null);
            $request->merge(['scope' => $targetScope, 'scope_id' => $targetId]);
        }

        $data = $request->validate([
            'scope' => ['nullable', Rule::in(ScopedNoteScope::values())],
            'scope_id' => ['nullable', 'integer', 'min:1'],
            'body' => ['required', 'string', 'max:5000'],
            'visibility' => ['nullable', Rule::in(ScopedNoteVisibility::values())],
            'pinned' => ['nullable', 'boolean'],
            'link_to_repair_order' => ['nullable', 'boolean'],
            'snapshot' => ['nullable', 'boolean'],
        ]);

        $scope = ScopedNoteScope::tryFrom((string) ($data['scope'] ?? '')) ?? ScopedNoteScope::Vehicle;
        abort_unless($this->authorization->canWrite($request->user(), $scope), 403);

        $scopeId = $this->scopeIdFor($scope, $repairOrder, (int) ($data['scope_id'] ?? 0));
        if ($scopeId === null) {
            return $this->refuse($request, $scope === ScopedNoteScope::Vehicle || $scope === ScopedNoteScope::Customer
                ? 'This repair order has no '.strtolower($scope->label()).' yet.'
                : 'Choose a '.strtolower($scope->label()).' that is on this repair order.');
        }

        // Create and link in one transaction: either the note exists and is on this repair order, or neither happened.
        $linkToRepairOrder = $request->boolean('link_to_repair_order');

        try {
            $note = DB::transaction(function () use ($create, $link, $request, $repairOrder, $scope, $scopeId, $data, $linkToRepairOrder): ScopedNote {
                $note = $create->handle(
                    $request->user(),
                    $scope,
                    $scopeId,
                    $data['body'],
                    $this->visibilityFrom($request),
                    $request->boolean('pinned'),
                    $this->confirmedCustomerAuthorized($request),
                );

                if ($linkToRepairOrder) {
                    $link->handle($note, $repairOrder, $request->user(), $request->boolean('snapshot'));
                }

                return $note;
            });
        } catch (InvalidArgumentException $exception) {
            return $this->refuse($request, $exception->getMessage());
        }

        return $this->done(
            $request,
            $note,
            'Note added to '.strtolower($scope->label()).($linkToRepairOrder ? ' and this repair order.' : '.'),
            201,
        );
    }

    public function link(Request $request, RepairOrder $repairOrder, ScopedNote $note, LinkScopedNoteToRepairOrder $link): JsonResponse|RedirectResponse
    {
        abort_unless($this->authorization->canRead($request->user(), $note->scope_type), 403);

        try {
            $link->handle($note, $repairOrder, $request->user(), $request->boolean('snapshot'));
        } catch (InvalidArgumentException $exception) {
            return $this->refuse($request, $exception->getMessage());
        }

        return $this->done($request, $note, 'Note linked to this repair order.');
    }

    private function scopeIdFor(ScopedNoteScope $scope, RepairOrder $repairOrder, int $requested): ?int
    {
        return match ($scope) {
            ScopedNoteScope::Vehicle => $repairOrder->vehicle_id ? (int) $repairOrder->vehicle_id : null,
            ScopedNoteScope::Customer => $repairOrder->customer_id ? (int) $repairOrder->customer_id : null,
            ScopedNoteScope::RepairOrder => (int) $repairOrder->id,
            ScopedNoteScope::Organization => in_array($requested, $this->targets->organizationIds($repairOrder), true) ? $requested : null,
            ScopedNoteScope::Person => in_array($requested, $this->targets->personIds($repairOrder), true) ? $requested : null,
        };
    }
}

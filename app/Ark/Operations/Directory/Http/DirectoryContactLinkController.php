<?php

declare(strict_types=1);

namespace App\Ark\Operations\Directory\Http;

use App\Ark\Operations\Conversations\Conversation;
use App\Ark\Operations\Conversations\ConversationCollaborationAccess;
use App\Ark\Operations\Conversations\ConversationContactSurface;
use App\Ark\Operations\Conversations\ConversationLink;
use App\Ark\Operations\Conversations\ConversationLinker;
use App\Ark\Operations\RepairOrders\RepairOrder;
use App\Ark\Runtime\Authorization\ArkCapability;
use App\Ark\Operations\Directory\Actions\UpsertDirectoryPerson;
use App\Ark\Operations\Directory\Correspondence\DirectoryContactLinker;
use App\Ark\Operations\Directory\Correspondence\UnambiguousDirectoryLookup;
use App\Ark\Operations\Directory\DirectoryOrganization;
use App\Ark\Operations\Directory\DirectoryPerson;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Link or unlink a directory person or organization to a thread, create a contact from an unknown sender,
 * and claim historical threads for a record. All of it goes through DirectoryContactLinker (conversation_links).
 */
final class DirectoryContactLinkController
{
    public function __construct(
        private readonly DirectoryContactLinker $linker,
        private readonly ConversationCollaborationAccess $access,
    ) {}

    public function store(Request $request, Conversation $conversation): JsonResponse|RedirectResponse
    {
        $this->authorizeConversation($request, $conversation);
        $data = $request->validate([
            'type' => ['required', Rule::in(['person', 'organization'])],
            'id' => ['required', 'integer', 'min:1'],
        ]);

        $owner = $this->owner($data['type'], (int) $data['id']);
        $created = $this->linker->link($conversation, $owner, $request->user());

        return $this->respond($request, $created ? 'Linked to '.$this->label($owner).'.' : 'Already linked to '.$this->label($owner).'.', [
            'linked' => $created,
        ]);
    }

    public function destroy(Request $request, Conversation $conversation, string $type, int $id): JsonResponse|RedirectResponse
    {
        $this->authorizeConversation($request, $conversation);
        abort_unless(in_array($type, ['person', 'organization'], true), 404);

        $owner = $this->owner($type, $id);
        $removed = $this->linker->unlink($conversation, $owner, $request->user());

        return $this->respond($request, $removed ? 'Unlinked from '.$this->label($owner).'.' : 'That link was already removed.', [
            'unlinked' => $removed,
        ]);
    }

    /** Unknown sender: make a directory person carrying this thread's phone or email, then link the thread. */
    public function storePerson(Request $request, Conversation $conversation, UpsertDirectoryPerson $upsert, UnambiguousDirectoryLookup $lookup): JsonResponse|RedirectResponse
    {
        $this->authorizeConversation($request, $conversation);
        $data = $request->validate([
            'first_name' => ['required', 'string', 'max:120'],
            'last_name' => ['nullable', 'string', 'max:120'],
            'organization_id' => ['nullable', 'integer', 'exists:directory_organizations,id'],
        ]);

        $endpoint = match ($conversation->contact_surface) {
            ConversationContactSurface::Phone => ['channel' => 'phone', 'label' => 'mobile', 'value' => (string) $conversation->contact_address, 'is_primary' => true],
            ConversationContactSurface::Email => ['channel' => 'email', 'label' => 'work', 'value' => (string) $conversation->contact_address, 'is_primary' => true],
            default => null,
        };

        if ($endpoint === null) {
            throw ValidationException::withMessages(['first_name' => 'Only phone and email threads can create a contact.']);
        }

        // Do not mint a second record for an address a directory record already owns; staff link the existing one.
        $existing = $lookup->suggestionFor($conversation);
        if ($existing['status'] !== 'none') {
            throw ValidationException::withMessages(['first_name' => 'A directory record already uses this '.$endpoint['channel'].'. Link it instead of creating a duplicate.']);
        }

        $person = $upsert->handle([
            'first_name' => $data['first_name'],
            'last_name' => $data['last_name'] ?? '',
            'organization_id' => $data['organization_id'] ?? null,
            'endpoints' => [$endpoint],
        ]);

        $this->linker->link($conversation, $person, $request->user(), 'created_from_thread');

        return $this->respond($request, 'Created '.$person->name().' and linked this thread.', ['person_id' => $person->id], 201);
    }

    /** Retroactively link existing threads that unambiguously belong to this record. Repeating is harmless. */
    public function claimHistory(Request $request, string $type, int $id): JsonResponse|RedirectResponse
    {
        abort_unless(in_array($type, ['person', 'organization'], true), 404);
        $owner = $this->owner($type, $id);
        $result = $this->linker->claimHistorical($owner, $request->user());

        $message = sprintf(
            'Linked %d thread%s%s%s.',
            $result['linked'],
            $result['linked'] === 1 ? '' : 's',
            $result['already_linked'] > 0 ? ", {$result['already_linked']} already linked" : '',
            $result['skipped_ambiguous'] > 0 ? ", {$result['skipped_ambiguous']} skipped (shared number or email needs staff review)" : '',
        );

        return $this->respond($request, $message, $result);
    }

    /**
     * Staff tie one thread to one repair order. Only the repair order is linked (no customer or vehicle), the
     * thread's claim stays its own, and a second repair order with the same company needs its own explicit link.
     */
    public function linkRepairOrder(Request $request, Conversation $conversation, ConversationLinker $linker): JsonResponse|RedirectResponse
    {
        $this->authorizeConversation($request, $conversation);
        abort_unless($request->user()->can(ArkCapability::RepairOrdersManage->value), 403);
        $data = $request->validate(['repair_order_id' => ['required', 'integer', 'exists:repair_orders,id']]);

        $repairOrder = RepairOrder::query()->findOrFail((int) $data['repair_order_id']);
        $created = $linker->link($conversation, $repairOrder)->wasRecentlyCreated;

        return $this->respond($request, $created ? 'Linked to repair order '.$repairOrder->repair_order_id.'.' : 'Already linked to repair order '.$repairOrder->repair_order_id.'.', ['linked' => $created]);
    }

    public function unlinkRepairOrder(Request $request, Conversation $conversation, RepairOrder $repairOrder): JsonResponse|RedirectResponse
    {
        $this->authorizeConversation($request, $conversation);
        abort_unless($request->user()->can(ArkCapability::RepairOrdersManage->value), 403);

        $removed = ConversationLink::query()
            ->where('conversation_id', $conversation->id)
            ->where('linkable_type', $repairOrder->getMorphClass())
            ->where('linkable_id', $repairOrder->id)
            ->delete() > 0;

        return $this->respond($request, $removed ? 'Unlinked from repair order '.$repairOrder->repair_order_id.'.' : 'That link was already removed.', ['unlinked' => $removed]);
    }

    private function authorizeConversation(Request $request, Conversation $conversation): void
    {
        abort_unless($request->user() !== null && $this->access->canViewConversation($request->user(), $conversation), 403);
    }

    private function owner(string $type, int $id): DirectoryPerson|DirectoryOrganization
    {
        return $type === 'person'
            ? DirectoryPerson::query()->active()->findOrFail($id)
            : DirectoryOrganization::query()->active()->findOrFail($id);
    }

    private function label(DirectoryPerson|DirectoryOrganization $owner): string
    {
        return $owner instanceof DirectoryPerson ? $owner->name() : $owner->displayName();
    }

    /** @param array<string, mixed> $payload */
    private function respond(Request $request, string $message, array $payload = [], int $status = 200): JsonResponse|RedirectResponse
    {
        if ($request->expectsJson()) {
            return response()->json(['message' => $message] + $payload, $status);
        }

        return back()->with('status', $message);
    }
}

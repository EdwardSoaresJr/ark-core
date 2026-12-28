<?php

namespace App\Ark\Operations\Communications;

use App\Ark\Operations\Conversations\Conversation;
use App\Ark\Operations\Conversations\ConversationCollaborationAccess;
use App\Ark\Operations\Conversations\ConversationContactSurface;
use App\Ark\Operations\Conversations\ConversationStatus;
use App\Ark\Operations\Conversations\ConversationLink;
use App\Ark\Operations\Conversations\ConversationMessage;
use App\Ark\Operations\Directory\DirectoryEndpoint;
use App\Ark\Operations\Directory\DirectoryOrganization;
use App\Ark\Operations\Directory\DirectoryPerson;
use App\Ark\Operations\Directory\RepairOrderParticipant;
use App\Ark\Operations\RepairOrders\RepairOrder;
use App\Ark\Runtime\Authorization\ArkCapability;
use App\Ark\Operations\PhoneNumber;
use App\Ark\Operations\Telephony\CallSession;
use App\Ark\Operations\Telephony\CallSessionStatus;
use App\Ark\Operations\Telephony\InboundCallerDisplayPhone;
use App\Support\Database\DatabaseDialect;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * Advisor-facing communications archive - calls and conversation identities, any age.
 */
final class CommunicationsHistoryQuery
{
    public function __construct(
        private readonly InboundCallerDisplayPhone $callerDisplayPhone,
        private readonly DirectoryConversationNames $directoryNames,
    ) {}

    /**
     * @return array{
     *     q: string,
     *     from: string,
     *     to: string,
     *     media: string,
     * }
     */
    public function filters(Request $request): array
    {
        return [
            'q' => trim((string) $request->query('q', '')),
            // Empty dates mean all history. Optional from/to still narrow the call page.
            'from' => trim((string) $request->query('from', '')),
            'to' => trim((string) $request->query('to', '')),
            'media' => (string) $request->query('media', ''),
        ];
    }

    /**
     * @return LengthAwarePaginator<int, CallSession>
     */
    public function paginateCalls(Request $request): LengthAwarePaginator
    {
        $filters = $this->filters($request);
        $query = CallSession::query()
            ->with(['customer', 'owner:id,name'])
            ->whereIn('status', [
                CallSessionStatus::Ringing,
                CallSessionStatus::Missed,
                CallSessionStatus::Answered,
                CallSessionStatus::Completed,
                CallSessionStatus::Failed,
                CallSessionStatus::Unknown,
            ]);

        if ($filters['q'] !== '') {
            $this->applySearch($query, $filters['q']);
        }

        if ($filters['from'] !== '') {
            $query->where('started_at', '>=', Carbon::parse($filters['from'])->startOfDay());
        }

        if ($filters['to'] !== '') {
            $query->where('started_at', '<=', Carbon::parse($filters['to'])->endOfDay());
        }

        if ($filters['media'] === 'recorded') {
            $query->where(function ($scoped): void {
                $scoped->whereNotNull('recording_url')
                    ->orWhereNotNull('voicemail_url');
            });
        }

        return $query
            ->orderByDesc('started_at')
            ->orderByDesc('id')
            ->paginate(40)
            ->withQueryString();
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function conversationMatches(Request $request, int $limit = 10): array
    {
        $q = trim((string) $request->query('q', ''));

        if ($q === '') {
            return $this->recentHistoryConversations($request, $limit);
        }

        $digits = PhoneNumber::normalize($q) ?? preg_replace('/\D+/', '', $q);

        $byPhone = $digits !== null && $digits !== ''
            ? Conversation::query()
                ->authorities()
                ->where('status', '!=', ConversationStatus::Spam)
                ->where('contact_surface', ConversationContactSurface::Phone)
                ->whereLike('contact_address', '%'.$digits.'%')
                ->with(['owner:id,name'])
                ->orderByDesc('updated_at')
                ->limit($limit)
                ->get()
            : collect();

        $byEmail = mb_strlen($q) >= 3
            ? Conversation::query()
                ->authorities()
                ->where('status', '!=', ConversationStatus::Spam)
                ->where('contact_surface', ConversationContactSurface::Email)
                ->tap(fn ($emailQuery) => DatabaseDialect::whereFoldedLike($emailQuery, 'contact_address', '%'.addcslashes(mb_strtolower($q), '%_').'%'))
                ->with(['owner:id,name'])
                ->orderByDesc('updated_at')
                ->limit($limit)
                ->get()
            : collect();

        $byDirectory = $this->directoryMatchedConversations($request, $q, $limit);

        $matches = $byPhone
            ->concat($byEmail)
            ->concat($byDirectory)
            ->unique('id')
            ->sortByDesc(fn (Conversation $conversation) => $conversation->updated_at?->getTimestamp() ?? 0)
            ->take($limit)
            ->values();

        (new \Illuminate\Database\Eloquent\Collection($matches->all()))->loadMissing('customer');
        $directoryNames = $this->directoryNames->forConversations($matches->pluck('id'));

        return $matches
            ->map(function (Conversation $conversation) use ($directoryNames): array {
                $key = 'conversation:'.$conversation->id;
                $endpoint = $conversation->contact_surface === ConversationContactSurface::Phone
                    ? (PhoneNumber::display((string) $conversation->contact_address) ?? (string) $conversation->contact_address)
                    : (string) $conversation->contact_address;
                // Linked directory name, then customer name, then the raw phone or email.
                $headline = $directoryNames[$conversation->id] ?? (filled($conversation->customer?->name) ? (string) $conversation->customer->name : $endpoint);

                return [
                    'key' => $key,
                    'kind' => 'conversation',
                    'headline' => $headline,
                    'directory_name' => $directoryNames[$conversation->id] ?? null,
                    'subtitle' => $headline !== $endpoint && $endpoint !== '' ? $endpoint : ($conversation->owner?->name ?? 'SMS thread'),
                    'channel_label' => $conversation->contact_surface === ConversationContactSurface::Email ? 'Email' : 'Message',
                    'reason' => $conversation->status->label(),
                    'age_label' => $conversation->updated_at?->diffForHumans(short: true) ?? '',
                    'pressure_score' => null,
                    'assigned_label' => filled($conversation->owner?->name) ? (string) $conversation->owner->name : null,
                    'select_url' => route('operations.communications.history', $this->selectionQuery($key) + request()->only(['q', 'from', 'to', 'media'])),
                    'sort_at' => $conversation->updated_at?->toIso8601String() ?? '',
                ];
            })
            ->all();
    }

    /**
     * Conversation identities for History when staff are not searching.
     * Pagination stays bounded; older threads remain reachable by page or search.
     *
     * @return list<array<string, mixed>>
     */
    private function recentHistoryConversations(Request $request, int $limit): array
    {
        $user = $request->user();
        if ($user === null) {
            return [];
        }

        $query = Conversation::query()
            ->authorities()
            ->whereIn('status', [
                ConversationStatus::Open,
                ConversationStatus::Resolved,
                ConversationStatus::Archived,
            ])
            ->with(['owner:id,name', 'customer'])
            ->orderByDesc('last_communication_at')
            ->orderByDesc('id');

        app(\App\Ark\Operations\Conversations\ConversationWork::class)->applyLane($query, 'all');

        $access = app(ConversationCollaborationAccess::class);
        $matches = $query
            ->limit($limit * 2)
            ->get()
            ->filter(fn (Conversation $conversation): bool => $access->canViewConversation($user, $conversation))
            ->take($limit)
            ->values();

        $directoryNames = $this->directoryNames->forConversations($matches->pluck('id'));

        return $matches
            ->map(fn (Conversation $conversation): array => $this->presentHistoryConversation($conversation, $directoryNames[$conversation->id] ?? null))
            ->all();
    }

    /**
     * @param  array<int, string>  $directoryNames
     * @return array<string, mixed>
     */
    private function presentHistoryConversation(Conversation $conversation, ?string $directoryName): array
    {
        $key = 'conversation:'.$conversation->id;
        $endpoint = $conversation->contact_surface === ConversationContactSurface::Phone
            ? (PhoneNumber::display((string) $conversation->contact_address) ?? (string) $conversation->contact_address)
            : (string) $conversation->contact_address;
        $headline = $directoryName ?? (filled($conversation->customer?->name) ? (string) $conversation->customer->name : $endpoint);

        return [
            'key' => $key,
            'kind' => 'conversation',
            'headline' => $headline,
            'directory_name' => $directoryName,
            'subtitle' => $headline !== $endpoint && $endpoint !== '' ? $endpoint : ($conversation->owner?->name ?? 'Conversation'),
            'channel_label' => $conversation->contact_surface === ConversationContactSurface::Email ? 'Email' : 'Message',
            'reason' => $conversation->status->label(),
            'age_label' => ($conversation->last_communication_at ?? $conversation->updated_at)?->diffForHumans(short: true) ?? '',
            'pressure_score' => null,
            'assigned_label' => filled($conversation->owner?->name) ? (string) $conversation->owner->name : null,
            'select_url' => route('operations.communications.history', $this->selectionQuery($key) + request()->only(['q', 'from', 'to', 'media'])),
            'sort_at' => ($conversation->last_communication_at ?? $conversation->updated_at)?->toIso8601String() ?? '',
        ];
    }

    /**
     * Conversations tied to a directory name or endpoint, a claim reference, an RO number, or message text.
     * Directory names and endpoints need directory.manage; claim references and RO numbers need repair order
     * access. Message text is open to anyone, but every thread must also be viewable by the searcher.
     *
     * @return Collection<int, Conversation>
     */
    private function directoryMatchedConversations(Request $request, string $q, int $limit): Collection
    {
        $user = $request->user();
        if ($user === null || mb_strlen($q) < 2) {
            return collect();
        }

        $like = '%'.addcslashes($q, '%_').'%';
        $links = [];

        if ($user->can(ArkCapability::DirectoryManage->value)) {
            $organizationIds = DatabaseDialect::whereFoldedLike(DirectoryOrganization::query()->active(), 'name', $like)->limit(25)->pluck('id');
            $people = DirectoryPerson::query()->active();
            foreach (preg_split('/\s+/', $q, -1, PREG_SPLIT_NO_EMPTY) ?: [] as $token) {
                $tokenLike = '%'.addcslashes($token, '%_').'%';
                $people->where(function ($query) use ($tokenLike): void {
                    DatabaseDialect::whereFoldedLike($query, 'display_name', $tokenLike);
                    DatabaseDialect::orWhereFoldedLike($query, 'first_name', $tokenLike);
                    DatabaseDialect::orWhereFoldedLike($query, 'last_name', $tokenLike);
                });
            }
            $people = $people->limit(25)->pluck('id');
            $endpointOwners = $this->endpointOwnerIds($q);
            $links['organization'] = $organizationIds->merge($endpointOwners['organization'])->unique()->all();
            $links['person'] = $people->merge($endpointOwners['person'])->unique()->all();
        }

        if ($user->can(ArkCapability::RepairOrdersView->value) || $user->can(ArkCapability::RepairOrdersManage->value)) {
            $roNumber = trim((string) preg_replace('/^(ro|repair\s*order)[\s#:-]*/i', '', $q));
            $orders = RepairOrderParticipant::query()->whereLike('claim_reference', $like)->pluck('repair_order_id')
                ->merge(RepairOrder::query()->whereLike('warranty_claim_reference', $like)->pluck('id'))
                ->merge($roNumber !== '' && ctype_digit($roNumber)
                    ? RepairOrder::query()->whereLike('repair_order_id', '%'.$roNumber.'%')->limit(25)->pluck('id')
                    : collect())
                ->unique()->take(25);
            if ($orders->isNotEmpty()) {
                $links[(new RepairOrder)->getMorphClass()] = $orders->all();
            }
        }

        $conversationIds = collect();
        foreach ($links as $type => $ids) {
            if ($ids === []) {
                continue;
            }
            $conversationIds = $conversationIds->merge(
                ConversationLink::query()->where('linkable_type', $type)->whereIn('linkable_id', $ids)->pluck('conversation_id'),
            );
        }

        if (mb_strlen($q) >= 3) {
            $conversationIds = $conversationIds->merge(
                DatabaseDialect::whereFoldedLike(ConversationMessage::query(), 'body', $like)
                    ->orderByDesc('occurred_at')
                    ->limit(50)
                    ->pluck('conversation_id'),
            );
        }

        if ($conversationIds->isEmpty()) {
            return collect();
        }

        $access = app(ConversationCollaborationAccess::class);

        return Conversation::query()
            ->authorities()
            ->where('status', '!=', ConversationStatus::Spam)
            ->whereIn('id', $conversationIds->unique()->all())
            ->with(['owner:id,name'])
            ->orderByDesc('updated_at')
            ->limit($limit * 3)
            ->get()
            ->filter(fn (Conversation $conversation): bool => $access->canViewConversation($user, $conversation))
            ->take($limit)
            ->values();
    }

    /**
     * Directory people and organizations whose phone or email contains the search text.
     *
     * @return array{person: list<int>, organization: list<int>}
     */
    private function endpointOwnerIds(string $q): array
    {
        $digits = preg_replace('/\D+/', '', $q) ?? '';
        $needle = str_contains($q, '@') ? mb_strtolower(trim($q)) : ($digits !== '' && strlen($digits) >= 4 ? $digits : null);
        $owners = ['person' => [], 'organization' => []];

        if ($needle === null) {
            return $owners;
        }

        $endpoints = DirectoryEndpoint::query()
            ->whereLike('normalized_value', '%'.addcslashes($needle, '%_').'%')
            ->limit(50)
            ->get(['owner_type', 'owner_id']);

        foreach ($endpoints as $endpoint) {
            if (isset($owners[$endpoint->owner_type])) {
                $owners[$endpoint->owner_type][] = (int) $endpoint->owner_id;
            }
        }

        return $owners;
    }

    /**
     * Call list items for a page of sessions, with linked directory names loaded in one batch.
     *
     * @param  iterable<CallSession>  $sessions
     * @return list<array<string, mixed>>
     */
    public function presentCallListItems(iterable $sessions): array
    {
        $sessions = collect($sessions);
        $names = $this->directoryNames->forPhones($sessions->map(fn (CallSession $session): ?string => $this->callerDisplayPhone->normalizedForSession($session)));

        return $sessions->map(fn (CallSession $session): array => $this->presentCallListItem(
            $session,
            $names[(string) $this->callerDisplayPhone->normalizedForSession($session)] ?? null,
        ))->values()->all();
    }

    /**
     * @return array<string, mixed>
     */
    public function presentCallListItem(CallSession $session, ?string $directoryName = null): array
    {
        $session->loadMissing(['customer', 'owner:id,name']);
        $key = 'call:'.$session->id;
        $displayPhone = $this->callerDisplayPhone->forSession($session);
        // Linked directory name, then customer name, then the raw phone.
        $headline = $directoryName ?? $session->customer?->name ?? ($displayPhone !== '' ? $displayPhone : 'Unknown caller');
        $handled = $session->worked_at !== null;
        $hasRecording = filled($session->recording_url) || filled($session->voicemail_url);

        return [
            'key' => $key,
            'kind' => 'call',
            'headline' => $headline,
            'directory_name' => $directoryName,
            'subtitle' => $displayPhone !== '' ? $displayPhone : 'Unknown caller',
            'snippet' => $hasRecording ? 'Recording on file' : '',
            'channel_label' => 'Phone',
            'reason' => trim(($handled ? 'Handled · ' : '').$session->status->operationalLabel()),
            'age_label' => $session->started_at?->diffForHumans(short: true) ?? '',
            'pressure_score' => null,
            'assigned_label' => filled($session->owned_by_user_id)
                ? ($session->owner?->name ?? null)
                : null,
            'select_url' => route('operations.communications.history', $this->selectionQuery($key) + request()->only(['q', 'from', 'to', 'media', 'page'])),
            'sort_at' => $session->started_at?->toIso8601String() ?? '',
        ];
    }

    /**
     * @param  \Illuminate\Database\Eloquent\Builder<CallSession>  $query
     */
    private function applySearch(\Illuminate\Database\Eloquent\Builder $query, string $q): void
    {
        $digits = PhoneNumber::normalize($q) ?? preg_replace('/\D+/', '', $q);
        $like = '%'.addcslashes($q, '%_').'%';

        $query->where(function ($scoped) use ($digits, $like): void {
            if ($digits !== null && $digits !== '') {
                $scoped->whereLike('normalized_from', '%'.$digits.'%')
                    ->orWhereLike('normalized_to', '%'.$digits.'%');
            }

            $scoped->orWhereHas('customer', function ($customerQuery) use ($like): void {
                DatabaseDialect::whereFoldedLike($customerQuery, 'first_name', $like);
                DatabaseDialect::orWhereFoldedLike($customerQuery, 'last_name', $like);
            });
        });
    }

    /**
     * @return array<string, int|string>
     */
    private function selectionQuery(string $key): array
    {
        [$kind, $id] = explode(':', $key, 2);

        return match ($kind) {
            'conversation' => ['conversation' => (int) $id],
            'call' => ['call' => (int) $id],
            default => [],
        };
    }
}

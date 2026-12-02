<?php

namespace App\Ark\Operations\Communications;

use App\Ark\Operations\Conversations\Conversation;
use App\Ark\Operations\Conversations\ConversationCollaborationAccess;
use App\Ark\Operations\Conversations\ConversationContactSurface;
use App\Ark\Operations\Conversations\ConversationLink;
use App\Ark\Operations\Directory\DirectoryOrganization;
use App\Ark\Operations\Directory\DirectoryPerson;
use App\Ark\Operations\Directory\RepairOrderParticipant;
use App\Ark\Operations\RepairOrders\RepairOrder;
use App\Ark\Runtime\Authorization\ArkCapability;
use App\Ark\Operations\PhoneNumber;
use App\Ark\Operations\Telephony\CallSession;
use App\Ark\Operations\Telephony\CallSessionStatus;
use App\Ark\Operations\Telephony\InboundCallerDisplayPhone;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * Advisor-facing communications archive - all calls/conversations, any age when searched.
 */
final class CommunicationsHistoryQuery
{
    public function __construct(
        private readonly InboundCallerDisplayPhone $callerDisplayPhone,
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
            // Default window stays tight - search (q) reaches all time.
            'from' => (string) $request->query('from', now()->subDays(30)->toDateString()),
            'to' => (string) $request->query('to', now()->toDateString()),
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
        } else {
            $from = Carbon::parse($filters['from'])->startOfDay();
            $to = Carbon::parse($filters['to'])->endOfDay();
            $query->whereBetween('started_at', [$from, $to]);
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
            return [];
        }

        $digits = PhoneNumber::normalize($q) ?? preg_replace('/\D+/', '', $q);

        $byPhone = $digits !== null && $digits !== ''
            ? Conversation::query()
                ->where('contact_surface', ConversationContactSurface::Phone)
                ->where('contact_address', 'like', '%'.$digits.'%')
                ->with(['owner:id,name'])
                ->orderByDesc('updated_at')
                ->limit($limit)
                ->get()
            : collect();

        $byDirectory = $this->directoryMatchedConversations($request, $q, $limit);

        return $byPhone
            ->concat($byDirectory)
            ->unique('id')
            ->sortByDesc(fn (Conversation $conversation) => $conversation->updated_at?->getTimestamp() ?? 0)
            ->take($limit)
            ->values()
            ->map(function (Conversation $conversation): array {
                $key = 'conversation:'.$conversation->id;
                $displayPhone = PhoneNumber::display((string) $conversation->contact_address)
                    ?? (string) $conversation->contact_address;

                return [
                    'key' => $key,
                    'kind' => 'conversation',
                    'headline' => $displayPhone,
                    'subtitle' => $conversation->owner?->name ?? 'SMS thread',
                    'channel_label' => 'Message',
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
     * Conversations tied to a directory name or a claim reference. Directory names need directory.manage;
     * claim references (participant or warranty) need repair order access. Each thread must also be viewable.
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
            $organizationIds = DirectoryOrganization::query()->active()->where('name', 'like', $like)->limit(25)->pluck('id');
            $people = DirectoryPerson::query()->active();
            foreach (preg_split('/\s+/', $q, -1, PREG_SPLIT_NO_EMPTY) ?: [] as $token) {
                $tokenLike = '%'.addcslashes($token, '%_').'%';
                $people->where(fn ($query) => $query->where('display_name', 'like', $tokenLike)
                    ->orWhere('first_name', 'like', $tokenLike)
                    ->orWhere('last_name', 'like', $tokenLike));
            }
            $people = $people->limit(25)->pluck('id');
            $links['organization'] = $organizationIds->all();
            $links['person'] = $people->all();
        }

        if ($user->can(ArkCapability::RepairOrdersView->value) || $user->can(ArkCapability::RepairOrdersManage->value)) {
            $orders = RepairOrderParticipant::query()->where('claim_reference', 'like', $like)->pluck('repair_order_id')
                ->merge(RepairOrder::query()->where('warranty_claim_reference', 'like', $like)->pluck('id'))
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

        if ($conversationIds->isEmpty()) {
            return collect();
        }

        $access = app(ConversationCollaborationAccess::class);

        return Conversation::query()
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
     * @return array<string, mixed>
     */
    public function presentCallListItem(CallSession $session): array
    {
        $session->loadMissing(['customer', 'owner:id,name']);
        $key = 'call:'.$session->id;
        $displayPhone = $this->callerDisplayPhone->forSession($session);
        $headline = $session->customer?->name ?? ($displayPhone !== '' ? $displayPhone : 'Unknown caller');
        $handled = $session->worked_at !== null;
        $hasRecording = filled($session->recording_url) || filled($session->voicemail_url);

        return [
            'key' => $key,
            'kind' => 'call',
            'headline' => $headline,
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
                $scoped->where('normalized_from', 'like', '%'.$digits.'%')
                    ->orWhere('normalized_to', 'like', '%'.$digits.'%');
            }

            $scoped->orWhereHas('customer', function ($customerQuery) use ($like): void {
                $customerQuery->where('first_name', 'like', $like)
                    ->orWhere('last_name', 'like', $like);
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

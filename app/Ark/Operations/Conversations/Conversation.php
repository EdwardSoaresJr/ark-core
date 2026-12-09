<?php

namespace App\Ark\Operations\Conversations;

use App\Ark\Growth\Models\GrowthSession;
use App\Ark\Operations\Communications\OperationalCommunicationDirection;
use App\Ark\Operations\Customers\Customer;
use App\Ark\Operations\PhoneNumber;
use App\Models\User;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

#[Fillable([
    'growth_session_id',
    'customer_id',
    'canonical_conversation_id',
    'contact_surface',
    'contact_address',
    'status',
    'owned_by_user_id',
    'waiting_on',
    'posture_changed_at',
    'resolved_at',
    'archived_at',
    'spam_at',
    'follow_up_due_at',
    'last_communication_at',
    'reopen_count',
])]
class Conversation extends Model
{
    protected static function booted(): void
    {
        static::saving(function (Conversation $conversation): void {
            if ($conversation->status === ConversationStatus::Resolved
                && $conversation->waiting_on === ConversationWaitingOn::Shop) {
                $conversation->waiting_on = ConversationWaitingOn::Customer;
            }
        });
    }

    protected function casts(): array
    {
        return [
            'contact_surface' => ConversationContactSurface::class,
            'status' => ConversationStatus::class,
            'waiting_on' => ConversationWaitingOn::class,
            'posture_changed_at' => 'datetime',
            'resolved_at' => 'datetime',
            'archived_at' => 'datetime',
            'spam_at' => 'datetime',
            'follow_up_due_at' => 'datetime',
            'last_communication_at' => 'datetime',
            'reopen_count' => 'integer',
        ];
    }

    public function canonicalConversation(): BelongsTo
    {
        return $this->belongsTo(self::class, 'canonical_conversation_id');
    }

    /** @return HasMany<ConversationChannelBinding, $this> */
    public function channelBindings(): HasMany
    {
        return $this->hasMany(ConversationChannelBinding::class);
    }

    public function isAuthority(): bool
    {
        return $this->canonical_conversation_id === null;
    }

    /**
     * Inbox / work queues list only canonical authorities (redirected endpoints are storage).
     *
     * @param  Builder<self>  $query
     * @return Builder<self>
     */
    public function scopeAuthorities(Builder $query): Builder
    {
        return $query->whereNull('canonical_conversation_id');
    }

    /** @return HasMany<ConversationPin, $this> */
    public function pins(): HasMany
    {
        return $this->hasMany(ConversationPin::class);
    }

    /**
     * @param  Builder<self>  $query
     */
    public function scopeOpenPosture(Builder $query): Builder
    {
        return $query->where('status', ConversationStatus::Open->value);
    }

    public function owner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'owned_by_user_id');
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    public function growthSession(): BelongsTo
    {
        return $this->belongsTo(GrowthSession::class);
    }

    public function participants(): HasMany
    {
        return $this->hasMany(ConversationParticipant::class);
    }

    public function messages(): HasMany
    {
        return $this->hasMany(ConversationMessage::class);
    }

    public function latestInboundMessage(): HasOne
    {
        return $this->hasOne(ConversationMessage::class)->ofMany(
            ['occurred_at' => 'max', 'id' => 'max'],
            fn (Builder $query) => $query->where('direction', OperationalCommunicationDirection::Inbound->value),
        );
    }

    public function links(): HasMany
    {
        return $this->hasMany(ConversationLink::class);
    }

    public function reads(): HasMany
    {
        return $this->hasMany(ConversationRead::class);
    }

    /**
     * Phone number used for SMS on this conversation, if any.
     * Customer hubs use the customer's phone; phone-keyed unresolved rows use contact_address.
     */
    public function smsPhone(): ?string
    {
        if ($this->contact_surface === ConversationContactSurface::Phone) {
            return PhoneNumber::normalize((string) $this->contact_address);
        }

        if ($this->contact_surface === ConversationContactSurface::Customer) {
            $customer = $this->relationLoaded('customer')
                ? $this->customer
                : ($this->customer_id !== null ? Customer::query()->find($this->customer_id) : null);

            return PhoneNumber::normalize((string) ($customer?->phone ?? ''));
        }

        return null;
    }

    public function acceptsSmsComposer(): bool
    {
        return $this->smsPhone() !== null;
    }

    /**
     * Whether this conversation is with that customer.
     *
     * Explicit stamped customer_id is authoritative ownership and is never overridden by a
     * matching contact address. For email surfaces with a current customer email, the recipient
     * address must also match so historical recipients stay out of compose eligibility.
     */
    public function isWithCustomer(Customer $customer): bool
    {
        if ($this->contact_surface === ConversationContactSurface::Email) {
            // Ownership first: a matching address must never claim a conversation owned by someone else.
            if ($this->customer_id !== null && (int) $this->customer_id !== (int) $customer->id) {
                return false;
            }

            $email = strtolower(trim((string) $customer->email));
            if ($email !== '') {
                // Compose eligibility: current customer email must match this recipient address.
                return $email === strtolower(trim((string) $this->contact_address));
            }

            // No primary email: stamped ownership still allows explicit destination selection.
            return $this->customer_id !== null && (int) $this->customer_id === (int) $customer->id;
        }

        if ($this->customer_id !== null) {
            return (int) $this->customer_id === (int) $customer->id;
        }

        if ($this->contact_surface === ConversationContactSurface::Customer) {
            return $this->contact_address === 'customer:'.$customer->id;
        }

        return true;
    }

    /**
     * The customer this conversation is with.
     */
    public function linkedCustomerId(): ?int
    {
        if ($this->customer_id !== null) {
            return (int) $this->customer_id;
        }

        if ($this->contact_surface === ConversationContactSurface::Customer
            && preg_match('/^customer:(\d+)$/', (string) $this->contact_address, $matches) === 1) {
            return (int) $matches[1];
        }

        $ids = ConversationLink::query()
            ->where('conversation_id', $this->id)
            ->where('linkable_type', (new Customer)->getMorphClass())
            ->orderBy('id')
            ->pluck('linkable_id');

        if ($this->contact_surface !== ConversationContactSurface::Email) {
            return $ids->isEmpty() ? null : (int) $ids->first();
        }

        $customer = Customer::query()
            ->whereIn('id', $ids->all())
            ->get()
            ->first(fn (Customer $customer): bool => $this->isWithCustomer($customer));

        return $customer?->id;
    }
}

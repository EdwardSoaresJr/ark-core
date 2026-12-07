<?php

namespace App\Ark\Operations\Conversations;

use App\Ark\Operations\Customers\Customer;
use Illuminate\Support\Collection;
use Throwable;

/**
 * Tenant-scoped backfill for established customers who have a valid email and a linked
 * phone conversation but no customer hub. Does not send mail, reopen work, or change ROs.
 */
final class ReconcileCustomerConversationHubs
{
    public function __construct(
        private readonly ConversationResolver $resolver,
        private readonly UnambiguousCustomerLookup $customers,
    ) {}

    /**
     * @return array{
     *     inspected: int,
     *     missing: int,
     *     created: int,
     *     would_create: int,
     *     skipped_ambiguous: int,
     *     skipped_no_phone_link: int,
     *     already_had_hub: int,
     *     errors: list<array{customer_id: int, message: string}>,
     *     would_create_ids: list<int>,
     *     created_ids: list<int>,
     *     skipped_ambiguous_ids: list<int>
     * }
     */
    public function run(bool $dryRun = true): array
    {
        $report = [
            'inspected' => 0,
            'missing' => 0,
            'created' => 0,
            'would_create' => 0,
            'skipped_ambiguous' => 0,
            'skipped_no_phone_link' => 0,
            'already_had_hub' => 0,
            'errors' => [],
            'would_create_ids' => [],
            'created_ids' => [],
            'skipped_ambiguous_ids' => [],
        ];

        $customerMorph = (new Customer)->getMorphClass();

        Customer::query()
            ->orderBy('id')
            ->chunkById(100, function (Collection $chunk) use (&$report, $dryRun, $customerMorph): void {
                foreach ($chunk as $customer) {
                    $report['inspected']++;

                    if (! EnsureCustomerConversationHub::emailIsEligible($customer->email)) {
                        continue;
                    }

                    if ($this->hubExists($customer)) {
                        $report['already_had_hub']++;

                        continue;
                    }

                    if (! $this->hasLinkedPhoneConversation($customer, $customerMorph)) {
                        $report['skipped_no_phone_link']++;

                        continue;
                    }

                    if ($this->isAmbiguous($customer)) {
                        $report['skipped_ambiguous']++;
                        $report['skipped_ambiguous_ids'][] = (int) $customer->id;

                        continue;
                    }

                    $report['missing']++;

                    if ($dryRun) {
                        $report['would_create']++;
                        $report['would_create_ids'][] = (int) $customer->id;

                        continue;
                    }

                    try {
                        $hub = $this->resolver->forCustomer($customer);
                        if ($hub instanceof Conversation) {
                            $report['created']++;
                            $report['created_ids'][] = (int) $customer->id;
                        }
                    } catch (Throwable $exception) {
                        $report['errors'][] = [
                            'customer_id' => (int) $customer->id,
                            'message' => $exception->getMessage(),
                        ];
                    }
                }
            });

        return $report;
    }

    private function hubExists(Customer $customer): bool
    {
        return Conversation::query()
            ->where('contact_surface', ConversationContactSurface::Customer)
            ->where(function ($query) use ($customer): void {
                $query->where('customer_id', $customer->id)
                    ->orWhere('contact_address', 'customer:'.$customer->id);
            })
            ->exists();
    }

    private function hasLinkedPhoneConversation(Customer $customer, string $customerMorph): bool
    {
        $linkedIds = ConversationLink::query()
            ->where('linkable_type', $customerMorph)
            ->where('linkable_id', $customer->id)
            ->pluck('conversation_id');

        $stampedIds = Conversation::query()
            ->where('customer_id', $customer->id)
            ->where('contact_surface', ConversationContactSurface::Phone)
            ->pluck('id');

        $ids = $linkedIds->merge($stampedIds)->unique()->filter()->values();
        if ($ids->isEmpty()) {
            return false;
        }

        return Conversation::query()
            ->whereIn('id', $ids->all())
            ->where('contact_surface', ConversationContactSurface::Phone)
            ->exists();
    }

    /**
     * Skip when the customer's email or phone is shared across multiple customers —
     * hub creation is still per-id, but ownership for compose destinations is ambiguous.
     */
    private function isAmbiguous(Customer $customer): bool
    {
        $email = strtolower(trim((string) $customer->email));
        if ($email !== '') {
            $emailOwners = Customer::query()
                ->whereRaw('LOWER(email) = ?', [$email])
                ->limit(2)
                ->pluck('id');
            if ($emailOwners->count() > 1) {
                return true;
            }
            $emailOwner = $this->customers->forEmail($email);
            if ($emailOwner instanceof Customer && (int) $emailOwner->id !== (int) $customer->id) {
                return true;
            }
        }

        $phone = (string) $customer->phone;
        if (trim($phone) !== '') {
            $phoneOwner = $this->customers->forPhone($phone);
            // Shared phone (null owner) with a linked phone thread is still eligible for a hub;
            // only skip when the phone unambiguously belongs to someone else.
            if ($phoneOwner instanceof Customer && (int) $phoneOwner->id !== (int) $customer->id) {
                return true;
            }
        }

        return false;
    }
}

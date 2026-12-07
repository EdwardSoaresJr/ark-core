# Customer conversation hubs — inspection and reconciliation

Lifecycle writes provision customer hubs via `EnsureCustomerConversationHub` (phone↔customer link when email is eligible; customer create/update when email is added or changed). Inbox reads stay mutation-free.

## What apply mutates

`communications:reconcile-customer-hubs --apply` calls `ConversationResolver::forCustomer` for each eligible customer. That:

1. Creates the customer hub if missing (idempotent, locked).
2. May **claim unambiguous historical phone/email endpoints** that already match the customer's current phone/email: stamp `customer_id` when null, add a customer conversation link, and attach a customer participant when needed.

It does **not**:

- Overwrite a conflicting non-null `customer_id` or a foreign customer link (`ConversationAdoption::canClaim` refuses).
- Send messages, reopen resolved conversations, change assignments/owners, or alter repair-order links.
- Adopt historical email addresses that are not the customer's current email, or shared/ambiguous contacts.

Dry-run reports hubs that would be created **and** historical endpoints that would be claimed, without writing.

## Authorized read-only production inspection

Do **not** run apply on production without a separate owner authorization that names the shop and the command.

On `ark-saas-prod-1`, for one shop (example: LugsNPlugs), using the designated **read-only / cursor-comms** diagnostics identity:

```bash
# Enter the shop tenant only for SELECT diagnostics (no --apply).
php artisan tenants:run "communications:reconcile-customer-hubs --dry-run" --tenants=<tenant-id>
```

Optional SQL (read-only) to count the missing-hub condition inside the shop database:

```sql
-- Customers with a valid-looking email, a linked phone conversation, and no customer hub.
-- Adjust linkable_type if the shop uses a morph map alias.
SELECT COUNT(DISTINCT c.id) AS missing_hubs
FROM customers c
INNER JOIN conversation_links cl
  ON cl.linkable_id = c.id
INNER JOIN conversations phone
  ON phone.id = cl.conversation_id AND phone.contact_surface = 'phone'
LEFT JOIN conversations hub
  ON hub.contact_surface = 'customer'
 AND (hub.customer_id = c.id OR hub.contact_address = CONCAT('customer:', c.id))
WHERE c.email IS NOT NULL AND TRIM(c.email) <> ''
  AND hub.id IS NULL;
```

Record: inspected, missing, would_create, would_claim_endpoints, skipped_ambiguous, errors. Attach dry-run output to the release record.

## Reconciliation (data change — separate authorization)

```bash
# Dry-run first (default).
php artisan tenants:run "communications:reconcile-customer-hubs --dry-run" --tenants=<tenant-id>

# Apply only after owner names this shop and authorizes hub creation + unambiguous endpoint claims.
php artisan tenants:run "communications:reconcile-customer-hubs --apply" --tenants=<tenant-id>
```

## Coordinated release note

1. Merge Core; record the **merge commit SHA** (not the PR head if GitHub added a merge commit).
2. Set Shop `ark/core` pin to that exact SHA; verify `composer.lock`.
3. Deploy Shop only with the usual owner deploy authorization.
4. Run dry-run inspection; apply reconciliation only with a second, explicit owner authorization for that tenant.

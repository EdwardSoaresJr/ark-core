# Customer conversation hubs — inspection and reconciliation

Lifecycle writes provision customer hubs via `EnsureCustomerConversationHub` (phone↔customer link when email is eligible; customer create/update when email is added or changed). Inbox reads stay mutation-free.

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
SELECT COUNT(DISTINCT c.id) AS missing_hubs
FROM customers c
INNER JOIN conversation_links cl
  ON cl.linkable_type = 'customer' AND cl.linkable_id = c.id
INNER JOIN conversations phone
  ON phone.id = cl.conversation_id AND phone.contact_surface = 'phone'
LEFT JOIN conversations hub
  ON hub.contact_surface = 'customer'
 AND (hub.customer_id = c.id OR hub.contact_address = CONCAT('customer:', c.id))
WHERE c.email IS NOT NULL AND TRIM(c.email) <> ''
  AND hub.id IS NULL;
```

Record: inspected, missing, would_create, skipped_ambiguous, errors. Attach dry-run output to the release record.

## Reconciliation (data change — separate authorization)

```bash
# Dry-run first (default).
php artisan tenants:run "communications:reconcile-customer-hubs --dry-run" --tenants=<tenant-id>

# Apply only after owner names this shop and authorizes hub creation.
php artisan tenants:run "communications:reconcile-customer-hubs --apply" --tenants=<tenant-id>
```

The command does not send messages, reopen resolved threads, change assignments, or alter repair-order links. It only ensures hubs through `ConversationResolver::forCustomer`.

## Coordinated release note

1. Merge Core; record the **merge commit SHA** (not the PR head if GitHub added a merge commit).
2. Set Shop `ark/core` pin to that exact SHA; verify `composer.lock`.
3. Deploy Shop only with the usual owner deploy authorization.
4. Run dry-run inspection; apply reconciliation only with a second, explicit owner authorization for that tenant.

# Core #337 - Directory, contacts, and repair order workspace

## What ships

- Additive migrations only: directory organizations, people, endpoints, memberships, customer contact assignments, repair order participants and recipient overrides, scoped notes and links, merge audit events, and new nullable warranty columns on `repair_orders`. Nothing existing is altered or dropped.
- All new tables are in the portable shop archive (`config/shop-archive.php`, `config/shop-archive-fields.php`).
- Deferred work and recommendations added to an estimate are priced from current rates, not copied. A private staff note on the added concern records the historical amount and that pricing needs review.
- Reminder, cancellation, reschedule, confirmation, estimate, and invoice email still go to the existing address unless staff explicitly choose the suggested contact (`recipient=suggested`). The scheduler never changes the recipient.

## Backfill

`php artisan ark:directory:backfill-customer-people`

- Dry-run is the default. It counts and lists ambiguous endpoints and writes nothing.
- `--dry-run=false` creates one linked directory person (with phone, email, and address endpoints) for each customer that has none.
- Idempotent: customers already linked are skipped, so re-running creates nothing new.
- Phones or emails shared by more than one customer, or already in the directory, are reported as ambiguous and are never merged automatically. Staff merge them deliberately from the directory.

## Application rollback

Roll back the application, not the schema.

1. Deploy the previous release. The new tables and columns are unused by the old code and are harmless.
2. Leave the tables and data in place. Do not run `migrate:rollback` as the normal rollback.
3. To turn the feature off without a deploy, stop using it: remove the directory and contact permissions from roles in Settings, and do not use the directory, contacts, or recipient suggestion UI. Email keeps using the booking or customer address.

The migrations' `down()` methods drop the new tables and delete the data in them. They exist for local and test databases only and are not a production rollback path. Take a database backup before any destructive schema change.

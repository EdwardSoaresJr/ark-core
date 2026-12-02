# Portable Shop Archive — standalone release candidate notes

**Core pin (approved importer):** `41cc5857a0b7e2ab1b5c5f13e493f590218547b5` (Gate A/B)  
**Status:** release **candidate preparation** — do **not** publish a final distribution tag or public announcement until separately authorized.

## What this candidate is

A compatible standalone ARK Core installation that can import a Portable Shop Archive v1 without:

- Stancl / SaaS tenancy
- A SaaS subscription
- Hosted authentication
- A hosted `APP_KEY`
- Platform credentials

## Supported installation methods

Documented in [README.md](./README.md) and [vultr.md](./vultr.md):

1. **Docker Compose** (convenient default): `docker compose up -d --build`
2. **Conventional PHP/MySQL hosting** (supported operators)
3. **Local installation** where documented

Docker is convenient, not mandatory.

## Operator path

1. Install standalone Core at a revision that includes the Portable Shop Archive importer (≥ Gate A Core pin).
2. Complete `/setup` **or** use CLI import for advanced operators.
3. Upload/import the archive ZIP obtained from hosted `/app/archive-export` (or a prior standalone export).
4. Establish destination administrator credentials during setup (destination `APP_KEY` is generated locally).
5. Activate staff accounts per normal standalone procedures.
6. Reconnect supported external integrations (payments, mail, etc.) with **destination** credentials — never reuse source host secrets from the archive (they are excluded).

### CLI (advanced)

```bash
php artisan ark:shop-archive-import /path/to/archive.zip --preview
php artisan ark:shop-archive-import /path/to/archive.zip --apply --force
```

## Confidentiality

- The downloaded ZIP contains sensitive business information.
- Store it securely and restrict access.
- Portable field envelopes are **not** whole-archive encryption; the ZIP is **not** password-encrypted in v1.

## Compatibility

See [portable-shop-archive-v1.md](./portable-shop-archive-v1.md). Exporters and importers must share `format_version` / `core_format_revision` rules described there.

## Verification on a clean independent environment

Before any public tag:

1. Fresh Compose or PHP/MySQL install from the candidate revision.
2. Import a synthetic populated archive (not production customer data).
3. Confirm authenticated workflows + financial/attachment reconciliation.
4. Confirm no SaaS/Stancl dependency remains in the install path.

## Explicit non-claims

- This document does not publish a GHCR tag or GitHub Release.
- Synthetic rehearsal timings are not production performance guarantees.

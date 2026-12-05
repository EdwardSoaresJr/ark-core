# Test re-run notes (polish pass)

## Visual / contrast (completed)

- Request journey on `lnpbaseline` through receipt — `journey-steps/`
- Contrast AA sampling — `contrast/CONTRAST_SUMMARY.md` (0 fails)

## Core `PortalBookingIdentityAdoptionTest`

**Not re-green this pass.**

Worktrees under `ark-wt/ark-core-book-apt-1c` symlink `vendor` → main `ark-core/vendor`. Composer’s `$baseDir` therefore resolves to the evidence checkout, so `Tests\TestCase` / `App\` load from the wrong tree and Pest Feature `->in('Feature')` bindings do not attach (`config` / `seed` undefined).

Prior recorded result (before polish): 8/8 at Core tip `290a9c2d` on `feat/book-apt-portal-144`.

**Required to re-verify:** Composer install inside the feature worktree (or check out the branch with a real vendor), then:

```bash
./vendor/bin/pest --filter=PortalBookingIdentityAdoptionTest
```

## SaaS `BookAppointmentProductTest`

Attempted from `ark-stancl-book-apt-1c` (vendor present via demo-comms linkage).

Result: `Tests: 16, Assertions: 140, Errors: 2, Failures: 10` — including missing tenant table `directory_endpoints` during quiet-hours texting case. Treat as **harness/schema drift**, not as polish acceptance. Full product suite remains pending on a clean compatible pin set.

## Not claimed complete

- Instant confirmation journey
- Instant fallback
- Mobile service-address
- External embed
- Exhaustive #144 matrix after logout / expiry / contact change / impersonation on clean pins

# Evidence

I0 closure and QA artifacts live in this directory (`I0_CLOSURE.md`, Junie QA, CI MySQL selection, browser JSON). Discovery screenshots below are the pre-I0 lab walkthrough.

Local Herd walkthrough only (`ark-core.test`). No production customer data.

## Screenshots

| File | What it shows |
| --- | --- |
| `screenshots/01-settings-common-jobs.png` | Settings → Workflow → Common Jobs library/create form |
| `screenshots/02-ro-after-apply-zero-cost-parts-margin.png` | RO after Front Brake apply; margin presentation with zero-cost parts |
| `screenshots/03-ro-common-job-picker-behind-history.png` | Common Job picker behind Vehicle history overlay |

## Lab notes

- Seeded `DemoWorkTemplatesSeeder` on local DB (was empty).  
- Artisan apply confirmed null cost → `part_cost_cents=0`.  
- Multi-labor historical override confirmed sum duplication (3.25×2=6.50).  
- Local labor rate $165/hr (`default_labor_rate_cents=16500`).

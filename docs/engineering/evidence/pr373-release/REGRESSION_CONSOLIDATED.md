# PR #373 consolidated regression (pre-merge)

**Owner-accepted UI SHA:** `500c54251450b8d9f1a070145b53b6ad5920c47a`  
**Release tip under test:** `4db9e7a44cec6c3015b1ce0be65e47200283fb6a` (gate-alignment commits after acceptance)  
**Worktree:** `/Users/edwardsoares/Herd/ark-core-ro-financial`

## Commands and results

| Suite | Command | Result |
| --- | --- | --- |
| Financial inheritance / integrity / fees / settings | `php bin/pest tests/Feature/Operations/FinancialTreatmentInheritanceTest.php tests/Feature/Operations/FinancialHistoricalIntegrityTest.php tests/Feature/Operations/EstimateFinancialAuthorityTest.php tests/Feature/Operations/ShopSettingsFinancialTablerTest.php tests/Feature/Operations/ShopFeeAppliesToTest.php` | **72/72 pass** |
| Payments + Financial directories | `php bin/pest tests/Feature/Operations/Payments tests/Feature/Operations/Financial` | **266/267 pass**; 1 fixed afterward (`RepairOrderDefaultDepositTest` copy) |
| Default deposit (post-fix) | `php bin/pest tests/Feature/Operations/Financial/RepairOrderDefaultDepositTest.php --filter='financial rail prefills'` | pass (included in tip) |
| Line/modal worksheet | `php bin/pest tests/Feature/Operations/RepairOrderLineEditParityTest.php tests/Feature/Operations/RepairOrderBuilderWorkspaceModalTest.php tests/Feature/Operations/RepairOrderWorksheetTablerTest.php` | **17/19 pass**; 2 Dragon UI asserts fail locally without sibling `ark-saas` (`migrateHostedDragon` no-ops). Not a financial-controls product defect. |
| Authorization | `php bin/pest tests/Feature/Operations/AuthorizationIntegrityTest.php tests/Feature/Operations/CustomerAuthorizationTest.php tests/Feature/Operations/ShopFeePerConcernAuthorizationTest.php` | **57/57 pass** |
| Payment timestamps / GoPay / workspace / collection | `php bin/pest tests/Feature/Operations/Payments/IntegratedPaymentTimestampAuthorityTest.php tests/Feature/Operations/Payments/PlatformGoPayTest.php tests/Feature/Operations/Payments/PaymentWorkspaceTest.php tests/Feature/Operations/CollectionListCardsTest.php` | **31/31 pass** |
| JS dropdown / dirty / memory / modal | `node --test resources/js/ark-line-financial-dropdown.test.js resources/js/ark-workspace-modal-dismissal.test.js resources/js/ark-ro-workspace-memory.test.js resources/js/ark-workspace-dirty.test.js` | **24/24 pass** |

## Gate alignment commits (after owner UI SHA)

- `fa9748d7` — deposit/tax settings expectations + known-failure cleanup  
- `4db9e7a4` — default-deposit rail copy expectation  

## Certification RC (immutable, untouched)

- Core `295599dc` · Stancl `482cbe5a`

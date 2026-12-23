# Estimate deposit policy

Required deposits, staff suggestions, scheduling gates, and voluntary advance payments are separate.

## Collection modes

- **Disabled.** No required deposit is calculated.
- **Manually requested.** A required deposit exists only after staff request one.
- **Automatically calculated.** The shop sets independent percentages of approved parts and approved labor, or a fixed-dollar amount.

Staff-facing suggested deposits remain conversation prep. They are not portal collection policy. Manual and automatic collection use the same calculation rules. A manual shop may show a nonzero suggested deposit while the required deposit stays zero until staff request one.

Repair-order amounts stay distinct. Suggested is the current calculation. Requested is the required deposit after a staff request or automatic calculation against approved work. Received is money still held after deposit refunds. Outstanding required is requested minus received. Remaining collectible is the approved balance still collectible, or the recommended balance when nothing is approved yet. Unapplied deposits already net refunds, so remaining collectible does not subtract those refunds a second time.

Unsaved shops keep the previous suggested-deposit semantics: parts and diagnostic labor, with line tax and shop fees included. Saving the Deposits form stores the unified percentages, tax-and-fee flag, thresholds, and exclusions.

## Calculation order

Automatic deposits use approved estimate totals after standing discounts.

1. A billing-class exclusion returns zero.
2. Eligible bases are approved net parts and approved net labor. Labor includes sublet. Packages follow the labor percentage.
3. Applicable taxes and fees are added to those bases only when the shop includes them. They are allocated in proportion to the parts and labor bases.
4. A minimum approved-parts threshold zeros the parts base when it is not met.
5. A minimum approved-repair threshold returns zero when the approved total is below it.
6. Percentage deposits round each base independently to the nearest cent. Fixed-dollar deposits use the configured amount.
7. A zero eligible calculation never becomes a required deposit, even when a minimum deposit is configured.
8. A positive amount below the minimum is raised to the minimum.
9. The maximum automatic amount caps a positive calculation.
10. The result never exceeds the approved collectible total.

Voluntary payments may collect the remaining approved balance after any outstanding required deposit. They never create a required deposit. Customers may enter a smaller amount, up to the outstanding required deposit or remaining collectible balance. Opening the card form does not create a payment reservation; the reservation starts when the customer submits.

## Historical amounts

Authorization freezes the required deposit for that approved total. Changing shop settings does not rewrite that frozen amount. A later staff request, waiver, custom percentage, or restored shop default writes a new frozen amount. Additional approval that changes the approved total recalculates from the current repair-order policy.

Existing `automatic_parts` and `automatic_total` settings keep their previous calculation until the shop saves the automatic collection form.

## Legacy mapping

| Stored policy | Parts | Labor | Taxes and fees |
| --- | ---: | ---: | --- |
| Automatic parts, full | 100% | 0% | Previous suggested-parts basis |
| Automatic parts, percent | stored percent | 0% | Previous suggested-parts basis |
| Automatic total, full | 100% | 100% | Included in the approved total |
| Automatic total, percent | stored percent | stored percent | Included in the approved total |
| Automatic total or parts, fixed | n/a | n/a | Fixed amount capped at the approved total |

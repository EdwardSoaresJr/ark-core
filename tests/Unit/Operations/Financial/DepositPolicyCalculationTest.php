<?php

use App\Ark\Operations\Financial\DepositPolicyCalculation;
use App\Ark\Operations\Financial\ShopDepositAmountKind;

test('automatic deposit examples round independently and cap at the approved total', function (int $parts, int $labor, int $partsPercent, int $laborPercent, int $expected) {
    $amount = (new DepositPolicyCalculation)->automaticCents(
        approvedPartsCents: $parts,
        approvedLaborCents: $labor,
        approvedPackageCents: 0,
        approvedTaxCents: 0,
        approvedFeeCents: 0,
        approvedTotalCents: $parts + $labor,
        partsPercent: $partsPercent,
        laborPercent: $laborPercent,
        amountKind: ShopDepositAmountKind::Percent,
        fixedCents: 0,
        includeTaxAndFees: false,
        minApprovedPartsCents: 0,
        minApprovedRepairCents: 0,
        minDepositCents: 0,
        maxDepositCents: 0,
    );

    expect($amount)->toBe($expected);
})->with([
    'full parts' => [10000, 20000, 100, 0, 10000],
    'partial parts' => [10000, 20000, 50, 0, 5000],
    'full labor' => [10000, 20000, 0, 100, 20000],
    'partial labor' => [10000, 20000, 0, 50, 10000],
    'mixed' => [10000, 20000, 100, 25, 15000],
    'half of approved work' => [10000, 20000, 50, 50, 15000],
    'full parts and labor' => [10000, 20000, 100, 100, 30000],
]);

test('minimum deposit never creates a required amount from a zero base', function () {
    $amount = (new DepositPolicyCalculation)->automaticCents(
        approvedPartsCents: 0,
        approvedLaborCents: 63878,
        approvedPackageCents: 0,
        approvedTaxCents: 0,
        approvedFeeCents: 0,
        approvedTotalCents: 63878,
        partsPercent: 100,
        laborPercent: 0,
        amountKind: ShopDepositAmountKind::Percent,
        fixedCents: 0,
        includeTaxAndFees: false,
        minApprovedPartsCents: 0,
        minApprovedRepairCents: 0,
        minDepositCents: 5000,
        maxDepositCents: 0,
    );

    expect($amount)->toBe(0);
});

test('maximum automatic deposit and approved total cap the collectible amount', function () {
    $calculation = new DepositPolicyCalculation;

    expect($calculation->automaticCents(
        approvedPartsCents: 20000,
        approvedLaborCents: 20000,
        approvedPackageCents: 0,
        approvedTaxCents: 0,
        approvedFeeCents: 0,
        approvedTotalCents: 40000,
        partsPercent: 100,
        laborPercent: 100,
        amountKind: ShopDepositAmountKind::Percent,
        fixedCents: 0,
        includeTaxAndFees: false,
        minApprovedPartsCents: 0,
        minApprovedRepairCents: 0,
        minDepositCents: 0,
        maxDepositCents: 15000,
    ))->toBe(15000)
        ->and($calculation->automaticCents(
            approvedPartsCents: 1000,
            approvedLaborCents: 1000,
            approvedPackageCents: 0,
            approvedTaxCents: 0,
            approvedFeeCents: 0,
            approvedTotalCents: 2000,
            partsPercent: 0,
            laborPercent: 0,
            amountKind: ShopDepositAmountKind::Fixed,
            fixedCents: 90000,
            includeTaxAndFees: false,
            minApprovedPartsCents: 0,
            minApprovedRepairCents: 0,
            minDepositCents: 0,
            maxDepositCents: 0,
        ))->toBe(2000);
});

<?php

use App\Ark\Operations\RepairOrders\RepairOrder;
use App\Ark\Operations\WorkTemplates\WorkTemplate;
use App\Models\User;

/**
 * @return array{lock_version: int, preview_fingerprint: string}
 */
function cannedJobApplyFields(User $user, RepairOrder $repairOrder, WorkTemplate $template): array
{
    $preview = test()->actingAs($user)
        ->getJson(route('operations.repair-orders.work-templates.preview', [$repairOrder, $template]))
        ->assertOk()
        ->json();

    return [
        'lock_version' => (int) $preview['lock_version'],
        'preview_fingerprint' => (string) $preview['preview_fingerprint'],
    ];
}

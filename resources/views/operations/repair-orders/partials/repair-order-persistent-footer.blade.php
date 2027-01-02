@php
    $footerActor = auth()->user();
    $currentSituation = $currentSituation ?? \App\Ark\Orientation\Orientation::forRepairOrder($repairOrder, \App\Ark\Orientation\OrientationDensity::Full);
    $workspaceStrip = $workspaceStrip ?? \App\Ark\Operations\RepairOrders\RepairOrderWorkspaceStripProjection::for($repairOrder, 'presentation', $footerActor);
    $repairOrderFooter = $repairOrderFooter ?? \App\Ark\Operations\RepairOrders\RepairOrderFooterProjection::for($repairOrder, $footerActor);
@endphp
@include('operations.repair-orders.partials.repair-order-orientation-header', [
    'repairOrder' => $repairOrder,
    'currentSituation' => $currentSituation,
    'workspaceStrip' => $workspaceStrip,
    'repairOrderFooter' => $repairOrderFooter,
    'financial' => $financial ?? null,
    'estimatingTools' => $estimatingTools ?? null,
    'dockPrimaryAction' => $dockPrimaryAction ?? null,
    'footerWorkspaceFallback' => route('operations.repair-orders.show', $repairOrder),
])

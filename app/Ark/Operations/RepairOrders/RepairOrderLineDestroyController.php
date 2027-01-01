<?php

namespace App\Ark\Operations\RepairOrders;

use App\Ark\Operations\Maintenance\CancelEngineOilServiceAction;
use App\Ark\Operations\Maintenance\MaintenanceService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use RuntimeException;

class RepairOrderLineDestroyController
{
    public function __invoke(
        Request $request,
        RepairOrder $repairOrder,
        RepairOrderLine $line,
        RepairOrderConcurrency $concurrency,
        CancelEngineOilServiceAction $cancelEngineOil,
        DestroyRepairOrderLine $destroyLine,
    ): RedirectResponse {
        abort_unless($line->repair_order_id === $repairOrder->id, 404);
        $repairOrder->ensureOpenForEditing();
        $concurrency->guard($request, $repairOrder);
        $concernId = $line->repair_order_concern_id;
        $returnToJob = $request->input('return_to') === 'job' && $concernId;

        $maintenance = MaintenanceService::query()
            ->where('repair_order_line_id', $line->id)
            ->first();

        if ($maintenance !== null && ! $maintenance->hasConfirmedEvent()) {
            $cancelEngineOil->handle($maintenance, $request->user());

            if ($returnToJob) {
                return redirect()
                    ->route('operations.repair-orders.jobs.show', [$repairOrder, $concernId])
                    ->with('status', 'Engine oil service removed.');
            }

            return redirect()
                ->route('operations.repair-orders.show', $repairOrder)
                ->withFragment('estimate-lines')
                ->with('status', 'Engine oil service removed.')
                ->with(WorksheetContinuity::SESSION_SCOPE, WorksheetContinuity::LINES);
        }

        try {
            $destroyLine->destroy($repairOrder, $line, $request->user());
        } catch (RuntimeException $exception) {
            return redirect()
                ->back()
                ->withErrors(['line' => $exception->getMessage()]);
        }

        if ($returnToJob) {
            return redirect()
                ->route('operations.repair-orders.jobs.show', [$repairOrder, $concernId])
                ->with('status', 'Saved');
        }

        return redirect()
            ->route('operations.repair-orders.show', $repairOrder)
            ->withFragment('estimate-lines')
            ->with('status', 'Saved')
            ->with(WorksheetContinuity::SESSION_SCOPE, WorksheetContinuity::LINES);
    }
}

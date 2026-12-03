<?php

declare(strict_types=1);

namespace App\Ark\Operations\Directory\Http;

use App\Ark\Operations\Conversations\ConversationCollaborationAccess;
use App\Ark\Operations\Directory\Correspondence\DirectoryContactLinker;
use App\Ark\Operations\Directory\DirectoryPerson;
use App\Ark\Operations\RepairOrders\RepairOrder;
use App\Ark\Runtime\Authorization\ArkCapability;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** Threads linked to one directory person. Each stays its own conversation. */
final class DirectoryPersonCorrespondenceController
{
    public function __invoke(Request $request, DirectoryPerson $person, DirectoryContactLinker $linker, ConversationCollaborationAccess $access): View
    {
        $user = $request->user();

        $threads = $linker->correspondenceForPerson($person)
            ->filter(fn (array $row): bool => $access->canViewConversation($user, $row['conversation']))
            ->values();

        $loggableRepairOrders = $user->can(ArkCapability::RepairOrdersManage->value)
            ? RepairOrder::query()->where('warranty_adjuster_person_id', $person->id)->orderByDesc('id')->limit(15)->get()
                ->reject(fn (RepairOrder $repairOrder): bool => $repairOrder->isTerminal())->values()
            : collect();

        return view('operations.directory.people.correspondence', [
            'person' => $person,
            'threads' => $threads,
            'loggableRepairOrders' => $loggableRepairOrders,
        ]);
    }
}

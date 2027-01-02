<?php

namespace App\Ark\Operations\RepairOrders;

use App\Ark\Runtime\Authorization\ArkCapability;
use App\Ark\Runtime\Preferences\RepairOrderJobSectionPreference;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class RepairOrderJobSectionDefaultController
{
    public function __invoke(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'sections' => ['present', 'array'],
            'sections.*' => ['string', Rule::in(RepairOrderJobSectionPreference::SECTIONS)],
        ]);

        $user = $request->user();
        abort_unless($user instanceof User, 403);
        abort_unless($user->can(ArkCapability::RepairOrdersView->value), 403);

        $sections = RepairOrderJobSectionPreference::persist($user, $validated['sections']);

        return response()->json([
            'ok' => true,
            'sections' => $sections,
        ]);
    }
}

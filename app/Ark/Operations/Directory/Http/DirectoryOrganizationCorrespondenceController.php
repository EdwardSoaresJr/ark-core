<?php

declare(strict_types=1);

namespace App\Ark\Operations\Directory\Http;

use App\Ark\Operations\Conversations\ConversationCollaborationAccess;
use App\Ark\Operations\Directory\Correspondence\DirectoryContactLinker;
use App\Ark\Operations\Directory\DirectoryOrganization;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * One organization's correspondence across every linked thread. A list of threads, not one merged thread.
 */
final class DirectoryOrganizationCorrespondenceController
{
    public function __invoke(Request $request, DirectoryOrganization $organization, DirectoryContactLinker $linker, ConversationCollaborationAccess $access): View
    {
        $user = $request->user();

        $threads = $linker->correspondenceFor($organization)
            ->filter(fn (array $row): bool => $access->canViewConversation($user, $row['conversation']))
            ->values();

        return view('operations.directory.organizations.correspondence', [
            'organization' => $organization,
            'threads' => $threads,
        ]);
    }
}

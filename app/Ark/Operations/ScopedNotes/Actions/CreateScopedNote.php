<?php

declare(strict_types=1);

namespace App\Ark\Operations\ScopedNotes\Actions;

use App\Ark\Operations\ScopedNotes\Enums\ScopedNoteScope;
use App\Ark\Operations\ScopedNotes\Enums\ScopedNoteVisibility;
use App\Ark\Operations\ScopedNotes\ScopedNote;
use App\Ark\Operations\ScopedNotes\ScopedNoteTargets;
use App\Models\User;
use InvalidArgumentException;

final class CreateScopedNote
{
    public function __construct(private readonly ScopedNoteTargets $targets) {}

    /**
     * Visibility defaults to internal. customer_authorized is accepted only when the caller passes
     * $allowCustomerAuthorized, which controllers set from an explicit confirmation field.
     */
    public function handle(
        ?User $actor,
        ScopedNoteScope $scope,
        int $scopeId,
        string $body,
        ScopedNoteVisibility $visibility = ScopedNoteVisibility::Internal,
        bool $pinned = false,
        bool $allowCustomerAuthorized = false,
    ): ScopedNote {
        $body = trim($body);
        if ($body === '') {
            throw new InvalidArgumentException('A note needs text.');
        }

        if ($visibility === ScopedNoteVisibility::CustomerAuthorized && ! $allowCustomerAuthorized) {
            throw new InvalidArgumentException('Customer-authorized notes need explicit confirmation.');
        }

        if ($this->targets->find($scope, $scopeId) === null) {
            throw new InvalidArgumentException('That '.strtolower($scope->label()).' does not exist.');
        }

        return ScopedNote::query()->create([
            'scope_type' => $scope,
            'scope_id' => $scopeId,
            'body' => $body,
            'visibility' => $visibility,
            'pinned' => $pinned,
            'created_by_user_id' => $actor?->id,
            'updated_by_user_id' => $actor?->id,
        ]);
    }
}

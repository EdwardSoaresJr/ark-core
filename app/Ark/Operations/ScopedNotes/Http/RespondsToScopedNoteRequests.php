<?php

declare(strict_types=1);

namespace App\Ark\Operations\ScopedNotes\Http;

use App\Ark\Operations\ScopedNotes\Enums\ScopedNoteVisibility;
use App\Ark\Operations\ScopedNotes\ScopedNote;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

trait RespondsToScopedNoteRequests
{
    protected function visibilityFrom(Request $request): ScopedNoteVisibility
    {
        return ScopedNoteVisibility::tryFrom((string) $request->input('visibility', '')) ?? ScopedNoteVisibility::Internal;
    }

    /** Customer-authorized wording is never inferred; the staff member must tick the confirmation. */
    protected function confirmedCustomerAuthorized(Request $request): bool
    {
        return $request->boolean('customer_authorized_confirm');
    }

    /** @return array<string, mixed> */
    protected function present(ScopedNote $note): array
    {
        return [
            'id' => $note->id,
            'scope' => $note->scope_type->value,
            'scope_id' => (int) $note->scope_id,
            'body' => $note->body,
            'visibility' => $note->visibility->value,
            'pinned' => (bool) $note->pinned,
            'resolved' => $note->resolved_at !== null,
            'archived' => $note->archived_at !== null,
            'created_at' => $note->created_at?->toIso8601String(),
        ];
    }

    protected function done(Request $request, ScopedNote $note, string $status, int $httpStatus = 200): JsonResponse|RedirectResponse
    {
        if ($request->expectsJson()) {
            return response()->json(['message' => $status, 'note' => $this->present($note)], $httpStatus);
        }

        return back()->with('status', $status);
    }

    protected function refuse(Request $request, string $message): JsonResponse|RedirectResponse
    {
        if ($request->expectsJson()) {
            return response()->json(['message' => $message, 'errors' => ['note' => [$message]]], 422);
        }

        return back()->withInput()->withErrors(['note' => $message]);
    }
}

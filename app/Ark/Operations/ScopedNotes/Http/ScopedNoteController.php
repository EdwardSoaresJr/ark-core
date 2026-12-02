<?php

declare(strict_types=1);

namespace App\Ark\Operations\ScopedNotes\Http;

use App\Ark\Operations\ScopedNotes\Actions\ArchiveScopedNote;
use App\Ark\Operations\ScopedNotes\Actions\CreateScopedNote;
use App\Ark\Operations\ScopedNotes\Actions\ResolveScopedNote;
use App\Ark\Operations\ScopedNotes\Actions\SetScopedNotePinned;
use App\Ark\Operations\ScopedNotes\Actions\UpdateScopedNote;
use App\Ark\Operations\ScopedNotes\Enums\ScopedNoteScope;
use App\Ark\Operations\ScopedNotes\Enums\ScopedNoteVisibility;
use App\Ark\Operations\ScopedNotes\Queries\ScopedNotesQuery;
use App\Ark\Operations\ScopedNotes\ScopedNote;
use App\Ark\Operations\ScopedNotes\ScopedNoteAuthorization;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use InvalidArgumentException;

/**
 * Generic staff CRUD for scoped notes. Capability depends on the note's scope:
 * repair order and vehicle -> repair orders / vehicles / customers manage, customer -> customers manage,
 * organization and person -> directory manage.
 */
final class ScopedNoteController
{
    use RespondsToScopedNoteRequests;

    public function __construct(private readonly ScopedNoteAuthorization $authorization) {}

    public function index(Request $request, ScopedNotesQuery $query): JsonResponse
    {
        $data = $request->validate([
            'scope' => ['required', Rule::in(ScopedNoteScope::values())],
            'scope_id' => ['required', 'integer', 'min:1'],
        ]);
        $scope = ScopedNoteScope::from($data['scope']);
        abort_unless($this->authorization->canRead($request->user(), $scope), 403);

        return response()->json([
            'notes' => $query->forScope($scope, (int) $data['scope_id'])->map(fn (ScopedNote $note): array => $this->present($note))->all(),
        ]);
    }

    public function store(Request $request, CreateScopedNote $create): JsonResponse|RedirectResponse
    {
        $data = $request->validate([
            'scope' => ['required', Rule::in(ScopedNoteScope::values())],
            'scope_id' => ['required', 'integer', 'min:1'],
            'body' => ['required', 'string', 'max:5000'],
            'visibility' => ['nullable', Rule::in(ScopedNoteVisibility::values())],
            'pinned' => ['nullable', 'boolean'],
        ]);
        $scope = ScopedNoteScope::from($data['scope']);
        abort_unless($this->authorization->canWrite($request->user(), $scope), 403);

        try {
            $note = $create->handle(
                $request->user(),
                $scope,
                (int) $data['scope_id'],
                $data['body'],
                $this->visibilityFrom($request),
                $request->boolean('pinned'),
                $this->confirmedCustomerAuthorized($request),
            );
        } catch (InvalidArgumentException $exception) {
            return $this->refuse($request, $exception->getMessage());
        }

        return $this->done($request, $note, 'Note added.', 201);
    }

    public function update(Request $request, ScopedNote $note, UpdateScopedNote $update): JsonResponse|RedirectResponse
    {
        $this->authorize($request, $note);
        $data = $request->validate([
            'body' => ['nullable', 'string', 'max:5000'],
            'visibility' => ['nullable', Rule::in(ScopedNoteVisibility::values())],
        ]);

        try {
            $update->handle(
                $note,
                $request->user(),
                $data['body'] ?? null,
                filled($data['visibility'] ?? null) ? ScopedNoteVisibility::from($data['visibility']) : null,
                $this->confirmedCustomerAuthorized($request),
            );
        } catch (InvalidArgumentException $exception) {
            return $this->refuse($request, $exception->getMessage());
        }

        return $this->done($request, $note->refresh(), 'Note updated.');
    }

    public function pin(Request $request, ScopedNote $note, SetScopedNotePinned $pin): JsonResponse|RedirectResponse
    {
        $this->authorize($request, $note);

        try {
            $pin->handle($note, $request->user(), true);
        } catch (InvalidArgumentException $exception) {
            return $this->refuse($request, $exception->getMessage());
        }

        return $this->done($request, $note->refresh(), 'Note pinned.');
    }

    public function unpin(Request $request, ScopedNote $note, SetScopedNotePinned $pin): JsonResponse|RedirectResponse
    {
        $this->authorize($request, $note);
        $pin->handle($note, $request->user(), false);

        return $this->done($request, $note->refresh(), 'Note unpinned.');
    }

    public function resolve(Request $request, ScopedNote $note, ResolveScopedNote $resolve): JsonResponse|RedirectResponse
    {
        $this->authorize($request, $note);
        $resolve->handle($note, $request->user(), true);

        return $this->done($request, $note->refresh(), 'Note resolved.');
    }

    public function reopen(Request $request, ScopedNote $note, ResolveScopedNote $resolve): JsonResponse|RedirectResponse
    {
        $this->authorize($request, $note);
        $resolve->handle($note, $request->user(), false);

        return $this->done($request, $note->refresh(), 'Note reopened.');
    }

    public function archive(Request $request, ScopedNote $note, ArchiveScopedNote $archive): JsonResponse|RedirectResponse
    {
        $this->authorize($request, $note);
        $archive->handle($note, $request->user());

        return $this->done($request, $note->refresh(), 'Note archived.');
    }

    private function authorize(Request $request, ScopedNote $note): void
    {
        abort_unless($this->authorization->canWrite($request->user(), $note->scope_type), 403);
    }
}

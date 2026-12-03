@php
    $errors = $errors ?? new \Illuminate\Support\ViewErrorBag;
    use App\Ark\Operations\Conversations\Conversation;
    use App\Ark\Operations\Directory\Correspondence\DirectoryContactLinker;
    use App\Ark\Operations\Directory\Correspondence\UnambiguousDirectoryLookup;
    use App\Ark\Runtime\Authorization\ArkCapability;

    /** Link this thread to a directory contact or organization. Uses conversation_links; copies no messages. */
    $linkConversation = isset($conversationId) && $conversationId ? Conversation::query()->find($conversationId) : null;
    $linkUser = auth()->user();
    $canLinkContacts = $linkConversation !== null && (bool) $linkUser?->can(ArkCapability::DirectoryManage->value);
@endphp
@if ($canLinkContacts)
    @php
        $linkedContacts = app(DirectoryContactLinker::class)->linkedFor($linkConversation);
        $suggestion = app(UnambiguousDirectoryLookup::class)->suggestionFor($linkConversation);
        $linkedKeys = $linkedContacts->map(fn ($owner) => $owner->getMorphClass().':'.$owner->getKey())->all();
        $offers = $suggestion['candidates']->reject(fn ($owner) => in_array($owner->getMorphClass().':'.$owner->getKey(), $linkedKeys, true));
        $threadIsDirect = in_array($linkConversation->contact_surface->value, ['phone', 'email'], true);
        $ownerLabel = fn ($owner) => $owner instanceof \App\Ark\Operations\Directory\DirectoryPerson ? $owner->name() : $owner->displayName();
    @endphp
    <section class="p-3 border-bottom" aria-labelledby="comms-context-directory" data-directory-link-panel>
        <div class="subheader mb-2" id="comms-context-directory">Contacts &amp; organizations</div>

        @foreach ($linkedContacts as $owner)
            <div class="d-flex align-items-center gap-2 mb-2 small" data-directory-linked="{{ $owner->getMorphClass() }}:{{ $owner->getKey() }}">
                <x-tabler.icon :name="$owner instanceof \App\Ark\Operations\Directory\DirectoryOrganization ? 'building' : 'user'" />
                <a class="fw-medium text-truncate" href="{{ route($owner instanceof \App\Ark\Operations\Directory\DirectoryOrganization ? 'operations.directory.organizations.show' : 'operations.directory.people.show', $owner) }}">{{ $ownerLabel($owner) }}</a>
                <form method="post" action="{{ route('operations.directory.contact-links.destroy', ['conversation' => $linkConversation->id, 'type' => $owner->getMorphClass(), 'id' => $owner->getKey()]) }}" class="ms-auto">
                    @csrf
                    @method('DELETE')
                    <button class="btn btn-sm btn-ghost-secondary" title="Remove this link. The thread and its messages are kept.">Unlink</button>
                </form>
            </div>
        @endforeach

        @if ($offers->isNotEmpty())
            <div class="small text-secondary mb-1" data-directory-suggestion="{{ $suggestion['status'] }}">
                {{ $suggestion['status'] === 'unambiguous' ? 'This '.$linkConversation->contact_surface->value.' matches a directory record:' : 'This '.$linkConversation->contact_surface->value.' is shared by several records. Choose the right one:' }}
            </div>
            @foreach ($offers as $owner)
                <form method="post" action="{{ route('operations.directory.contact-links.store', $linkConversation->id) }}" class="d-flex align-items-center gap-2 mb-1 small">
                    @csrf
                    <input type="hidden" name="type" value="{{ $owner->getMorphClass() }}">
                    <input type="hidden" name="id" value="{{ $owner->getKey() }}">
                    <span class="text-truncate">{{ $ownerLabel($owner) }}</span>
                    <button class="btn btn-sm ms-auto">Link</button>
                </form>
            @endforeach
        @endif

        <details class="mt-2" x-data="{ type: 'person', query: '', results: [], picked: null, async search() { if (this.query.length < 2) { this.results = []; return; } const r = await fetch(@js(route('operations.directory.search')) + '?q=' + encodeURIComponent(this.query), { headers: { Accept: 'application/json' } }); const j = await r.json(); this.results = j.results ?? j.data ?? j; } }">
            <summary class="small text-primary" role="button">Link a contact or organization</summary>
            <div class="mt-2">
                <input type="search" class="form-control form-control-sm mb-1" placeholder="Search directory" x-model="query" @input.debounce.300ms="search()" autocomplete="off">
                <template x-for="row in results" :key="row.type + row.id">
                    <form method="post" action="{{ route('operations.directory.contact-links.store', $linkConversation->id) }}" class="d-flex align-items-center gap-2 mb-1 small">
                        @csrf
                        <input type="hidden" name="type" :value="row.type">
                        <input type="hidden" name="id" :value="row.id">
                        <span class="text-truncate" x-text="row.name"></span>
                        <button class="btn btn-sm ms-auto">Link</button>
                    </form>
                </template>
            </div>
        </details>

        @if ($threadIsDirect && $suggestion['status'] === 'none')
            <details class="mt-2">
                <summary class="small text-primary" role="button">Create contact from this {{ $linkConversation->contact_surface->value }}</summary>
                <form method="post" action="{{ route('operations.directory.contact-links.new-person', $linkConversation->id) }}" class="mt-2">
                    @csrf
                    <div class="row g-1 mb-1">
                        <div class="col"><input name="first_name" class="form-control form-control-sm" placeholder="First name" required maxlength="120"></div>
                        <div class="col"><input name="last_name" class="form-control form-control-sm" placeholder="Last name" maxlength="120"></div>
                    </div>
                    <button class="btn btn-sm btn-primary w-100">Create and link</button>
                </form>
            </details>
        @endif
        @if ($errors->has('first_name'))
            <div class="text-danger small mt-1">{{ $errors->first('first_name') }}</div>
        @endif
    </section>
@endif

@php
    $formHeading = $formHeading ?? 'Sign in';
    $formSubheading = $formSubheading ?? 'Email address or mobile number on file with the shop.';
    $submitLabel = $submitLabel ?? 'Send Code';
    $contactPlaceholder = 'Email or mobile number';
    $shopContactHref = $shopContactHref ?? null;
    $shopContactLabel = $shopContactLabel ?? 'Contact our shop';
@endphp

<section class="public-panel public-panel--accent">
    <h2 class="text-xl font-bold tracking-tight text-[color:var(--public-text)]">{{ $formHeading }}</h2>
    <p class="mt-1.5 text-sm leading-relaxed text-[color:var(--public-text-muted)] sm:text-base">{{ $formSubheading }}</p>

    @if (session('portal_access_easter_egg'))
        <p class="mt-4 rounded-md border border-[color:var(--public-border)] bg-[color:var(--public-surface-input)] px-3 py-2.5 text-sm leading-relaxed text-[color:var(--public-text)]">
            {{ session('portal_access_easter_egg') }}
        </p>
    @endif

    <form method="POST" action="{{ route('portal.access.challenges.store') }}" class="mt-6 space-y-4">
        @csrf

        <div>
            <label for="contact" class="block text-sm font-semibold text-[color:var(--public-text)]">Email or mobile number</label>
            <input
                id="contact"
                name="contact"
                type="text"
                inputmode="email"
                autocomplete="username"
                value="{{ old('contact') }}"
                required
                class="public-surface-input mt-2 w-full rounded-[var(--public-radius-control)] border border-[color:var(--public-border)] bg-[color:var(--public-surface-input,#fff)] px-3 py-2.5 text-sm text-[color:var(--public-text)] shadow-sm focus:border-[color:var(--public-link)] focus:outline-none focus:ring-2 focus:ring-[color:rgb(var(--public-link-rgb)/0.22)]"
                placeholder="{{ $contactPlaceholder }}"
            >
            @error('contact')
                <p class="mt-2 text-sm font-semibold text-red-700 dark:text-red-300">{{ $message }}</p>
            @enderror
        </div>

        <button type="submit" class="public-btn-primary">
            {{ $submitLabel }}
        </button>
    </form>

    @if (filled($shopContactHref))
        <p class="mt-5 text-center text-sm text-[color:var(--public-text-muted)]">
            Need help signing in?
            <a href="{{ $shopContactHref }}" class="font-semibold text-[color:var(--public-link)] underline underline-offset-2 decoration-[color:var(--public-link)]/40 hover:text-[color:var(--public-link-hover)] hover:decoration-[color:var(--public-link-hover)]">
                {{ $shopContactLabel }}
            </a>
        </p>
    @endif
</section>

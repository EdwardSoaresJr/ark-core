@php
    $bookContinuation = (bool) ($bookContinuation ?? false);
    $retryAccessUrl = $bookContinuation
        ? route('portal.access', ['return' => '/book'])
        : route('portal.access');
    $codeWasRequested = (bool) ($hasPendingChallenge ?? false) || filled($destinationLabel ?? null) || session()->has('portal_access_notice');
@endphp

<x-portal.app a11y-screen="portal-verify">
    <x-customer.split-page variant="public" :sticky-rail="false">
        <x-slot:primary>
            <div class="public-hero">
                @if ($bookContinuation)
                    <p class="public-hero__eyebrow">Almost there</p>
                    <h1 class="public-hero__title">Enter your 6-digit code</h1>
                @else
                    <p class="public-hero__eyebrow">My Account</p>
                    <h1 class="public-hero__title">Enter your 6-digit code</h1>
                @endif

                <div class="public-hero__lede">
                    @if (filled($destinationLabel ?? null))
                        <p>
                            We sent a code to <span class="font-semibold text-[color:var(--public-text)]">{{ $destinationLabel }}</span>.
                            Enter it below to continue.
                        </p>
                    @else
                        <p>Enter the 6-digit code we sent to your email or phone.</p>
                    @endif
                    <p class="mt-2 text-sm text-[color:var(--public-text-muted)]">
                        Don’t see it? Check texts or spam, then wait a minute before trying again.
                    </p>
                </div>
            </div>
        </x-slot:primary>

        <x-slot:rail>
            <section class="public-panel public-panel--accent">
                @if (session('portal_access_notice'))
                    <p class="rounded-lg border border-[color:var(--public-border)] bg-[color:var(--public-surface-input,#fff)] px-4 py-3 text-sm leading-6 text-[color:var(--public-text-muted)]">
                        {{ session('portal_access_notice') }}
                    </p>
                @endif

                <form method="POST" action="{{ route('portal.access.verify.store') }}" @class(['space-y-4', 'mt-6' => session('portal_access_notice')])>
                    @csrf

                    <div>
                        <label for="code" class="block text-sm font-semibold text-[color:var(--public-text)]">6-digit code</label>
                        <input
                            id="code"
                            name="code"
                            type="text"
                            inputmode="numeric"
                            autocomplete="one-time-code"
                            pattern="\d{6}"
                            maxlength="6"
                            required
                            class="public-surface-input mt-2 w-full rounded-[var(--public-radius-control)] border border-[color:var(--public-border)] bg-[color:var(--public-surface-input,#fff)] px-3 py-2.5 text-center text-lg tracking-[0.35em] text-[color:var(--public-text)] shadow-sm focus:border-[color:var(--public-link)] focus:outline-none focus:ring-2 focus:ring-[color:rgb(var(--public-link-rgb)/0.22)]"
                            placeholder="000000"
                        >
                        @error('code')
                            <p class="mt-2 text-sm font-semibold text-red-700 dark:text-red-300">{{ $message }}</p>
                        @enderror
                    </div>

                    <button type="submit" class="public-btn-primary">
                        Continue
                    </button>
                </form>

                <p class="mt-4 text-center text-sm text-[color:var(--public-text-muted)]">
                    <a href="{{ $retryAccessUrl }}" class="font-semibold text-[color:var(--public-link)] underline underline-offset-2 decoration-[color:var(--public-link)]/40 hover:text-[color:var(--public-link-hover)] hover:decoration-[color:var(--public-link-hover)]">
                        Use a different email or number
                    </a>
                </p>

                @if ($codeWasRequested)
                    <p class="mt-3 text-center text-sm text-[color:var(--public-text-muted)]">
                        Didn’t receive your code?
                        <a href="{{ $retryAccessUrl }}" class="font-semibold text-[color:var(--public-link)] underline underline-offset-2 decoration-[color:var(--public-link)]/40 hover:text-[color:var(--public-link-hover)] hover:decoration-[color:var(--public-link-hover)]">
                            Resend code
                        </a>
                    </p>
                @endif
            </section>
        </x-slot:rail>
    </x-customer.split-page>
</x-portal.app>

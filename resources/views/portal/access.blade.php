@php
    $shop = \App\Ark\Operations\Settings\ShopSettings::current();
    $shopName = $shop->displayName();
    $bookContinuation = (bool) ($bookContinuation ?? false);
    $shopTel = \App\Ark\Operations\PhoneNumber::telUri($shop->phone);
    $shopContactHref = $shopTel
        ?: (filled($shop->email) ? 'mailto:'.rawurlencode((string) $shop->email) : url('/contact'));
    $shopContactLabel = 'Contact our shop';
@endphp

<x-portal.app>
    <div data-ark-a11y-screen="portal-access">
    <x-customer.split-page variant="public">
        <x-slot:primary>
            <div class="public-hero">
                @if ($bookContinuation)
                    <p class="public-hero__eyebrow">{{ $shopName }}</p>
                    <h1 class="public-hero__title">Continue with your phone</h1>

                    <div class="public-hero__lede">
                        <p class="font-semibold text-[color:var(--public-text)]">
                            We’ll look up your vehicle next.
                        </p>
                        <p>
                            Enter the mobile number or email {{ $shopName }} has for you.
                            We’ll send a 6-digit code. No password needed.
                        </p>
                    </div>
                @else
                    <p class="public-hero__eyebrow">My Account</p>
                    <h1 class="public-hero__title">Sign in</h1>

                    <div class="public-hero__lede">
                        <p class="font-semibold text-[color:var(--public-text)]">
                            See your estimates, invoices, and service history.
                        </p>
                        <p>
                            Enter the email or mobile number {{ $shopName }} has for you.
                            We’ll send a 6-digit code by text or email. No password needed.
                        </p>
                    </div>
                @endif
            </div>
        </x-slot:primary>

        <x-slot:rail>
            @include('partials.customer.sign-in-form-fields', [
                'formHeading' => $bookContinuation ? 'Confirm it’s you' : 'Sign in',
                'formSubheading' => $bookContinuation
                    ? 'Mobile number or email on file with the shop.'
                    : 'Use the email or mobile number associated with your account.',
                'submitLabel' => 'Send Code',
                'shopContactHref' => $shopContactHref,
                'shopContactLabel' => $shopContactLabel,
            ])
        </x-slot:rail>
    </x-customer.split-page>
    </div>
</x-portal.app>

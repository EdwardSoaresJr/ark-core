@props([
    'eligibility' => null,
    'paymentNotice' => null,
])

@php
    $eligibility = is_array($eligibility) ? $eligibility : [];
    $noticeKind = is_array($paymentNotice) ? ($paymentNotice['kind'] ?? null) : null;
@endphp

@unless (in_array($noticeKind, ['complete', 'partial'], true))
    <div class="portal-estimate-status mt-4">
        <p class="portal-estimate-status__eyebrow">What happens next</p>
        <p class="portal-estimate-status__title">{{ $eligibility['headline'] ?? 'Thank you for approving your estimate.' }}</p>
        <p class="portal-estimate-status__body">{{ $eligibility['body'] ?? "We'll be in touch to coordinate your repairs." }}</p>
    </div>
@endunless

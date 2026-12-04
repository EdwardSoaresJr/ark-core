<?php

declare(strict_types=1);

namespace App\Ark\Website\Http;

use App\Ark\Operations\Leads\LeadContactNameParser;
use App\Ark\Operations\Leads\LeadContactPreference;
use App\Ark\Operations\Leads\LeadFormRenderStamp;
use App\Ark\Operations\Leads\LeadIngressContext;
use App\Ark\Operations\Leads\LeadIngressHygiene;
use App\Ark\Operations\Leads\LeadRecorder;
use App\Ark\Operations\Leads\LeadSource;
use App\Ark\Operations\PhoneNumber;
use App\Ark\Website\PublishedWebsite;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * Records general website inquiry posts (not Book APT).
 * Phone is optional when inquiry_kind=general; name + email + message are required.
 */
final class PublicWebsiteInquirySubmission
{
    public function __construct(
        private readonly LeadRecorder $leads,
        private readonly LeadIngressHygiene $hygiene,
    ) {}

    public function store(Request $request, PublishedWebsite $website): RedirectResponse
    {
        if (filled($request->input('company_website'))) {
            return redirect()->route('public.leads.thanks');
        }

        $this->normalizeAliases($request);

        $data = $request->validate([
            'inquiry_kind' => ['nullable', 'string', 'max:40'],
            'contact_name' => ['required', 'string', 'max:120'],
            'contact_email' => ['required', 'email', 'max:255'],
            'contact_phone' => ['nullable', 'string', 'max:32'],
            'subject' => ['nullable', 'string', 'max:120'],
            'concern' => ['required', 'string', 'max:2000'],
            'page' => ['nullable', 'string', 'max:40'],
            'first_name' => ['nullable', 'string', 'max:80'],
            'last_name' => ['nullable', 'string', 'max:80'],
        ]);

        $phoneRaw = trim((string) ($data['contact_phone'] ?? ''));
        $phone = $phoneRaw !== '' ? PhoneNumber::normalize($phoneRaw) : null;
        if ($phoneRaw !== '' && ($phone === null || strlen($phone) < 10)) {
            return back()->withErrors(['contact_phone' => 'Enter a 10-digit phone number or leave it blank.'])->withInput();
        }

        $render = LeadFormRenderStamp::read($request->input('form_rendered_at'));
        if ($render['status'] === LeadFormRenderStamp::Stale) {
            return back()
                ->withErrors(['concern' => 'This form sat too long. Send it again.'])
                ->withInput($request->except('form_rendered_at'));
        }

        $ingress = LeadIngressContext::fromRequest($request);
        $signals = $this->hygiene->signals($ingress);
        if (in_array('too_fast', $signals, true)) {
            return back()
                ->withErrors(['concern' => 'Wait a few seconds, then send it again.'])
                ->withInput();
        }

        $contactName = trim((string) $data['contact_name']);
        $firstName = trim((string) ($data['first_name'] ?? ''));
        $lastName = trim((string) ($data['last_name'] ?? ''));
        if ($contactName === '' && ($firstName !== '' || $lastName !== '')) {
            $contactName = LeadContactNameParser::contactNameFromParts($firstName, $lastName);
        }

        $subject = trim((string) ($data['subject'] ?? ''));
        $concern = trim((string) $data['concern']);
        if ($subject !== '') {
            $concern = $subject."\n\n".$concern;
        }

        $metadata = [
            'public_page' => $data['page'] ?? 'contact',
            'public_host' => $request->getHost(),
            'canonical_host' => $website->canonicalHost(),
            'inquiry_kind' => 'general',
        ];
        if ($subject !== '') {
            $metadata['subject'] = $subject;
        }
        if ($firstName !== '') {
            $metadata['first_name'] = $firstName;
        }
        if ($lastName !== '') {
            $metadata['last_name'] = $lastName;
        }

        $this->leads->recordWebsiteSubmission([
            'source' => LeadSource::Website,
            'concern' => $concern,
            'contact_phone' => $phone ?? '',
            'contact_name' => $contactName !== '' ? $contactName : null,
            'contact_email' => $data['contact_email'],
            'contact_preference' => $phone !== null
                ? LeadContactPreference::Text
                : LeadContactPreference::Email,
            'metadata' => $metadata,
        ], ingress: $ingress, forcedState: $this->hygiene->autoSpamState($signals), spamSignals: $signals);

        return redirect()->route('public.leads.thanks');
    }

    private function normalizeAliases(Request $request): void
    {
        $merge = [];

        if (! $request->filled('contact_phone') && $request->filled('phone')) {
            $merge['contact_phone'] = $request->input('phone');
        }

        if (! $request->filled('contact_email') && $request->filled('email')) {
            $merge['contact_email'] = $request->input('email');
        }

        if (! $request->filled('contact_name')) {
            $composed = LeadContactNameParser::contactNameFromParts(
                $request->input('first_name'),
                $request->input('last_name'),
            );
            if ($composed !== '') {
                $merge['contact_name'] = $composed;
            }
        }

        if (! $request->filled('concern') && $request->filled('message')) {
            $merge['concern'] = $request->input('message');
        }

        if ($merge !== []) {
            $request->merge($merge);
        }
    }
}

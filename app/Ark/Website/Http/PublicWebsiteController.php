<?php

namespace App\Ark\Website\Http;

use App\Ark\Operations\Customers\Customer;
use App\Ark\Operations\Customers\Recognition\CustomerRecognitionProjection;
use App\Ark\Operations\Leads\LeadContactNameParser;
use App\Ark\Operations\Leads\LeadContactPreference;
use App\Ark\Operations\Leads\LeadFormRenderStamp;
use App\Ark\Operations\Leads\LeadIngressContext;
use App\Ark\Operations\Leads\LeadIngressHygiene;
use App\Ark\Operations\Leads\LeadRecorder;
use App\Ark\Operations\Leads\LeadSource;
use App\Ark\Operations\Leads\Public\LeadEmailVerification;
use App\Ark\Operations\Leads\Public\LeadPhoneVerification;
use App\Ark\Operations\Leads\Public\PublicAppointmentRequest;
use App\Ark\Operations\Leads\Public\PublicBookWizardConcerns;
use App\Ark\Operations\PhoneNumber;
use App\Ark\Website\PublicLegacyRedirect;
use App\Ark\Website\PublicLlmsTxt;
use App\Ark\Website\PublicProblemGroups;
use App\Ark\Website\PublicProblemPresentation;
use App\Ark\Website\PublicProblemServiceLinks;
use App\Ark\Website\PublicServiceIndex;
use App\Ark\Website\PublicServicePages;
use App\Ark\Website\PublishedWebsite;
use App\Ark\Website\PublishedWebsiteResolver;
use App\Ark\Website\WebsiteHosts;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;

final class PublicWebsiteController
{
    public function __construct(
        private readonly PublishedWebsiteResolver $websites,
        private readonly LeadRecorder $leads,
        private readonly LeadIngressHygiene $hygiene,
    ) {}

    public function home(Request $request): View|Response|RedirectResponse
    {
        $website = $this->requireWebsite($request);
        if (! $website instanceof PublishedWebsite) {
            return $website;
        }

        $seo = $this->seo($website, 'home', $request);
        $seo['description'] = str_ireplace('Book an appointment', 'Request an appointment', $seo['description']);

        return view('website.home', [
            'website' => $website,
            'seo' => $seo,
        ]);
    }

    public function about(Request $request): View|Response|RedirectResponse
    {
        $website = $this->requireWebsite($request);
        if (! $website instanceof PublishedWebsite) {
            return $website;
        }

        $seo = $this->seo($website, 'about', $request);
        $seo['title'] = 'About '.$website->shopName();
        $seo['description'] = $website->ownerStory();

        return view('website.about', [
            'website' => $website,
            'seo' => $seo,
        ]);
    }

    public function services(Request $request): View|Response|RedirectResponse
    {
        $website = $this->requireWebsite($request);
        if (! $website instanceof PublishedWebsite) {
            return $website;
        }

        $seo = $this->seo($website, 'services', $request);
        $seo['title'] = 'Services';
        $seo['description'] = 'Diagnostics, brakes, maintenance, electrical, cooling, and the other work '.$website->shopName().' does.';

        return view('website.services', [
            'website' => $website,
            'services' => PublicServiceIndex::categories($website),
            'seo' => $seo,
        ]);
    }

    public function service(Request $request, string $service): View|Response|RedirectResponse
    {
        $website = $this->requireWebsite($request);
        if (! $website instanceof PublishedWebsite) {
            return $website;
        }

        $page = PublicServicePages::find($service);
        if ($page === null) {
            return $this->missing();
        }

        $page = PublicServicePages::present($website, $page);
        $seo = $this->seo($website, 'services', $request);
        $seo['title'] = $page['name'];
        $seo['description'] = $page['description'];

        return view('website.service', [
            'website' => $website,
            'page' => $page,
            'seo' => $seo,
        ]);
    }

    public function book(Request $request): View|Response|RedirectResponse
    {
        $website = $this->requireWebsite($request);
        if (! $website instanceof PublishedWebsite) {
            return $website;
        }

        $availability = PublicAppointmentRequest::availabilityProjection();
        $customer = Auth::guard('portal')->user();
        $recognition = $customer instanceof Customer
            ? app(CustomerRecognitionProjection::class)->forCustomer($customer)
            : null;
        $prefill = trim((string) $request->query('concern', ''));
        $selected = PublicBookWizardConcerns::matchCategory($prefill);
        $details = '';
        if ($selected === PublicBookWizardConcerns::SOMETHING_ELSE) {
            $details = $prefill;
        } elseif ($selected !== null && $prefill !== '' && strcasecmp($prefill, $selected) !== 0) {
            $details = $prefill;
        }

        $seo = $this->seo($website, 'book', $request);
        $seo['title'] = 'Request an appointment';

        return view('website.book', [
            'website' => $website,
            'seo' => $seo,
            'closed' => ! ($availability['accepting_requests'] ?? false),
            'dates' => $availability['dates'] ?? [],
            'periods' => $availability['periods'] ?? [],
            'concerns' => PublicBookWizardConcerns::options(),
            'selectedConcern' => $selected ?? PublicBookWizardConcerns::options()[0],
            'concernDetails' => $details,
            'vehicles' => $recognition['vehicles'] ?? [],
            'contactName' => trim((string) ($recognition['customer']['first_name'] ?? '').' '.($recognition['customer']['last_name'] ?? '')),
            'contactPhone' => (string) ($recognition['customer']['phone'] ?? ''),
            'contactEmail' => (string) ($recognition['customer']['email'] ?? ''),
            'contactPreferences' => LeadContactPreference::cases(),
            'phoneVerificationReady' => config('website.book_identity_verification', true) !== false && app(LeadPhoneVerification::class)->bookIdentityGateReady(),
            'emailVerificationReady' => config('website.book_identity_verification', true) !== false && app(LeadEmailVerification::class)->ready(),
        ]);
    }

    public function contact(Request $request): View|Response|RedirectResponse
    {
        return $this->formPage($request, 'contact', 'website.contact');
    }

    public function financing(Request $request): View|Response|RedirectResponse
    {
        $website = $this->requireWebsite($request);
        if (! $website instanceof PublishedWebsite) {
            return $website;
        }

        return view('website.financing', [
            'website' => $website,
            'seo' => $this->seo($website, 'financing', $request),
        ]);
    }

    public function page(Request $request, string $key): View|Response|RedirectResponse
    {
        $website = $this->requireWebsite($request);
        if (! $website instanceof PublishedWebsite) {
            return $website;
        }

        return view('website.page', [
            'website' => $website,
            'page' => $website->page($key),
            'seo' => $this->seo($website, $key, $request),
            'pageKey' => $key,
        ]);
    }

    public function problems(Request $request): View|Response|RedirectResponse
    {
        $website = $this->requireWebsite($request);
        if (! $website instanceof PublishedWebsite) {
            return $website;
        }

        $seo = $this->seo($website, 'common_problems', $request);
        $seo['title'] = 'Problems and codes';

        return view('website.problems-index', [
            'website' => $website,
            'groups' => PublicProblemGroups::split($website->problems()),
            'seo' => $seo,
        ]);
    }

    public function problem(Request $request, string $slug): View|Response|RedirectResponse
    {
        $website = $this->requireWebsite($request);
        if (! $website instanceof PublishedWebsite) {
            return $website;
        }

        $problem = $website->problem($slug);
        if ($problem === null) {
            $target = PublicLegacyRedirect::resolve('/common-problems/'.$slug, $website);
            if ($target !== null) {
                return $this->legacyRedirect($request, $target);
            }

            return $this->missing();
        }

        $title = trim((string) ($problem['seo_title'] ?? $problem['page_title'] ?? $problem['title'] ?? 'Common problem'));
        $description = trim((string) ($problem['meta_description'] ?? ''));

        $presentation = PublicProblemPresentation::type($slug);

        return view('website.problem', [
            'website' => $website,
            'problem' => $problem,
            'presentation' => $presentation,
            'serviceLinks' => $presentation === null ? [] : PublicProblemServiceLinks::forSlug($slug),
            'seo' => [
                'title' => $title,
                'description' => $description,
                'canonical' => $website->canonicalUrl('/common-problems/'.$slug),
                'shop_name' => $website->shopName(),
            ],
        ]);
    }

    public function thanks(Request $request): View|Response|RedirectResponse
    {
        $website = $this->requireWebsite($request);
        if (! $website instanceof PublishedWebsite) {
            return $website;
        }

        return view('website.thanks', [
            'website' => $website,
            'seo' => [
                'title' => 'Message received',
                'description' => 'Your message reached the shop.',
                'canonical' => $website->canonicalUrl('/leads/thanks'),
                'shop_name' => $website->shopName(),
            ],
            'indexable' => false,
        ]);
    }

    public function storeLead(Request $request): RedirectResponse|Response
    {
        $website = $this->requireWebsite($request);
        if (! $website instanceof PublishedWebsite) {
            return $website;
        }

        if (filled($request->input('company_website'))) {
            return redirect()->route('public.leads.thanks');
        }

        if ($request->filled('concern_category') || $request->filled('preferred_date') || $request->filled('book_intent')) {
            return app(PublicBookSubmission::class)->store($request, $website);
        }

        if ((string) $request->input('inquiry_kind') === 'general') {
            return app(PublicWebsiteInquirySubmission::class)->store($request, $website);
        }

        $this->normalizePublicLeadAliases($request);

        $data = $request->validate([
            'contact_name' => ['nullable', 'string', 'max:120'],
            'contact_phone' => ['required', 'string', 'max:32'],
            'contact_email' => ['nullable', 'email', 'max:255'],
            'concern' => ['required', 'string', 'max:2000'],
            'vehicle_year' => ['nullable', 'integer', 'min:1950', 'max:2100'],
            'vehicle_make' => ['nullable', 'string', 'max:80'],
            'vehicle_model' => ['nullable', 'string', 'max:80'],
            'page' => ['nullable', 'string', 'max:40'],
            'first_name' => ['nullable', 'string', 'max:80'],
            'last_name' => ['nullable', 'string', 'max:80'],
        ]);

        $phone = PhoneNumber::normalize($data['contact_phone']);
        if ($phone === null || strlen($phone) < 10) {
            return back()->withErrors(['contact_phone' => 'Enter a 10-digit phone number.'])->withInput();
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

        $contactName = trim((string) ($data['contact_name'] ?? ''));
        $firstName = trim((string) ($data['first_name'] ?? ''));
        $lastName = trim((string) ($data['last_name'] ?? ''));
        if ($contactName === '' && ($firstName !== '' || $lastName !== '')) {
            $contactName = LeadContactNameParser::contactNameFromParts($firstName, $lastName);
        }

        $metadata = [
            'public_page' => $data['page'] ?? 'contact',
            'public_host' => $request->getHost(),
            'canonical_host' => $website->canonicalHost(),
        ];
        if ($firstName !== '') {
            $metadata['first_name'] = $firstName;
        }
        if ($lastName !== '') {
            $metadata['last_name'] = $lastName;
        }

        $this->leads->recordWebsiteSubmission([
            'source' => LeadSource::Website,
            'concern' => $data['concern'],
            'contact_phone' => $phone,
            'contact_name' => $contactName !== '' ? $contactName : null,
            'contact_email' => $data['contact_email'] ?? null,
            'vehicle_year' => $data['vehicle_year'] ?? null,
            'vehicle_make' => $data['vehicle_make'] ?? null,
            'vehicle_model' => $data['vehicle_model'] ?? null,
            'metadata' => $metadata,
        ], ingress: $ingress, forcedState: $this->hygiene->autoSpamState($signals), spamSignals: $signals);

        return redirect()->route('public.leads.thanks');
    }

    /**
     * Accept first_name/last_name/phone/email aliases used by hosted and legacy lead posts.
     */
    private function normalizePublicLeadAliases(Request $request): void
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

        if ($merge !== []) {
            $request->merge($merge);
        }
    }

    public function llms(Request $request): Response|RedirectResponse
    {
        $website = $this->requireWebsite($request);
        if (! $website instanceof PublishedWebsite) {
            return $website;
        }

        return response(PublicLlmsTxt::body($website), 200, [
            'Content-Type' => 'text/plain; charset=UTF-8',
        ]);
    }

    /**
     * Any other path on a shop host. A missing page says so: whether this shop's website is published
     * here or by another product, an unknown address says nothing about it.
     */
    public function legacy(Request $request, string $legacyPath): RedirectResponse|Response
    {
        $website = $this->requireWebsite($request);
        if ($website instanceof RedirectResponse) {
            return $website;
        }
        if (! $website instanceof PublishedWebsite) {
            return $this->pageNotFound();
        }

        $target = PublicLegacyRedirect::resolve($legacyPath, $website);
        if ($target === null) {
            return $this->pageNotFound();
        }

        return $this->legacyRedirect($request, $target);
    }

    public function robots(Request $request): Response|RedirectResponse
    {
        if ($redirect = $this->wwwRedirect($request)) {
            return $redirect;
        }

        $website = $this->websites->forRequest($request);
        $lines = [
            'User-agent: *',
            'Allow: /',
            'Disallow: /app/',
            'Disallow: /portal/',
            'Disallow: /leads/thanks',
            '',
        ];

        if ($website instanceof PublishedWebsite) {
            $lines[] = 'Sitemap: '.$website->canonicalUrl('/sitemap.xml');
            $lines[] = '';
        }

        return response(implode("\n", $lines), 200, [
            'Content-Type' => 'text/plain; charset=UTF-8',
        ]);
    }

    public function sitemap(Request $request): Response|RedirectResponse
    {
        if ($redirect = $this->wwwRedirect($request)) {
            return $redirect;
        }

        $paths = [
            '/',
            '/about',
            '/services',
            '/services/diagnostics',
            '/services/brakes',
            '/services/maintenance',
            '/book',
            '/contact',
            '/common-problems',
            '/financing',
            '/warranty',
            '/privacy',
            '/terms',
            '/llms.txt',
        ];

        $website = $this->websites->forRequest($request);
        if (! $website instanceof PublishedWebsite) {
            $paths = [];
        } else {
            foreach ([
                'repairpal' => '/repairpal',
                'repairpal-certified' => '/repairpal-certified',
                'repairpal-reviews' => '/repairpal-reviews',
                'repairpal-warranty' => '/repairpal-warranty',
            ] as $key => $path) {
                if ($website->page($key)['title'] !== '') {
                    $paths[] = $path;
                }
            }

            foreach ($website->problems() as $problem) {
                $slug = trim((string) ($problem['slug'] ?? ''));
                if ($slug !== '') {
                    $paths[] = '/common-problems/'.$slug;
                }
            }
        }

        $urls = '';
        foreach ($paths as $path) {
            $loc = htmlspecialchars($website->canonicalUrl($path), ENT_XML1);
            $urls .= "  <url><loc>{$loc}</loc></url>\n";
        }

        $xml = <<<XML
<?xml version="1.0" encoding="UTF-8"?>
<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">
{$urls}</urlset>
XML;

        return response($xml, 200, [
            'Content-Type' => 'application/xml; charset=UTF-8',
        ]);
    }

    private function formPage(Request $request, string $seoKey, string $view): View|Response|RedirectResponse
    {
        $website = $this->requireWebsite($request);
        if (! $website instanceof PublishedWebsite) {
            return $website;
        }

        return view($view, [
            'website' => $website,
            'seo' => $this->seo($website, $seoKey, $request),
        ]);
    }

    private function requireWebsite(Request $request): PublishedWebsite|Response|RedirectResponse
    {
        if ($redirect = $this->wwwRedirect($request)) {
            return $redirect;
        }

        return $this->websites->forRequest($request) ?? $this->missing();
    }

    private function wwwRedirect(Request $request): ?RedirectResponse
    {
        $apex = WebsiteHosts::wwwApex($request->getHost());
        if ($apex === null) {
            return null;
        }

        return redirect()->away('https://'.$apex.$request->getRequestUri(), 301);
    }

    private function legacyRedirect(Request $request, string $target): RedirectResponse
    {
        $query = $request->getQueryString();
        if (is_string($query) && $query !== '' && ! str_contains($target, '?')) {
            $target .= '?'.$query;
        }

        return redirect()->to($target, 301);
    }

    private function missing(): Response
    {
        return response()->view('website.unpublished', [], 404);
    }

    private function pageNotFound(): Response
    {
        return response()->view('website.not-found', [], 404);
    }

    /**
     * @return array{title: string, description: string, canonical: string, shop_name: string}
     */
    private function seo(PublishedWebsite $website, string $key, Request $request): array
    {
        $seo = $website->seo($key);
        $path = '/'.ltrim($request->path(), '/');
        if ($path === '//') {
            $path = '/';
        }

        return [
            'title' => $seo['title'],
            'description' => $seo['description'],
            'canonical' => $website->canonicalUrl($path),
            'shop_name' => $website->shopName(),
        ];
    }
}

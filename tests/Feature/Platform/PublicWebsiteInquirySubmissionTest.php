<?php

use App\Ark\Operations\Leads\Lead;
use App\Ark\Operations\Leads\LeadContactPreference;
use App\Ark\Operations\Leads\LeadFormRenderStamp;
use App\Ark\Operations\Leads\LeadSource;
use App\Ark\Operations\Settings\ShopSettings;
use App\Ark\Website\Catalog\PublicWebsiteCatalog;
use App\Ark\Website\Http\PublicWebsiteInquirySubmission;
use App\Ark\Website\PublishWebsiteCatalog;
use App\Ark\Website\PublishedWebsiteResolver;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\URL;

test('general website inquiries persist without requiring a phone number', function (): void {
    ShopSettings::current()->update([
        'shop_name' => 'Inquiry Auto',
        'phone' => '7195550199',
        'email' => 'hello@inquiry.test',
        'address_line_1' => '100 Example Way',
        'city' => 'Denver',
        'state' => 'CO',
        'postal_code' => '80202',
    ]);
    ShopSettings::forgetCurrent();

    app(PublishWebsiteCatalog::class)->publish('inquiry.arksms.com', PublicWebsiteCatalog::document(), true);
    URL::forceScheme('https');

    $website = app(PublishedWebsiteResolver::class)->forHost('inquiry.arksms.com');
    expect($website)->not->toBeNull();

    $request = Request::create('https://inquiry.arksms.com/leads', 'POST', [
        'inquiry_kind' => 'general',
        'contact_name' => 'Ada Owner',
        'contact_email' => 'ada@example.com',
        'subject' => 'Warranty assistance',
        'concern' => 'A recent repair needs a second look.',
        'form_rendered_at' => LeadFormRenderStamp::issue(now()->subSeconds(5)),
        'page' => 'contact',
    ]);
    $request->headers->set('HOST', 'inquiry.arksms.com');
    $request->setLaravelSession(app('session.store'));

    $response = app(PublicWebsiteInquirySubmission::class)->store($request, $website);

    expect($response->isRedirect())->toBeTrue()
        ->and($response->headers->get('Location'))->toContain('/leads/thanks');

    $lead = Lead::query()->latest('id')->first();
    expect($lead)->not->toBeNull()
        ->and($lead->source)->toBe(LeadSource::Website)
        ->and($lead->contact_name)->toBe('Ada Owner')
        ->and($lead->contact_email)->toBe('ada@example.com')
        ->and($lead->contact_phone)->toBeNull()
        ->and($lead->contact_preference)->toBe(LeadContactPreference::Email)
        ->and($lead->concern)->toContain('Warranty assistance')
        ->and($lead->concern)->toContain('A recent repair needs a second look.')
        ->and($lead->metadata['inquiry_kind'] ?? null)->toBe('general');
});

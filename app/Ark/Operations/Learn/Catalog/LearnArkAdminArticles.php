<?php

namespace App\Ark\Operations\Learn\Catalog;

use App\Ark\Runtime\Authorization\ArkRole;
use App\Support\Branding\Branding;

final class LearnArkAdminArticles
{
    /**
     * @return list<array{slug: string, title: string, summary: string, view: string}>
     */
    public static function all(): array
    {
        return [
            [
                'slug' => 'getting-started',
                'title' => 'Admin Overview',
                'summary' => 'Shop settings, staff roles, and operational authority.',
                'view' => 'operations.learn.admin.getting-started',
            ],
            [
                'slug' => 'roles-and-access',
                'title' => 'Roles and Access',
                'summary' => 'What advisors, technicians, and admins can do in ARK.',
                'view' => 'operations.learn.admin.roles-and-access',
            ],
            [
                'slug' => 'staff-onboarding',
                'title' => 'Onboarding New Staff',
                'summary' => 'Create accounts, assign roles, required '.Branding::learnName().', team progress.',
                'view' => 'operations.learn.admin.staff-onboarding',
            ],
            [
                'slug' => 'financial-rules',
                'title' => 'Financial Rules',
                'summary' => 'Labor categories, tax, fees, matrices, billing classes.',
                'view' => 'operations.learn.admin.financial-rules',
            ],
            [
                'slug' => 'parts-pricing',
                'title' => 'Parts Pricing',
                'summary' => 'Pricing groups, category rules, comparison, and activation.',
                'view' => 'operations.learn.admin.parts-pricing',
            ],
            [
                'slug' => 'workflow-defaults',
                'title' => 'Workflow Defaults',
                'summary' => 'Recommendation intent, note privacy, visit mode labels.',
                'view' => 'operations.learn.admin.workflow-defaults',
            ],
            [
                'slug' => 'telephony-sip-setup',
                'title' => 'Telephony and SIP Desk Phones',
                'summary' => 'Twilio webhooks, SIP domains, ring groups, and Poly desk phone registration.',
                'view' => 'operations.learn.admin.telephony-sip-setup',
            ],
            [
                'slug' => 'comms-health-check',
                'title' => 'Communications Health Check',
                'summary' => 'Webhooks, ring group, SMS interrupt, Reverb, gate, and escalation.',
                'view' => 'operations.learn.admin.comms-health-check',
            ],
            [
                'slug' => 'ark-mobile-push-setup',
                'title' => 'ARK Mobile Push Setup',
                'summary' => 'Firebase FCM env, service account paths, and shop dispatch.',
                'view' => 'operations.learn.admin.ark-mobile-push-setup',
            ],
            [
                'slug' => 'ark-mobile-android-deploy',
                'title' => 'ARK Mobile Android Deploy',
                'summary' => 'Release APK sideload, USB floor test, Play Store signing, OBD requirements.',
                'view' => 'operations.learn.admin.ark-mobile-android-deploy',
            ],
            [
                'slug' => 'messenger-setup',
                'title' => 'Facebook Messenger Setup',
                'summary' => 'Meta app, Page webhook, tokens, 24-hour window, and verification.',
                'view' => 'operations.learn.admin.messenger-setup',
            ],
            [
                'slug' => 'shop-overhead-setup',
                'title' => 'Shop Overhead and Loaded Labor Cost',
                'summary' => 'Overhead worksheet and technician loaded cost.',
                'view' => 'operations.learn.admin.shop-overhead-setup',
            ],
            [
                'slug' => 'printing-qz',
                'title' => 'Label Printing with QZ Tray',
                'summary' => 'Printer routing, key tags, oil stickers, sign health.',
                'view' => 'operations.learn.admin.printing-qz',
            ],
            [
                'slug' => 'email-delivery',
                'title' => 'Shop Email Delivery',
                'summary' => 'ARK Email settings; estimate email with PDF and portal link.',
                'view' => 'operations.learn.admin.email-delivery',
            ],
            [
                'slug' => 'owner-targets',
                'title' => 'Owner Excellence Targets',
                'summary' => 'Margin health bands and quarterly review flag.',
                'view' => 'operations.learn.admin.owner-targets',
            ],
        ];
    }

    public static function roleKey(): string
    {
        return ArkRole::Admin->value;
    }
}

<?php

declare(strict_types=1);

/**
 * Fails when public Core contains SMS/voice/proprietary-provider communications code.
 * Installation SMTP/sendmail for standalone customer email is permitted (docs/PRODUCT_BOUNDARY.md).
 *
 *   php scripts/assert-no-communications.php --routes routes.json [--tables tables.json] [--previous-baseline base.json]
 *   php scripts/assert-no-communications.php --routes routes.json --write-baseline   (only to shrink the baseline)
 *
 * routes.json is `php artisan route:list --json`. tables.json, when given, is the JSON list of tables a fresh
 * migration created. base.json is the baseline on the branch being merged into; an entry it does not have fails,
 * so the baseline can only shrink. Every violation not in the baseline fails, every baseline entry that no longer
 * occurs fails, and a missing baseline or route list fails. The baseline reaches zero when the extraction is done.
 */
$options = getopt('', ['root:', 'baseline:', 'routes:', 'tables:', 'previous-baseline:', 'write-baseline']);
$root = rtrim((string) ($options['root'] ?? dirname(__DIR__)), '/');
$baselinePath = (string) ($options['baseline'] ?? $root.'/scripts/communications-baseline.json');
$routesPath = (string) ($options['routes'] ?? '');

if (! is_dir($root.'/app')) {
    fwrite(STDERR, "No Core tree at {$root}.\n");
    exit(2);
}
if ($routesPath === '' || ! is_file($routesPath)) {
    fwrite(STDERR, "A route list is required: --routes <php artisan route:list --json output>.\n");
    exit(2);
}
$routes = json_decode((string) file_get_contents($routesPath), true);
if (! is_array($routes) || $routes === []) {
    fwrite(STDERR, "The route list is empty or not JSON.\n");
    exit(2);
}

const CODE_DIRS = [
    'app/Ark/Operations/Communications',
    'app/Ark/Operations/Conversations',
    'app/Ark/Operations/Messaging',
    'app/Ark/Operations/Telephony',
    'app/Ark/Operations/EmailVerification',
    'app/Ark/Operations/PhoneVerification',
    'app/Ark/Communications',
    'app/Ark/Voice',
    'app/Ark/Mail',
    'app/Ark/Platform/Communications',
    'app/Ark/Platform/Voice',
    'app/Ark/Platform/Mail',
];
const TABLES = '/^(conversations|conversation_[a-z_]+|call_sessions|session_events|telephony_[a-z_]+|communication_[a-z_]+|operational_communications|scheduled_outbound_messages|internal_messages|phone_sms_capabilities|staff_coaching_logs|email_verifications|phone_verifications)$/';
const ROUTE_URI = '#(^|/)(webhooks/communications|[^/]*twilio[^/]*|conversations?|communications|comms|inbox|calls?|telephony|voice|voicemail|sms|mms|recordings?|incoming-calls?|incoming-call|caller-lookup|softphone|sip[^/]*|provision|outbound-mms|webhooks/cloud/fabric)(/|$)#i';
const ROUTE_NAME = '/(^|\.)(webhooks\.communications|twilio|conversations?|communications|comms|inbox|calls?|telephony|voice|voicemail|sms|incoming-calls?|incoming-call|caller-lookup|softphone)(\.|$|-)/i';
const CHANNEL = '/(incoming-calls?|conversations?|comms|communications|calls?|voice|telephony)/i';
const PERMISSION = "/'((?:comms|communications|telephony|voice|messaging|conversations|calls)\\.[a-z0-9_.-]+)'/";
const TEXT = ['api.twilio.com', 'sip.twilio.com', 'X-Twilio-Signature', '<Dial', '<Say', '<Record', '<Sip', '<Conference', 'api.postmarkapp.com', 'api.sendgrid.com', 'api.mailgun.net', 'twilioConfigured(', "env('TWILIO_", "env('VOICE_SIP_", "env('PJSIP_", '.auth.password', 'twilio-webhooks.php'];
// Artisan commands that send, receive, or route communications on the shop schedule.
const SCHEDULED = '/^(comms|communications|telephony|voice|sms|messaging|conversations|calls?)[:.-]|^appointments:send-reminders$|^ark:platform-heartbeat$/';
const PACKAGES = '#^(twilio/|@twilio/|vonage/|@vonage/|plivo/|telnyx/|sendgrid/|@sendgrid/|mailgun/|wildbit/|postmark|symfony/[a-z-]+-mailer$|aws/aws-sdk-php$)#';
const CONFIGS = ['communications.php', 'telephony.php', 'voice.php', 'voice-transport.php', 'legacy-arksms-import.php', 'phone_verification.php', 'email_verification.php'];
const VIEW_PATH = '#(^|[/_.-])(communications?|comms|conversations?|messaging|messenger|telephony|voice|voicemail|sms|mms|softphone|inbox|caller-lookup|calls?|incoming-calls?|customer-email)([/_.-]|$)#i';
const TERMS = '/(?<![a-z])(twilio|twiml|postmark|sendgrid|mailgun|vonage|plivo|telnyx|voicemail)|(?<![a-z])sip:[a-z0-9+]/i';
const COLUMNS = "/'(telephony_[a-z_]+|voicemail_[a-z_]+|recording_disclaimer|communications_[a-z_]+|sms_[a-z_]+|twilio_[a-z_]+|postmark_[a-z_]+|call_session_[a-z_]+)'/";
const CLASS_NAME = '/(Comms|Communications?|Conversations?|Telephony|Voice|Sms|Mms|Voicemail|Inbox|Softphone|IncomingCall|CallSession|Call(s|Queue|Recording|Handle|Show|Context|Library|Log|Row|Flow))[A-Za-z]*\.php$/';
const IDENTIFIERS = '/\\b(\\w*Telephony[A-Z]\\w*|telephony_[a-z_]+|\\w*IncomingCall\\w*|incoming[-_]calls?|incomingCall\\w*|\\w*ConversationMessage\\w*|conversation_message\\w*|\\w*Voicemail\\w*|ring_group\\w*|arkTelephonyCallback|initiateTelephonyCallback|arkInitiateTelephonyCallback|ark-telephony[\\w-]*|comms-interrupts|AppointmentSms\\w*|unassigned_conversation\\w*|call_sessions|Conversation[A-Z]\\w*|conversation-[a-z][a-z-]*|conversation\\.[a-z_]+|appointment-sms)\\b|operations\\.(conversations|incoming-calls)\\b|app\\/communications|reminder SMS|(?:delivery|channel)[^\\n]{0,14}\\x27sms\\x27|@case\\(\\x27sms\\x27\\)|in:sms|\\x27(inbox|comms|Telephony)\\x27/';
const LINK = '/\b(conversation_id|call_session_id|conversationId|callSessionId|conversation_message_id)\b|\'conversation\'\s*=>/';
const TRAINING = '/\b(sms|mms|texting|inbox|voicemail|incoming calls?|telephony|ring group|conversations?)\b/i';
// Framework files that may mention a provider without being a communications product. Each needs a reason.
const ALLOWED = [
    'config/mail.php' => 'Laravel mailer configuration for staff auth and optional installation customer SMTP',
    // Standalone installation customer email (owner-approved PRODUCT_BOUNDARY amendment, 2026-11-27).
    'app/Ark/Installation/Mail/InstallationMailConfiguration.php' => 'Resolves installation SMTP/sendmail for standalone customer email',
    'app/Ark/Installation/Mail/InstallationMailHostGuard.php' => 'SSRF guard for installation SMTP hosts',
    'app/Ark/Installation/Mail/InstallationMailSender.php' => 'Sends customer mail through installation SMTP/sendmail',
    'app/Ark/Installation/Mail/InstallationMailTransportFactory.php' => 'Builds SMTP transports with required STARTTLS and peer verify',
    'app/Ark/Installation/Mail/CustomerOutboundMail.php' => 'Routes customer mail to Platform or installation SMTP',
    'app/Ark/Installation/Mail/InstallationMailAudit.php' => 'Audit history for installation mail configuration changes',
    'app/Ark/Installation/Mail/InstallationMailAuditEvent.php' => 'Eloquent model for installation mail audit events',
    'app/Ark/Installation/Mail/InstallationMailMessageRenderer.php' => 'Renders HTML bodies for installation transactional mail',
    'app/Ark/Operations/Settings/InstallationMailSettingsController.php' => 'Tabler admin for standalone SMTP configuration and test send',
    'resources/views/operations/settings/partials/installation-email-settings.blade.php' => 'Tabler UI for standalone email settings',
    'database/migrations/2026_11_27_120000_add_installation_mail_to_shop_settings.php' => 'Shop settings columns for installation SMTP',
    'database/migrations/2026_11_27_120100_create_installation_mail_audit_events_table.php' => 'Audit table for installation mail configuration',
    'database/migrations/2026_11_27_130000_add_installation_mail_mode_to_shop_settings.php' => 'Explicit disabled/shop/environment mail modes',
    'tests/Feature/Installation/InstallationMailConfigurationTest.php' => 'Tests installation mail config modes and hosted isolation',
    'tests/Feature/Installation/InstallationMailSenderTest.php' => 'Tests installation SMTP send statuses and transport rejection',
    'tests/Feature/Installation/InstallationMailSettingsTest.php' => 'Tests Tabler SMTP admin save, mask, and test-send',
    'tests/Feature/Installation/InstallationMailTransportFactoryTest.php' => 'Tests STARTTLS require and certificate verify defaults',
    'tests/Feature/Installation/InstallationMailSmtpAcceptanceTest.php' => 'Controlled SMTP acceptance and content/attachment proof',
    'tests/Feature/Installation/InstallationMailMailpitAcceptanceTest.php' => 'Real Mailpit SMTP receipt for customer email workflows',
    'tests/Feature/Installation/InstallationMailHostedIsolationTest.php' => 'Hosted SaaS cannot use installation SMTP routes or fallback',
    'tests/Feature/Installation/CustomerOutboundMailTest.php' => 'Tests Platform vs installation routing and honesty',
    'tests/Feature/Installation/InstallationMailUpgradeAndFreshInstallTest.php' => 'Fresh install and upgrade migration / env-managed mail modes',
    'app/Ark/Operations/Appointments/AppointmentEmailDelivery.php' => 'Customer appointment email via CustomerOutboundMail / installation SMTP (not SMS)',
    'app/Ark/Operations/Appointments/AppointmentEmailCopy.php' => 'Copy for standalone appointment confirmation, reminder, cancel, reschedule email',
    'docs/releases/native-email-remaining-workflows.md' => 'Release notes for remaining native standalone email workflows',
    'tests/Feature/Installation/NativeEmailAuthAcceptanceTest.php' => 'Booking identity and staff verification acceptance for native email',
    'app/Ark/Installation/Mail/InboundConversationEmail.php' => 'Normalized inbound email payload for standalone mailbox receive',
    'app/Ark/Installation/Mail/InboundMailboxReader.php' => 'Standalone mailbox reader contract; hosted SaaS never binds an installation mailbox',
    'app/Ark/Installation/Mail/InstallationImapHostGuard.php' => 'SSRF guard for installation IMAP hosts',
    'app/Ark/Installation/Mail/InstallationImapConfiguration.php' => 'Resolves standalone IMAP receive settings; hosted products stay isolated',
    'app/Ark/Installation/Mail/ImapInboundMailboxReader.php' => 'Reads unseen installation IMAP messages without logging credentials',
    'app/Console/Commands/FetchInstallationInboxCommand.php' => 'Records unseen installation mailbox messages onto canonical conversations',
    'database/migrations/2026_12_19_200000_add_installation_imap_to_shop_settings.php' => 'Shop settings columns for standalone IMAP receive',
    'tests/Feature/Communications/NativeInboxEmailReceiveTest.php' => 'Standalone inbound email recording, threading, duplicates, unknown senders, and hosted isolation',
    'tests/Feature/Installation/InstallationImapSettingsTest.php' => 'Standalone IMAP settings save, password masking, and hosted isolation',
    // Portable Shop Archive v1 (2026-12-01): export/import catalog names provider credential column patterns for scrubbing only — no SDKs or transports.
    'config/shop-archive.php' => 'Portable archive coverage and restricted-category catalog; excludes hosted communications provider secrets from payloads',
    'config/shop-archive-fields.php' => 'Portable archive per-table field allowlist; column names may match comms settings excluded at import',
    'app/Ark/ShopArchive/ShopArchiveFieldCatalog.php' => 'Portable archive FK allowlist including historical conversation transcript parent tables',
    'tests/Feature/ShopArchive/ShopArchiveConversationAttachmentPortableTest.php' => 'Portable archive historical conversation attachment import and authorized ops retrieval only',
];
// The shared Communications workspace (docs/PRODUCT_BOUNDARY.md, owner-approved exception 2026-11-03): files added for
// it, each with its reason. Adding a file here needs the project owner's approval.
const WORKSPACE_EXCEPTION = [
    'app/Ark/Operations/Communications/CommunicationsWorkspaceSignals.php' => 'Extension point: delivery, texting permission, and refresh signals a host application supplies to the shared workspace',
    'app/Ark/Operations/Communications/CoreCommunicationsWorkspaceSignals.php' => 'Core implementation of the workspace signals, from Core\'s own message and consent records, including messagingReady() presentation from the selected delivery provider — not a sender, consent, or credential store',
    'app/Ark/Operations/Communications/CommunicationsWorkspaceSignalPresenter.php' => 'Words and badge tones for the workspace signals',
    'resources/views/operations/communications/workspace/partials/work-actions.blade.php' => 'The workspace header\'s one set of assign, follow-up, waiting, and resolve controls',
    'tests/Feature/Communications/CommunicationsWorkspaceThreadPagingTest.php' => 'Tests of thread paging, message details and the composer and context lanes',
    'tests/Feature/Communications/CommunicationsWorkspaceSignalsTest.php' => 'Tests of the workspace signals extension point and its Core implementation',
    'resources/views/operations/communications/workspace/partials/thread-events.blade.php' => 'The thread\'s timeline entries, split from the thread panel so earlier pages render the same way',
    'database/migrations/2026_11_04_120000_index_conversation_messages_by_direction_channel_time.php' => 'Index for the workspace\'s unread-message badge query on every staff page (owner-approved, 2026-11-04)',
    'app/Console/Commands/RepairDocumentEmailRecipientsCommand.php' => 'Reports and repairs email threads a document send attached to a customer who was not its recipient, with a backup and rollback (owner-approved, 2026-11-04)',
    'tests/Feature/Operations/DocumentEmailRecipientTest.php' => 'Tests that an emailed document stays its recipient\'s thread, on the repair order and in the customer\'s history (owner-approved, 2026-11-04)',
    // Core #119 / SaaS #159: compose by phone or email without creating a customer (owner-approved, 2026-11-15).
    'resources/views/operations/communications/compose.blade.php' => 'Compose form for opening a workspace thread from a phone or email without a customer record',
    'tests/Feature/Communications/ComposeWithoutCustomerTest.php' => 'Tests compose-by-phone/email, search entry points, call-to-text deep links, and later linking without creating customers',
    'GET app/communications/compose' => 'Shows the compose form (GET prefills only; opening a thread is POST-only)',
    // Core #298: conversation-first All Inbox destination helper (owner-approved Unified Inbox, 2026-11-28).
    'app/Ark/Operations/Communications/CommunicationsInbox.php' => 'Authoritative All Inbox URL helper: primary Communications navigation opens every discoverable conversation',
    // Core #298: live list sync without New activity · Show; communication-activity ordering (owner-approved Unified Inbox, 2026-11-28).
    'resources/js/ark-comms-list-sync.js' => 'Inbox list live-update policy: auto-apply near top, preserve scroll, restrained reconnect status',
    'resources/js/ark-comms-list-sync.test.js' => 'Unit coverage for Inbox list live-update policy and removal of the manual New activity control',
    'tests/Feature/Communications/CommunicationsInboxLiveActivityTest.php' => 'Regression coverage for live fragment updates, communication-activity sort, and SMS composer restrictions',
    'tests/Feature/Communications/CommunicationsInboxSelectionUrlTest.php' => 'Regression coverage that conversation select_url preserves All Inbox and never invents filter=needs',
    'tests/Feature/Communications/CommunicationsInboxCallDiscoverabilityTest.php' => 'Regression coverage that call and voicemail sessions remain discoverable in All Inbox and Calls & VM without requiring an SMS row',
    'tests/Feature/Communications/CommunicationsCollaborationSliceATest.php' => 'Regression coverage for collaboration Slice A: channel filter match counts, staff reply/note attribution, and follow-up ownership presentation',
    'tests/Feature/Communications/CommunicationsCollaborationSliceB1Test.php' => 'Regression coverage for collaboration Slice B1: collaborate capability, resolve keeping follow-up due, follow-up status transitions, and append-only collaboration audit',
    'tests/Feature/Communications/CommunicationsCollaborationSliceB2Test.php' => 'Regression coverage for collaboration Slice B2: Involved Inbox scoping, internal-note mentions, in-app staff notifications, and customer-facing exclusion of internal notes',
    'resources/js/ark-comms-interrupt-draft-safety.test.js' => 'Unit coverage that live-call interrupts preserve composer drafts without suppressing call dialogs',
    // Owner-approved Slice B shop collaboration (2026-11-28): Involved Inbox, mentions, in-app notifications, audit, follow-up extend.
    // Staff-only coordination on existing conversations — not SMS/MMS/voice providers or ARK Shop messaging.
    'app/Ark/Operations/Conversations/ConversationCollaborationAccess.php' => 'Server-side involvement gate for technician/advisor collaboration without OperationsAccess',
    'app/Ark/Operations/Conversations/ConversationCollaborationAudit.php' => 'Append-only collaboration audit writer (assign, mention, follow-up, resolve)',
    'app/Ark/Operations/Conversations/ConversationCollaborationEvent.php' => 'Eloquent model for conversation_collaboration_events',
    'app/Ark/Operations/Conversations/ConversationCollaborator.php' => 'Explicit staff inclusion on a conversation for Involved Inbox',
    'app/Ark/Operations/Conversations/ConversationMentionService.php' => 'Resolves staff mentions on internal notes and fans in-app notifications only',
    'app/Ark/Operations/Conversations/ConversationNoteMention.php' => 'Eloquent model for conversation_note_mentions',
    'app/Ark/Operations/Conversations/StaffNotification.php' => 'Eloquent model for in-app staff_notifications (no external push/SMS/email)',
    'app/Ark/Operations/Conversations/StaffNotifier.php' => 'Idempotent in-app staff notification delivery',
    'app/Ark/Operations/Communications/ConversationMentionableStaffController.php' => 'JSON picker of mentionable shop staff for internal notes',
    'app/Ark/Operations/Communications/StaffNotificationsController.php' => 'In-app staff notification list and acknowledgement',
    'app/Ark/Operations/Work/AdvisorFollowUp.php' => 'Extended follow-up model linked to conversations for collaboration tasks',
    'app/Ark/Operations/Work/AdvisorFollowUpStoreController.php' => 'Creates conversation-linked follow-ups with assignee notifications',
    'app/Ark/Operations/Work/AdvisorFollowUpCompleteController.php' => 'Completes follow-ups and records collaboration audit',
    'database/migrations/2026_11_29_100000_extend_advisor_follow_ups_for_conversation_collaboration.php' => 'Adds assignee/status/conversation columns to advisor_follow_ups',
    'database/migrations/2026_11_29_100100_create_conversation_collaboration_events_table.php' => 'Creates append-only collaboration audit table',
    'database/migrations/2026_11_29_100150_backfill_advisor_follow_up_status.php' => 'Backfills completed status from completed_at without marking open work done',
    'database/migrations/2026_11_29_100200_create_conversation_note_mentions_table.php' => 'Creates staff mention rows for internal notes',
    'database/migrations/2026_11_29_100300_create_staff_notifications_table.php' => 'Creates in-app staff notification store',
    'database/migrations/2026_11_29_100400_create_conversation_collaborators_table.php' => 'Creates explicit conversation collaborator inclusion table',
    'resources/views/operations/communications/notifications.blade.php' => 'In-app staff notifications screen',
    'resources/views/operations/communications/workspace/partials/involved-context-panel.blade.php' => 'Scoped context lane for Involved Inbox (no financial controls)',
    'resources/views/operations/repair-orders/partials/repair-order-rail-tab-comms.blade.php' => 'RO rail link into Inbox or Involved Inbox for authorized staff',
    'resources/views/components/operations/communications-workspace.blade.php' => 'Workspace shell: Involved section, notifications bell, compact toolbar host',
    'communications.collaborate' => 'Narrow collaborate capability for Involved Inbox and internal notes without OperationsAccess',
    'conversation_collaboration_events' => 'Audit table for collaboration actions',
    'conversation_collaborators' => 'Explicit staff inclusion table for Involved Inbox',
    'conversation_note_mentions' => 'Staff mention rows on internal notes',
    'staff_notifications' => 'In-app staff notification table (no external delivery)',
    'GET app/communications/involved' => 'Technician Involved Inbox (scoped conversation list)',
    'GET app/communications/involved/fragment' => 'Live poll fragment for Involved Inbox',
    'GET app/communications/conversations/{conversation}/mentionable-staff' => 'Mentionable staff picker for internal notes',
    'GET app/communications/notifications' => 'In-app staff notifications index',
    'POST app/communications/notifications/read-all' => 'Acknowledge all staff notifications',
    'POST app/communications/notifications/{notification}/read' => 'Acknowledge one staff notification',
    // Owner-approved Slice B final workflow hardening (2026-11-29): follow-up and collaborator management, live unread count, due reminders (in-app only).
    'app/Ark/Operations/Communications/ConversationCollaboratorController.php' => 'Include and remove staff on a conversation for Involved Inbox (managers only, audited)',
    'app/Ark/Operations/Conversations/ConversationCollaborationPanel.php' => 'View data for follow-up and included-staff cards in the Inbox and Involved context rails',
    'app/Ark/Operations/Work/ConversationFollowUpController.php' => 'Edit, reassign, and cancel conversation follow-ups with audit and in-app notices',
    'app/Ark/Operations/Work/RedirectsAdvisorWorkActions.php' => 'Redirects after follow-up actions; sends users who lost conversation access to the Involved Inbox',
    'app/Console/Commands/NotifyDueFollowUpsCommand.php' => 'In-app reminders for due and overdue follow-ups, once per follow-up per day (no SMS, email, or push)',
    'resources/views/operations/communications/workspace/partials/collaboration-panel.blade.php' => 'Shared follow-up and included-staff cards for the Inbox and Involved context rails',
    'tests/Feature/Communications/CommunicationsCollaborationSliceB3Test.php' => 'Regression coverage for collaboration Slice B3: mention/revoke access policy, follow-up and collaborator management, unread count, and due reminders',
    'GET app/communications/notifications/unread-count' => 'Live unread count for the in-app notifications link',
    'POST app/communications/conversations/{conversation}/collaborators' => 'Include staff on a conversation',
    'DELETE app/communications/conversations/{conversation}/collaborators/{user}' => 'Remove staff from a conversation',
    'POST app/communications/follow-ups' => 'Create a conversation follow-up from the Inbox or Involved context rail',
    'PATCH app/communications/follow-ups/{followUp}' => 'Edit or reassign a follow-up',
    'PATCH app/communications/follow-ups/{followUp}/complete' => 'Complete a follow-up assigned to the user or managed by operations',
    'PATCH app/communications/follow-ups/{followUp}/cancel' => 'Cancel a follow-up',
    // Owner-approved Slice B UI acceptance (2026-11-29): compact @mention picker for internal notes (no new messaging providers).
    'resources/js/ark-comms-mention-picker.js' => 'Compact searchable @mention picker for internal notes using Tabler/Alpine',
    'resources/js/ark-comms-mention-picker.test.js' => 'Unit coverage for compact @mention picker keyboard and selection behavior',
    // Owner-authorized Communications performance campaign (2026-11-29): query-budget and list-only poll regressions (no new providers).
    'tests/Feature/Communications/CommunicationsInboxPerformanceTest.php' => 'Regression coverage for Inbox query budgets, compound poll signatures, and list-only background refresh',
    // Owner-authorized Stabilization Phase 2 regression gates (2026-11-29): permanent presentation protection (no new providers).
    'tests/Feature/Communications/CommunicationsInternalNotePresentationTest.php' => 'Regression coverage for internal-note Staff only header, author attribution, no Details dropdown, and long-name wrapping',
    // Owner-authorized Phase 3 SMS readability (2026-11-29): outgoing bubble contrast only (no new providers).
    'tests/Feature/Communications/OutgoingSmsBubbleContrastTest.php' => 'Regression coverage for outgoing SMS bubble theme-aware foreground contrast',
    // Owner-authorized progressive loading rebuild (2026-11-29): first-page Inbox, selection_only panels, overflow CSS (no new providers).
    'tests/Feature/Communications/CommunicationsProgressiveLoadingTest.php' => 'Regression coverage for progressive Inbox paging, selection_only thread/context split, and delivery-error overflow constraints',
    // Owner-authorized Release 2 progressive loading (2026-11-29): Inbox append "Show more" control (no new providers).
    'resources/views/operations/communications/workspace/partials/list-more.blade.php' => 'Bottom-of-list Show more control for Inbox cursor append pagination',
    // Owner-authorized Release 3A Inbox organization (2026-11-30): Archive/Spam folders and pins (no new providers).
    'app/Ark/Operations/Conversations/ConversationPin.php' => 'Eloquent model for personal and shop-wide conversation pin preferences',
    'app/Ark/Operations/Conversations/ConversationPinning.php' => 'Personal and shop-wide pin preference service (ordering overlay, not conversation state)',
    'database/migrations/2026_11_30_010000_add_conversation_inbox_organization.php' => 'Archive/Spam timestamps and conversation_pins table for Inbox organization',
    'conversation_pins' => 'Personal and shop-wide pin preference rows (never grants conversation access)',
    'resources/views/operations/communications/workspace/partials/organize-actions.blade.php' => 'Archive, Spam, and pin/unpin contextual actions for the Communications workspace',
    'tests/Feature/Communications/InboxOrganizationTest.php' => 'Regression coverage for Archive/Spam transitions, auto-unarchive, pin isolation, and pagination exclusion',
    'tests/Feature/Communications/MessagePresentationCleanupTest.php' => 'Regression coverage for compact SMS metadata, redundant Details/synopsis removal, and Twilio delivery status transitions',
    'communications.organize' => 'Capability for archive/restore and spam/restore folder actions',
    'communications.pin_personal' => 'Capability for personal conversation pins',
    'communications.pin_shop' => 'Capability for shop-wide conversation pins',
    // Owner-authorized Communications Release 3B (2026-11-30): soft-delete, restore, purge request/review/execute (no new providers).
    'app/Ark/Operations/Conversations/ConversationMessageDeletion.php' => 'Soft-delete, restore, and purge request/review/execute service for conversation messages',
    'app/Ark/Operations/Conversations/ConversationMessageDeletionController.php' => 'HTTP soft-delete and restore for conversation messages',
    'app/Ark/Operations/Conversations/ConversationMessageDeletionEvent.php' => 'Append-only audit rows for message deletion lifecycle',
    'app/Ark/Operations/Conversations/ConversationMessagePurgeController.php' => 'Purge request queue, approve/reject, and execute endpoints',
    'app/Ark/Operations/Conversations/ConversationMessagePurgeProtection.php' => 'Protected-record eligibility checks before permanent deletion',
    'app/Ark/Operations/Conversations/ConversationMessagePurgeRequest.php' => 'Eloquent model for permanent-deletion requests',
    'app/Ark/Operations/Conversations/ConversationMessageTombstone.php' => 'Deleted-message tombstone presentation for authorized viewers',
    'database/migrations/2026_11_30_140000_add_conversation_message_deletion.php' => 'Soft-delete columns, purge requests, and deletion audit tables',
    // Owner-authorized customer-centric conversation identity (2026-12-01): channels are not separate customer threads.
    'database/migrations/2026_12_02_100000_add_customer_id_to_conversations.php' => 'Nullable conversations.customer_id for customer-centric conversation identity',
    'app/Ark/Operations/Conversations/UnambiguousCustomerLookup.php' => 'Exact-one customer match for phone/email; shared contacts stay unresolved',
    'app/Ark/Operations/Conversations/ConversationAdoption.php' => 'Stamp unresolved conversations with a known customer without destructive merges',
    'tests/Feature/Communications/CustomerCentricConversationIdentityTest.php' => 'Regression: one customer conversation across SMS/email; shared contacts; no-phone customers',
    'tests/Feature/Communications/CustomerConversationConcurrencyTest.php' => 'Regression: concurrent MySQL hub creation, shared-phone claim isolation, reassigned-number history ownership',
    'tests/Feature/Communications/CustomerConversationContinuityWorkspaceTest.php' => 'Regression: unified timeline, unread, RO-scoped messages, search/deep-link continuity for customer hubs',
    // Owner-authorized customer hub lifecycle + identity safety (Core #351, 2026-12-07): provision hubs on
    // phone-link/email changes; dry-run reconcile may claim unambiguous endpoints; stamped ownership beats address match.
    // No SMS/MMS/voice providers, no production apply without separate owner authorization.
    'app/Ark/Operations/Conversations/EnsureCustomerConversationHub.php' => 'Lifecycle ensure of customer hubs when phone is linked or eligible email is present (Inbox reads stay mutation-free)',
    'app/Ark/Operations/Conversations/ClaimableCustomerEndpoints.php' => 'Read-only preview of historical phone/email endpoints forCustomer would claim under ConversationAdoption::canClaim',
    'app/Ark/Operations/Conversations/ReconcileCustomerConversationHubs.php' => 'Tenant-scoped hub backfill with dry-run claim reporting; apply uses forCustomer and never overwrites foreign ownership',
    'app/Console/Commands/ReconcileCustomerConversationHubsCommand.php' => 'Artisan dry-run/apply entry for customer hub reconciliation (default dry-run)',
    'docs/engineering/COMMS_CUSTOMER_HUB_RECONCILE.md' => 'Inspection and reconciliation procedure for missing customer hubs (apply requires separate owner authorization)',
    'tests/Feature/Communications/CustomerConversationHubLifecycleTest.php' => 'Regression: hub ensure on link/email, shared-email ownership, dry-run claims, foreign ownership preservation',
    'tests/Feature/Communications/InboxComposerLayoutAndEmailEligibilityTest.php' => 'Regression: Inbox composer Email eligibility and hub compose targets without Inbox-read mutations',
    'tests/Feature/Communications/InboxActivitySemanticsTest.php' => 'Regression: Inbox activity-only sort, empty-hub exclusion, call-aware visibility, and null-activity pagination',
    'app/Ark/Operations/Customers/CustomerStoreController.php' => 'Customer create lifecycle calls EnsureCustomerConversationHub when an eligible email is present (no messaging providers)',
    'app/Ark/Operations/Customers/CustomerUpdateController.php' => 'Customer email change lifecycle calls EnsureCustomerConversationHub (no messaging providers)',
    // Pre-existing main hole: portal booking adoption references EmailVerification/PhoneVerification namespaces.
    'app/Ark/Operations/Booking/PortalBookingIdentityAdoption.php' => 'Portal booking identity adoption reuses verification authorities; not a messaging transport',
    'tests/Feature/Operations/Booking/PortalBookingIdentityAdoptionTest.php' => 'Regression for portal booking identity adoption proofs',
    'docs/engineering/ENGINEERING_PHILOSOPHY.md' => 'Directional OSS/self-hosted/deterministic-algorithm guidance (docs only; no routing or commercial changes)',
    'docs/communications/customer-conversation-reconciliation.md' => 'Safe idempotent reconciliation proposal for duplicate contact-keyed threads (no production merge)',
    // Owner-authorized architecture documentation (2026-12): Inbox contract, comparative study, Alternative A plan.
    // Docs only — no product implementation, migrations, or production reconcile by publishing these files.
    'docs/communications/README.md' => 'Communications architecture index (owner contract, Alternative A plan, doctrine companions)',
    'docs/communications/inbox-omnichannel-architecture.md' => 'Phase A Inbox channel/provider registry, All/History completeness, and remaining activation gates (docs only)',
    'docs/communications/provider-integration-guide.md' => 'How to add a provider for an existing channel and prove delivery (docs only)',
    'docs/communications/channel-integration-guide.md' => 'What a new channel requires beyond a new provider (docs only)',
    'docs/communications/evidence/communications-acceptance-remediation-ledger.md' => 'Finding-by-finding remediation status after the acceptance audit (docs only)',
    'docs/communications/evidence/communications-suite-classification-2026-12-19.md' => 'Classification of audit Communications failures, errors, and skips (docs only)',
    'docs/communications/evidence/communications-remediation-performance-2026-12-19.md' => 'Local Inbox performance comparison on the acceptance fixture (docs only)',
    'docs/communications/evidence/communications-send-path-audit-2026-12-19.md' => 'Send-path inventory and remaining durability limits (docs only)',
    'docs/communications/evidence/communications-data-integrity-remaining-2026-12-19.md' => 'Remaining production integrity verification requirement (docs only)',
    'docs/communications/evidence/communications-remediation-focused-failures-2026-12-19.md' => 'Focused remediation failure record (docs only)',
    'docs/communications/owner-inbox-architectural-contract.md' => 'Owner-approved unified Inbox behavioral requirements (docs only)',
    'docs/communications/comparative-architecture-study-2026-12.md' => 'Comparative architecture research vs Chatwoot/Respond.io/Quo (docs only; Chatwoot not vendored)',
    'docs/communications/alternative-a-implementation-plan.md' => 'Stage 1–3 Alternative A consolidation plan awaiting owner acceptance before product work',
    // Owner-authorized Alternative A Stage 1 (2026-12-08): canonical redirects, channel bindings,
    // call_session.conversation_id, last_communication_at — local/non-prod development; no production migrate/deploy.
    'config/ark-communications.php' => 'Canonical authority feature gate (ARK_COMMS_CANONICAL_AUTHORITY)',
    'database/migrations/2026_12_08_100000_add_conversation_canonical_authority.php' => 'Stage 1 schema pack A+B+C (canonical redirect, bindings, activity clock, call conversation_id)',
    'app/Ark/Operations/Conversations/ConversationCanonical.php' => 'Cycle-free canonical redirect resolution for Conversation authority',
    'app/Ark/Operations/Conversations/ConversationChannelBinding.php' => 'Eloquent model for conversation_channel_bindings ownership rows',
    'app/Ark/Operations/Conversations/ConversationChannelBindings.php' => 'Bind/end/transfer normalized channel addresses onto canonical Conversations',
    'app/Ark/Operations/Conversations/ConversationContactKey.php' => 'Shared phone/email/channel key normalization for resolver and bindings',
    'app/Ark/Operations/Conversations/ConversationCommunicationActivity.php' => 'Advances conversations.last_communication_at for real communication events only',
    'app/Ark/Operations/Conversations/BackfillConversationActivityClocks.php' => 'Dry-run-first tenant backfill of last_communication_at from legitimate message/call history',
    'app/Console/Commands/BackfillConversationActivityClocksCommand.php' => 'Artisan dry-run/apply entry for activity clock backfill',
    'app/Ark/Operations/Communications/CommunicationsRequestMemo.php' => 'Request/unit-of-work memo for Inbox hot-path reads; flushed on HTTP terminate and queue jobs',
    'app/Ark/Operations/Messaging/OutboundMessengerTransport.php' => 'Provider-neutral Messenger send port; Core stays unconfigured',
    'app/Ark/Operations/Messaging/OutboundMessengerResult.php' => 'Messenger send result DTO for the transport port',
    'app/Ark/Operations/Messaging/NotConfiguredOutboundMessengerTransport.php' => 'Standalone Core Messenger transport that refuses send',
    'app/Ark/Operations/Messaging/Messenger/MessengerContactAddress.php' => 'Page ID + PSID contact address encoding for Messenger identity',
    'app/Ark/Operations/Messaging/Messenger/MessengerResponseWindow.php' => 'Standard 24-hour Messenger reply window; no policy-tag reopen',
    'database/migrations/2026_12_10_120000_add_messenger_page_id_to_customers.php' => 'Customer messenger_page_id for Page-scoped Messenger identity',
    'docs/communications/meta-messenger-owner-setup.md' => 'Owner Meta dashboard setup for hosted Messenger (docs only)',
    'docs/communications/evidence/native-messenger-2026-12/READY_FOR_DEPLOYMENT.md' => 'Native Messenger release prep inventory (no deploy)',
    'docs/communications/evidence/native-messenger-2026-12/RELEASE_ARTIFACTS.md' => 'Native Messenger release artifact and Meta blocker record',
    'docs/communications/evidence/native-messenger-2026-12/screenshots/messenger-connection-settings.jpg' => 'Messenger Connect settings UI reference screenshot',
    'docs/communications/evidence/native-messenger-2026-12/screenshots/messenger-inbox-composer.jpg' => 'Messenger Inbox composer UI reference screenshot',
    'docs/communications/evidence/native-messenger-2026-12/meta-progress/STATUS.md' => 'Live Meta dashboard configuration progress (docs only)',
    'docs/communications/evidence/native-messenger-2026-12/meta-progress/WEBHOOK_VERIFICATION.md' => 'Post-deploy Meta webhook verification sequence (docs only)',
    'docs/communications/evidence/native-messenger-2026-12/arkademy-drafts/README.md' => 'ARKademy Messenger draft index; unpublished until LNP acceptance',
    'docs/communications/evidence/native-messenger-2026-12/arkademy-drafts/01-connecting-facebook-messenger.md' => 'ARKademy draft: connect Facebook Messenger (unpublished)',
    'docs/communications/evidence/native-messenger-2026-12/arkademy-drafts/02-receiving-and-replying.md' => 'ARKademy draft: receive/reply including attachments (unpublished)',
    'docs/communications/evidence/native-messenger-2026-12/arkademy-drafts/03-linking-messenger-to-customer.md' => 'ARKademy draft: link Messenger to customer (unpublished)',
    'docs/communications/evidence/native-messenger-2026-12/arkademy-drafts/04-messenger-reply-windows.md' => 'ARKademy draft: reply windows (unpublished)',
    'docs/communications/evidence/native-messenger-2026-12/arkademy-drafts/05-reconnect-or-disconnect.md' => 'ARKademy draft: reconnect/disconnect (unpublished)',
    'docs/communications/evidence/native-messenger-2026-12/arkademy-drafts/06-troubleshooting.md' => 'ARKademy draft: troubleshooting (unpublished)',
    'docs/communications/evidence/native-messenger-2026-12/arkademy-drafts/video-storyboard-connect-messenger.md' => 'ARKademy video storyboard draft (unpublished)',
    'tests/Feature/Operations/MessengerIdentityAndTransportTest.php' => 'Messenger Page+PSID identity, window, and unconfigured transport',
    'database/migrations/2026_12_09_180000_add_call_session_activity_lookup_indexes.php' => 'Covering indexes for call activity aggregates and latest-call-by-phone lookups',
    'tests/Feature/Communications/ConversationActivityClockBackfillTest.php' => 'Activity clock backfill dry-run, idempotency, empty skip, call inclusion, fallback probe',
    'docs/communications/evidence/alt-a-lnp-early-access-cutover-2026-12/inbox-perf-recovery/residual-selection-investigation.txt' => 'Selection path investigation (selection_only vs full inbox mismeasure)',
    'docs/communications/evidence/alt-a-lnp-early-access-cutover-2026-12/inbox-perf-recovery/high-efficiency-pass-report.txt' => 'High-efficiency performance pass before/after and scale evidence',
    'docs/communications/evidence/alt-a-lnp-early-access-cutover-2026-12/inbox-perf-recovery/high-efficiency-baseline-before.txt' => 'High-efficiency UI-path baselines before corrections',
    'docs/communications/evidence/alt-a-lnp-early-access-cutover-2026-12/inbox-perf-recovery/high-efficiency-baseline-after.txt' => 'High-efficiency UI-path baselines after corrections',
    'docs/communications/evidence/alt-a-lnp-early-access-cutover-2026-12/inbox-perf-recovery/high-efficiency-scale.txt' => '1x/10x/100x history scale before activity-clock completion',
    'docs/communications/evidence/alt-a-lnp-early-access-cutover-2026-12/inbox-perf-recovery/high-efficiency-regression.txt' => 'High-efficiency regression Pest summary',
    'docs/communications/evidence/alt-a-lnp-early-access-cutover-2026-12/inbox-perf-recovery/activity-clock-release-candidate.txt' => 'Activity clock optimization release candidate and dry-run/apply evidence',
    'docs/communications/evidence/alt-a-lnp-early-access-cutover-2026-12/inbox-perf-recovery/activity-clock-apply-ark_lnp_inbox_perf_1796834515.txt' => 'Local activity clock apply report (1x restore)',
    'docs/communications/evidence/alt-a-lnp-early-access-cutover-2026-12/inbox-perf-recovery/activity-clock-apply-ark_lnp_scale_10x_hist.txt' => 'Local activity clock apply report (10x history)',
    'docs/communications/evidence/alt-a-lnp-early-access-cutover-2026-12/inbox-perf-recovery/activity-clock-apply-ark_lnp_scale_100x_hist.txt' => 'Local activity clock apply report (100x history)',
    'docs/communications/evidence/alt-a-lnp-early-access-cutover-2026-12/inbox-perf-recovery/activity-clock-dry-run-1x.txt' => 'Activity clock dry-run on LNP restore',
    'docs/communications/evidence/alt-a-lnp-early-access-cutover-2026-12/inbox-perf-recovery/activity-clock-scale-final.txt' => 'Post-backfill 1x/10x/100x history scale timings',
    'docs/communications/evidence/alt-a-lnp-early-access-cutover-2026-12/inbox-perf-recovery/activity-clock-scale-after.txt' => 'Post-backfill scale timings (intermediate)',
    'docs/communications/evidence/alt-a-lnp-early-access-cutover-2026-12/inbox-perf-recovery/activity-clock-pop-10x.txt' => 'Population-growth 10x authorities scale timings',
    'docs/communications/evidence/alt-a-lnp-early-access-cutover-2026-12/inbox-perf-recovery/activity-clock-regression.txt' => 'Activity clock + Inbox semantics Pest summary',
    'app/Ark/Operations/Conversations/ConversationAddressReassignment.php' => 'Ends active routing bindings and archives endpoint addresses; preserves historical redirects',
    'conversation_channel_bindings' => 'Historical and current channel address ownership on canonical Conversations',
    'tests/Feature/Communications/CanonicalConversationAuthorityStage1Test.php' => 'Stage 1 lifecycle: unmatched phone, redirect, reassignment, warranty email, directory link, ambiguous share',
    'tests/Feature/Communications/CanonicalAuthorityCorrectionsTest.php' => 'Stage 1 corrections: historical ownership, binding steal refusal, atomic activity, canonical ops/deep links, gate rollback reads',
    'tests/Feature/Communications/CanonicalAuthorityTenantScopeTest.php' => 'Shared-host tenant allowlist for canonical authority write/presentation gate',
    'database/migrations/2026_12_08_110000_add_conversation_binding_active_slot.php' => 'Unique active channel-address owner (active_slot) for MySQL/SQLite',
    'tests/Feature/Communications/UnifiedInboxStage2Test.php' => 'Stage 2: identity-first list, no call kinds, unified timeline/composer, hosted Stancl lifecycle',
    'docs/communications/evidence/alt-a-stage2-unified-inbox-2026-12.md' => 'Stage 2 unified Inbox acceptance evidence',
    'app/Ark/Operations/Communications/StaffNotificationDeepLink.php' => 'Canonical Inbox deep links for staff notifications (mention/message anchors)',
    'tests/Feature/Communications/CanonicalMentionDeepLinksStage3Test.php' => 'Stage 3: mention notifications resolve to canonical authority with durable deep links',
    'docs/communications/evidence/alt-a-stage3-mentions-deeplinks-2026-12.md' => 'Stage 3 mention notifications and canonical deep-link evidence',
    'docs/communications/evidence/alt-a-stage1-corrections-2026-12.md' => 'Stage 1 pre-merge ownership/routing/activity corrections evidence',
    'docs/communications/evidence/alt-a-stage1-performance-baseline-2026-12.md' => 'Pre-change Inbox performance baseline for Alternative A Stage 1',
    'docs/communications/evidence/alt-a-stage1-decisions-and-acceptance-2026-12.md' => 'Stage 1 decision record and local acceptance evidence',
    'docs/communications/evidence/alt-a-final-acceptance-2026-12/README.md' => 'Stacked Stages 1–3 final integration acceptance evidence index',
    'docs/communications/evidence/alt-a-stabilization-2026-12/README.md' => 'Final stabilization: ownership, upgrade/rollback, perf compare, collaboration',
    'docs/communications/evidence/alt-a-stabilization-2026-12/regression-closure-2026-12-08.md' => 'Named Alt-A focused regression root causes, local suite results, stacked PR integrity',
    'docs/communications/evidence/alt-a-stabilization-2026-12/suites-regression-closure.log' => 'Local Pest JSON summary for Alt-A regression-closure suite',
    'docs/communications/evidence/alt-a-stabilization-2026-12/perf/regression-closure-perf.log' => 'Local Inbox performance Pest JSON after regression closure',
    'docs/communications/evidence/alt-a-operational-acceptance-2026-12/README.md' => 'Packaged Stancl acceptance host: Check In fix, pin procedure, transport owner actions',
    'docs/communications/evidence/alt-a-lnp-early-access-cutover-2026-12/README.md' => 'LugsNPlugs early-access cutover preparation evidence (no deploy)',
    'docs/communications/evidence/alt-a-lnp-early-access-cutover-2026-12/sms-ownership-false-negative-2026-12-08.md' => 'Hub SMS ownership false-negative investigation and correction evidence',
    'docs/communications/evidence/alt-a-lnp-early-access-cutover-2026-12/READY_FOR_DEPLOYMENT.md' => 'Prepare-for-release inventory, package, topology, and gate status (no deploy)',
    'docs/communications/evidence/alt-a-lnp-early-access-cutover-2026-12/migration-rehearsal-2026-12-09.md' => 'Isolated LNP tenant dump migration rehearsal for Stage 1 schema',
    'docs/communications/evidence/alt-a-lnp-early-access-cutover-2026-12/DEPLOYED_AND_HEALTHY.md' => 'Post-cutover live revision and health evidence for LugsNPlugs early access',
    'docs/communications/evidence/alt-a-lnp-early-access-cutover-2026-12/CANONICAL_INIT_ACCEPTANCE_FAILURE.md' => 'Acceptance failure: missing existing-data canonical initialization; isolated dry-run evidence',
    'docs/communications/evidence/alt-a-lnp-early-access-cutover-2026-12/INBOX_PERF_RECOVERY.md' => 'Post-init Inbox projection performance root cause and recovery evidence',
    'docs/communications/evidence/alt-a-lnp-early-access-cutover-2026-12/INBOX_PERF_DEPLOYED.md' => 'Production deploy and acceptance evidence for Inbox performance recovery',
    'docs/communications/evidence/alt-a-lnp-early-access-cutover-2026-12/inbox-perf-recovery/before-prod-readonly.txt' => 'Production read-only Inbox SQL profile before recovery',
    'docs/communications/evidence/alt-a-lnp-early-access-cutover-2026-12/inbox-perf-recovery/before-local-restore.txt' => 'Isolated post-init restore Inbox timings before recovery',
    'docs/communications/evidence/alt-a-lnp-early-access-cutover-2026-12/inbox-perf-recovery/after-local-restore.txt' => 'Isolated post-init restore Inbox timings after recovery',
    'docs/communications/evidence/alt-a-lnp-early-access-cutover-2026-12/inbox-perf-recovery/after-query-breakdown.txt' => 'Post-recovery query breakdown on isolated restore',
    'docs/communications/evidence/alt-a-lnp-early-access-cutover-2026-12/inbox-perf-recovery/canonical-verify.txt' => 'Named-customer and lane-count preservation after recovery',
    'docs/communications/evidence/alt-a-lnp-early-access-cutover-2026-12/inbox-perf-recovery/membership-equivalence.txt' => 'Old vs new discoverability membership equivalence including 13 phone-only hubs',
    'docs/communications/evidence/alt-a-lnp-early-access-cutover-2026-12/canonical-init-rehearsal/after-apply-verify.txt' => 'Isolated LNP canonical initialization rehearsal artifact',
    'docs/communications/evidence/alt-a-lnp-early-access-cutover-2026-12/canonical-init-rehearsal/apply-idempotent.log' => 'Isolated LNP canonical initialization rehearsal artifact',
    'docs/communications/evidence/alt-a-lnp-early-access-cutover-2026-12/canonical-init-rehearsal/apply.log' => 'Isolated LNP canonical initialization rehearsal artifact',
    'docs/communications/evidence/alt-a-lnp-early-access-cutover-2026-12/canonical-init-rehearsal/bindings-and-discoverable.txt' => 'Isolated LNP canonical initialization rehearsal artifact',
    'docs/communications/evidence/alt-a-lnp-early-access-cutover-2026-12/canonical-init-rehearsal/counts-before.txt' => 'Isolated LNP canonical initialization rehearsal artifact',
    'docs/communications/evidence/alt-a-lnp-early-access-cutover-2026-12/canonical-init-rehearsal/db-name.txt' => 'Isolated LNP canonical initialization rehearsal artifact',
    'docs/communications/evidence/alt-a-lnp-early-access-cutover-2026-12/canonical-init-rehearsal/dry-run.log' => 'Isolated LNP canonical initialization rehearsal artifact',
    'docs/communications/evidence/alt-a-lnp-early-access-cutover-2026-12/canonical-init-rehearsal/env.txt' => 'Isolated LNP canonical initialization rehearsal artifact',
    'docs/communications/evidence/alt-a-lnp-early-access-cutover-2026-12/canonical-init-rehearsal/inbox-perf.txt' => 'Isolated LNP canonical initialization rehearsal artifact',
    'docs/communications/evidence/alt-a-lnp-early-access-cutover-2026-12/canonical-init-rehearsal/named-before.txt' => 'Isolated LNP canonical initialization rehearsal artifact',
    'docs/communications/evidence/alt-a-lnp-early-access-cutover-2026-12/canonical-init-rehearsal/named-threads.txt' => 'Isolated LNP canonical initialization rehearsal artifact',
    'app/Ark/Operations/Conversations/InitializeCanonicalAuthorities.php' => 'Idempotent existing-data canonical authority initialization (redirects/bindings; no message moves)',
    'app/Console/Commands/InitializeCanonicalAuthoritiesCommand.php' => 'Artisan dry-run/apply entry for InitializeCanonicalAuthorities',
    'tests/Feature/Communications/InitializeCanonicalAuthoritiesTest.php' => 'Pest coverage for canonical existing-data initialization',
    'docs/communications/evidence/alt-a-lnp-early-access-cutover-2026-12/screenshots/comms-workspace-refined.png' => 'Cutover evidence screenshot: refined Communications workspace',
    'docs/communications/evidence/alt-a-lnp-early-access-cutover-2026-12/screenshots/comms-header-name-state.png' => 'Cutover evidence screenshot: conversation header name and state',
    'docs/communications/evidence/alt-a-lnp-early-access-cutover-2026-12/screenshots/comms-context-compact-contacts.png' => 'Cutover evidence screenshot: compact contacts and multi vehicle/RO rail',
    'docs/communications/evidence/alt-a-operational-acceptance-2026-12/perf/run.log' => 'Hosted packaged-pin Inbox timing compare',
    'docs/communications/evidence/alt-a-operational-acceptance-2026-12/perf/candidate-timings.txt' => 'Packaged-pin Inbox timings',
    'docs/communications/evidence/alt-a-operational-acceptance-2026-12/perf/baseline-timings.txt' => 'Baseline timings during packaged-pin compare',
    'docs/communications/evidence/alt-a-operational-acceptance-2026-12/http/notif-run.log' => 'Dual-session notification acceptance on packaged pin',
    'docs/communications/evidence/alt-a-operational-acceptance-2026-12/http/inbox-timings.txt' => 'Inbox filter timings on packaged pin',
    'docs/communications/evidence/alt-a-operational-acceptance-2026-12/http/checkin-warranty-email-url.txt' => 'Unmatched email Check In URL after fix',
    'docs/communications/evidence/alt-a-operational-acceptance-2026-12/http/checkin-known-multi-location.txt' => 'Known Multi Check In store redirect to RO',
    'docs/communications/evidence/alt-a-operational-acceptance-2026-12/http/checkin-known-multi-post-headers.txt' => 'Known Multi Check In POST response headers',
    'docs/communications/evidence/alt-a-operational-acceptance-2026-12/http/molly-unread-before.json' => 'Molly unread before mention',
    'docs/communications/evidence/alt-a-operational-acceptance-2026-12/http/molly-unread-after.json' => 'Molly unread after mention',
    'docs/communications/evidence/alt-a-operational-acceptance-2026-12/http/molly-unread-final.json' => 'Molly unread final',
    'docs/communications/evidence/alt-a-operational-acceptance-2026-12/http/molly-deep-link-location.txt' => 'Molly mention deep-link location',
    'docs/communications/evidence/alt-a-operational-acceptance-2026-12/http/molly-deep-link-headers.txt' => 'Molly markRead headers',
    'docs/communications/evidence/alt-a-operational-acceptance-2026-12/http/edward-internal-note-headers.txt' => 'Edward internal note headers',
    'docs/communications/evidence/alt-a-operational-acceptance-2026-12/http/edward-login-headers.txt' => 'Edward login headers',
    'docs/communications/evidence/alt-a-operational-acceptance-2026-12/http/molly-login-headers.txt' => 'Molly login headers',
    'docs/communications/evidence/alt-a-operational-acceptance-2026-12/http/edward-login-code.txt' => 'Edward login status',
    'docs/communications/evidence/alt-a-operational-acceptance-2026-12/http/molly-login-code.txt' => 'Molly login status',
    'docs/communications/evidence/alt-a-atomic-integration-2026-12/README.md' => 'Atomic integration candidate vs main: baseline comparison, upgrade paging, suite summary',
    'docs/communications/evidence/alt-a-atomic-integration-2026-12/main-vs-candidate-stage1-comparison.json' => 'Main vs candidate failure classification for Stage 1 focused failing suites',
    'docs/communications/evidence/alt-a-atomic-integration-2026-12/main-vs-candidate-stage2-comparison.json' => 'Main vs candidate failure classification for Stage 2 focused failing suites',
    'docs/communications/evidence/alt-a-atomic-integration-2026-12/suites-integrated-summary.json' => 'Compact Pest summary for integrated Alt-A local suite',
    'docs/communications/evidence/alt-a-atomic-integration-2026-12/suites-upgrade-acceptance.log' => 'Pest JSON for upgrade paging, ownership, Stage 1–3, and progressive suites',
    'docs/communications/evidence/alt-a-atomic-integration-2026-12/perf-gate.log' => 'Inbox performance Pest JSON on atomic integration tip',
    'docs/communications/evidence/alt-a-atomic-integration-2026-12/stage1-failing-suites.txt' => 'Stage 1 CI FAIL suite headers used for baseline replay',
    'docs/communications/evidence/alt-a-atomic-integration-2026-12/stage2-failing-suites.txt' => 'Stage 2 CI FAIL suite headers used for baseline replay',
    'docs/communications/evidence/alt-a-atomic-integration-2026-12/stage1-failing-files.txt' => 'Stage 1 failing suite file list for baseline replay',
    'docs/communications/evidence/alt-a-atomic-integration-2026-12/stage2-failing-files.txt' => 'Stage 2 failing suite file list for baseline replay',
    'docs/communications/evidence/alt-a-atomic-integration-2026-12/stage1-failed-cases.txt' => 'Stage 1 failing case names from focused FAIL headers',
    'docs/communications/evidence/alt-a-atomic-integration-2026-12/stage2-failed-cases.txt' => 'Stage 2 failing case names from focused FAIL headers',
    'docs/communications/evidence/alt-a-atomic-integration-2026-12/stage1-focused-failures-raw.txt' => 'Raw Stage 1 focused failure excerpt for baseline replay',
    'docs/communications/evidence/alt-a-atomic-integration-2026-12/stage2-focused-failures-raw.txt' => 'Raw Stage 2 focused failure excerpt for baseline replay',
    'docs/communications/evidence/alt-a-atomic-integration-2026-12/focused-vs-main.txt' => 'ci-focused-tests.sh output for integration tip vs main',
    'docs/communications/evidence/alt-a-atomic-integration-2026-12/focused-vs-main-broad.txt' => 'Broad-change notes from focused test selection vs main',
    'docs/communications/evidence/alt-a-atomic-integration-2026-12/candidate-sha.txt' => 'Pinned integration candidate tip SHA',
    'docs/communications/evidence/alt-a-atomic-integration-2026-12/call-note-regression.log' => 'Candidate-induced call-note redirect failure before assertion alignment',
    'docs/communications/evidence/alt-a-atomic-integration-2026-12/call-note-fixed.log' => 'Call-note redirect assertion after conversation authority alignment',
    'docs/communications/evidence/alt-a-atomic-integration-2026-12/perf/run.log' => 'Hosted baseline vs tip-overlay Inbox timing compare',
    'docs/communications/evidence/alt-a-atomic-integration-2026-12/perf/baseline-timings.txt' => 'Hosted composer-pin Inbox timings',
    'docs/communications/evidence/alt-a-atomic-integration-2026-12/perf/candidate-timings.txt' => 'Hosted tip-overlay Inbox timings',
    'docs/communications/evidence/alt-a-atomic-integration-2026-12/http/notif-run.log' => 'Dual-session mention notification acceptance run log',
    'docs/communications/evidence/alt-a-atomic-integration-2026-12/http/inbox-timings.txt' => 'Hosted Inbox filter/open timings during dual-session acceptance',
    'docs/communications/evidence/alt-a-atomic-integration-2026-12/http/molly-unread-before.json' => 'Molly unread badge before Inbox mention',
    'docs/communications/evidence/alt-a-atomic-integration-2026-12/http/molly-unread-after.json' => 'Molly unread badge after Inbox mention without refresh',
    'docs/communications/evidence/alt-a-atomic-integration-2026-12/http/molly-unread-final.json' => 'Molly unread badge after dual-session acceptance',
    'docs/communications/evidence/alt-a-atomic-integration-2026-12/http/molly-deep-link-location.txt' => 'Staff mention deep-link Location after markRead',
    'docs/communications/evidence/alt-a-atomic-integration-2026-12/http/molly-deep-link-headers.txt' => 'HTTP headers for Molly notification markRead',
    'docs/communications/evidence/alt-a-atomic-integration-2026-12/http/edward-internal-note-headers.txt' => 'HTTP headers for Edward Inbox internal-note post',
    'docs/communications/evidence/alt-a-atomic-integration-2026-12/http/edward-login-headers.txt' => 'HTTP headers for Edward acceptance login',
    'docs/communications/evidence/alt-a-atomic-integration-2026-12/http/molly-login-headers.txt' => 'HTTP headers for Molly acceptance login',
    'docs/communications/evidence/alt-a-atomic-integration-2026-12/http/edward-login-code.txt' => 'Edward login HTTP status code',
    'docs/communications/evidence/alt-a-atomic-integration-2026-12/http/molly-login-code.txt' => 'Molly login HTTP status code',
    'docs/communications/inbox-omnichannel-architecture.md' => 'Phase A Inbox channel/provider registry, All/History completeness, and remaining activation gates (docs only)',
    'docs/communications/channel-extensibility-contracts-2026-12.md' => 'Stage 3 channel integration contracts (email/Messenger/portal/provider) without new Inbox ontologies',
    'tests/Feature/Communications/CanonicalTimelineOwnershipAcceptanceTest.php' => 'Canonical timeline ownership vs mutable phone/customer stamps, including pre-migration rows',
    'tests/Feature/Communications/CanonicalChannelExtensibilityContractTest.php' => 'Contract coverage that new channels reuse Conversation resolve/record/activity',
    'scripts/seed-alt-a-acceptance-fixtures.php' => 'Local/non-prod Alternative A acceptance fixture seed (refuses production)',
    'scripts/alt-a-dual-session-notification-acceptance.sh' => 'Hosted dual-session mention notification acceptance harness',
    'scripts/alt-a-hosted-perf-compare.sh' => 'Hosted baseline-vs-candidate Inbox HTTP timing compare',
    'tests/Support/CommunicationsInboxPerformanceBaseline.php' => 'Shared fixtures for Inbox performance baseline capture (no providers)',
    'scripts/capture-communications-inbox-performance-baseline.php' => 'CLI capture of Inbox projection query/wall-clock baseline JSON',
    'resources/views/operations/communications/purge-requests/index.blade.php' => 'Moderation queue for pending permanent-deletion requests',
    'resources/views/operations/communications/partials/message-deletion-controls.blade.php' => 'Soft-delete, tombstone, restore, and purge-request controls on message bubbles',
    'app/Ark/Operations/RepairOrders/StoreRepairOrderInternalNoteController.php' => 'RO Team-mode internal note store reusing ConversationRecorder and mentions',
    'app/Ark/Operations/RepairOrders/RepairOrderMentionableStaffController.php' => 'RO-scoped mentionable staff picker before a conversation exists',
    'app/Ark/Operations/RepairOrders/RepairOrderCommunicationsDeepLink.php' => 'RO-aware StaffNotification deep links into Communications Team mode',
    'resources/js/ark-ro-comms-modes.js' => 'Customer / Team / All Activity mode switch for RO Communications',
    'tests/Feature/Operations/RepairOrderTeamCommunicationsTest.php' => 'RO Team composer, mentions, deep links, and customer-channel safety',
    'tests/Feature/Communications/ConversationMessageDeletionTest.php' => 'Regression coverage for soft-delete, restore, self-approval block, protected purge, and scrub idempotency',
    'GET app/repair-orders/{repairOrder}/communications/mentionable-staff' => 'Mentionable staff for RO Team composer without requiring a conversation',
    'POST app/repair-orders/{repairOrder}/communications/internal-note' => 'Post staff-only internal note from RO Communications Team mode',
    'conversation_message_purge_requests' => 'Permanent-deletion request workflow table',
    'conversation_message_deletion_events' => 'Message deletion lifecycle audit table',
    'communications.soft_delete' => 'Capability to soft-delete a message from ordinary view',
    'communications.view_deleted' => 'Capability to view deleted-message tombstones and audit metadata',
    'communications.restore_deleted' => 'Capability to restore a soft-deleted message',
    'communications.request_purge' => 'Capability to request permanent deletion',
    'communications.review_purge' => 'Capability to approve or reject purge requests (delegated)',
    'communications.execute_purge' => 'Capability to execute an approved purge (delegated)',
    'POST app/conversations/{conversation}/messages/{message}/delete' => 'Soft-delete a conversation message',
    'POST app/conversations/{conversation}/messages/{message}/restore' => 'Restore a soft-deleted conversation message',
    'POST app/conversations/{conversation}/messages/{message}/purge-request' => 'Request permanent deletion of a message',
    'GET app/communications/purge-requests' => 'Pending permanent-deletion moderation queue',
    'POST app/communications/purge-requests/{purgeRequest}/approve' => 'Approve a purge request',
    'POST app/communications/purge-requests/{purgeRequest}/reject' => 'Reject a purge request',
    'POST app/communications/purge-requests/{purgeRequest}/execute' => 'Execute an approved purge',
    // Owner-authorized Communications Unification Slice 1 (Core #325, 2026-11-30): unified customer
    // discussion read model over existing endpoint conversations — no new providers or transports.
    'app/Ark/Operations/Communications/UnifiedCustomerConversationProjection.php' => 'Provider-neutral read model grouping customer-owned SMS/email endpoint conversations for Inbox and compose destinations without merging rows',
    'tests/Feature/Communications/UnifiedCustomerConversationProjectionTest.php' => 'Regression coverage for Conti-style multi-channel grouping, compose destinations, shared-phone isolation, and recipient selection safety',
    'tests/Feature/Communications/UnifiedCustomerDiscussionAcceptanceTest.php' => 'Authenticated Conti-style Inbox/composer acceptance and unused-email workflow coverage for Communications Unification Slice 1',
    // Owner-authorized Core #337 (2026-12-02): directory contacts/organizations link into the existing
    // shared Communications workspace via ConversationLinker — no new providers, SMS/MMS/voice senders,
    // or parallel inbox. Correspondence is a view across linked threads, not a merged mega-thread.
    'app/Ark/Operations/Directory/Correspondence/DirectoryContactLinker.php' => 'Links directory people/organizations to existing conversations through ConversationLinker; unlink is audited; no message copy or transport',
    'app/Ark/Operations/Directory/Correspondence/UnambiguousDirectoryLookup.php' => 'Exact-one directory endpoint match for phone/email; shared endpoints stay unresolved for staff choice',
    'app/Ark/Operations/Directory/Http/DirectoryContactLinkController.php' => 'HTTP link/unlink/create-person/claim-history for directory contacts on workspace threads',
    'app/Ark/Operations/Directory/Http/DirectoryOrganizationCorrespondenceController.php' => 'Organization correspondence list: aggregate linked threads without merging them',
    'resources/views/operations/directory/partials/contact-link-panel.blade.php' => 'Staff panel to link or create directory contacts from a workspace thread',
    'resources/views/operations/directory/organizations/correspondence.blade.php' => 'Organization-level view of linked correspondence threads',
    'resources/views/operations/communications/workspace/partials/context-panel.blade.php' => 'Workspace context lane; includes directory contact-link panel for #337 without a second inbox',
    'tests/Feature/Communications/DirectoryContactLinkTest.php' => 'Regression: directory link/unlink, unambiguous lookup, claim history idempotency, no conversation_directory_links table',
    // Owner-authorized Core #337 completion (2026-12-02): inbound directory association, display names,
    // person correspondence, and RO warranty Message compose — shared workspace only, no new providers.
    'app/Ark/Operations/Communications/DirectoryConversationNames.php' => 'Batch-loads directory person/org display names for Communications list and thread headlines',
    'app/Ark/Operations/Directory/Correspondence/DirectoryInboundAssociation.php' => 'Auto-links an unambiguous directory endpoint to an inbound phone/email thread; never links ambiguous matches',
    'app/Ark/Operations/Directory/Http/DirectoryLogActivityController.php' => 'Staff log of phone/in-person activity against a directory person or organization on an open RO',
    'app/Ark/Operations/Directory/Http/DirectoryPersonCorrespondenceController.php' => 'Person correspondence view across linked threads without merging them',
    'resources/views/operations/directory/people/correspondence.blade.php' => 'Person-level correspondence list and log-activity affordance',
    'resources/views/operations/repair-orders/partials/repair-order-identity-warranty.blade.php' => 'RO Visit warranty assignment UI with compose/tel/log/correspondence actions into the shared workspace',
    'resources/views/operations/repair-orders/partials/repair-order-warranty-modal.blade.php' => 'Compact RO warranty modal: company/claim/adjuster plus Message/Call/Log/Correspondence into the shared workspace only',
    'app/Ark/Operations/Directory/Acceptance/Seed337WorkspaceAcceptance.php' => 'Synthetic staging/acceptance seed for #337 directory, warranty, deferred, notes, and recorded correspondence — never sends SMS/email',
    'tests/Feature/Communications/DirectoryCommunicationsGapsTest.php' => 'Regression: inbound auto-link, display names, search, RO compose deep link, warranty RO thread isolation',
    // Owner-approved Inbox Phase A (2026-12-19): channel/provider contracts and All/History completeness
    // on the shared workspace. No new production provider, sender, or competing Inbox.
    'app/Ark/Operations/Communications/CommunicationChannelCapabilities.php' => 'Capability flags a registered channel exposes to the shared Inbox',
    'app/Ark/Operations/Communications/CommunicationChannelAdapter.php' => 'Channel identity, capabilities, and availability contract, separate from providers',
    'app/Ark/Operations/Communications/CommunicationProvider.php' => 'Provider identity and configuration contract bound to one channel; no credential store',
    'app/Ark/Operations/Communications/BuiltinCommunicationChannelAdapter.php' => 'Core catalog adapter wrapping existing channel availability without a new sender',
    'app/Ark/Operations/Communications/CallableCommunicationProvider.php' => 'Provider registration helper that reports configuration without storing credentials',
    'app/Ark/Operations/Communications/CommunicationChannelRegistry.php' => 'Discovers registered channels and providers for Inbox filters; conversation identity stays on existing authorities',
    'tests/Feature/Communications/InboxPhaseAFoundationTest.php' => 'Phase A coverage: All/History completeness, unknown identities, and test-only channel plus alternate provider registration',
    // Owner-approved Inbox Phase B (2026-12-19): standalone Inbox email through installation SMTP/sendmail.
    'app/Ark/Operations/Communications/SendNativeConversationEmailReply.php' => 'Standalone Inbox email send through installation SMTP/sendmail; hosted managed mail stays on SaaS signals',
    'app/Ark/Operations/Communications/SendConversationEmailReplyController.php' => 'Workspace POST for standalone Inbox email replies',
    'tests/Feature/Communications/NativeInboxEmailReplyTest.php' => 'Standalone Inbox email send, threading headers, unknown recipients, and idempotency',
    'POST app/communications/conversations/{conversation}/email' => 'Standalone Inbox email reply route for installation SMTP/sendmail',
    'app/Ark/Operations/Communications/RecordInboundConversationEmail.php' => 'Records normalized inbound email onto the canonical conversation without a second Inbox',
    // Owner-authorized communications architecture completion (2026-12-19): one delivery resolver.
    'app/Ark/Operations/Communications/CommunicationsDeliveryResolver.php' => 'Selects the configured provider implementation that actually delivers; channel adapters do not send',
    'app/Ark/Operations/Communications/ConversationEmailReplySender.php' => 'Capability-specific email reply contract used by the selected email provider',
    'app/Ark/Platform/Communications/PlatformOutboundSmsTransport.php' => 'Outbound SMS port for the existing managed platform send path, selected by the delivery resolver',
    'tests/Feature/Communications/CommunicationsProviderDeliveryTest.php' => 'Proves alternate SMS, email, and voice providers through resolution, send or call lifecycle, persistence, and Inbox display',
    'app/Ark/Operations/Messaging/OutboundSmsLifecycle.php' => 'Durable outbound SMS intent, stable idempotency, and unknown-outcome handling',
    'app/Ark/Operations/Communications/InboundEmailRecordResult.php' => 'Inbound email processing outcomes that decide mailbox seen state',
    'app/Ark/Operations/Communications/EmailMessageIdentity.php' => 'Canonical email message identity with historical metadata fallback',
    'tests/Feature/Communications/OutboundSmsLifecycleTest.php' => 'Pending-before-send, stable retry keys, and unknown outcomes that are not resent',
    'app/Ark/Operations/Messaging/OutboundMessengerLifecycle.php' => 'Durable outbound Messenger intent, stable idempotency, and unknown-outcome handling',
    'tests/Feature/Communications/OutboundMessengerLifecycleTest.php' => 'Pending-before-send and unknown Messenger outcomes that are not resent',
    'tests/Feature/Communications/AppointmentEmailConversationTest.php' => 'Appointment confirmation email recorded on the conversation with a stable key',
    // Owner-authorized communications closure (2026-12-20): Core keeps a fail-closed voice port. The Twilio client lives in ARK Shop.
    'app/Ark/Operations/Telephony/VoiceCallApi.php' => 'Provider-neutral outbound voice port; Core places no calls',
    'app/Ark/Operations/Telephony/NotConfiguredVoiceCallApi.php' => 'Fail-closed Core voice port used when no host application binds a provider',
    'docs/communications/evidence/communications-path-classification-2026-12-20.md' => 'Classification of remaining communications paths and intentional Inbox exceptions (docs only)',
];

$namespaces = array_map(
    fn (string $dir): string => 'App\\'.str_replace('/', '\\', substr($dir, 4)).'\\',
    CODE_DIRS,
);

$violations = [];
$add = function (string $kind, string $subject) use (&$violations): void {
    $violations[$kind.': '.$subject] = true;
};
$files = function (string $dir, array $extensions) use ($root): iterable {
    if (! is_dir($root.'/'.$dir)) {
        return;
    }
    $iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root.'/'.$dir, FilesystemIterator::SKIP_DOTS));
    foreach ($iterator as $file) {
        $name = $file->getFilename();
        if (str_contains($file->getPathname(), '/bootstrap/cache/')) {
            continue;
        }
        foreach ($extensions as $extension) {
            if (str_ends_with($name, $extension)) {
                yield substr($file->getPathname(), strlen($root) + 1) => (string) file_get_contents($file->getPathname());
                break;
            }
        }
    }
};
$inCodeDir = function (string $path): bool {
    foreach (CODE_DIRS as $dir) {
        if (str_starts_with($path, $dir.'/')) {
            return true;
        }
    }

    return false;
};
$references = function (string $contents) use ($namespaces): bool {
    foreach ($namespaces as $namespace) {
        if (str_contains($contents, $namespace)) {
            return true;
        }
    }

    return false;
};

foreach (['app', 'routes', 'database', 'bootstrap', 'config'] as $dir) {
    foreach ($files($dir, ['.php']) as $path => $contents) {
        if ($inCodeDir($path)) {
            $add('code', $path);
        } elseif ($references($contents)) {
            $add('reference', $path);
        }
        if (preg_match('/Mail::(to|send|raw|queue|later)\(|extends\s+Mailable\b|new\s+MailMessage\b|function\s+toMail\(/', $contents)) {
            $add('mail', $path);
        }
    }
}
foreach ($files('tests', ['.php']) as $path => $contents) {
    if ($path === 'tests/Feature/Architecture/CommunicationsBoundaryTest.php') {
        continue;
    }
    if ($references($contents) || preg_match('#webhooks/communications|webhooks\.communications\.|operations\.communications\.#', $contents)) {
        $add('test', $path);
    }
}
foreach (['app', 'routes', 'config', 'resources', 'bootstrap'] as $dir) {
    foreach ($files($dir, ['.php', '.js', '.ts', '.vue']) as $path => $contents) {
        foreach (TEXT as $needle) {
            if (str_contains($contents, $needle)) {
                $add('text', $path.' contains '.$needle);
            }
        }
    }
}
foreach ($files('resources', ['.blade.php']) as $path => $contents) {
    if ($references($contents)) {
        $add('reference', $path);
    }
}
foreach ($files('app', ['.php']) as $path => $contents) {
    if ($inCodeDir($path)) {
        continue;
    }
    if (preg_match(CLASS_NAME, basename($path))) {
        $add('name', $path);
    }
    if (preg_match(COLUMNS, $contents)) {
        $add('setting', $path);
    }
}
foreach (['app', 'resources', 'database/migrations'] as $dir) {
    foreach ($files($dir, ['.php', '.js']) as $path => $contents) {
        if (! $inCodeDir($path) && preg_match(LINK, $contents)) {
            $add('link', $path);
        }
    }
}
foreach (['resources/views/operations/learn', 'resources/views/install', 'app/Ark/Operations/Learn/Catalog'] as $dir) {
    foreach ($files($dir, ['.blade.php', '.php']) as $path => $contents) {
        if (preg_match(TRAINING, str_ends_with($path, '.blade.php') ? strip_tags($contents) : $contents)) {
            $add('doc', $path);
        }
    }
}
foreach (['app', 'routes', 'config', 'database', 'bootstrap', 'resources', 'tests'] as $dir) {
    foreach ($files($dir, ['.php', '.js', '.ts', '.vue', '.css']) as $path => $contents) {
        if ($inCodeDir($path) || isset(ALLOWED[$path]) || $path === 'tests/Feature/Architecture/CommunicationsBoundaryTest.php') {
            continue;
        }
        if (preg_match(TERMS, $contents) || ($dir !== 'tests' && preg_match(IDENTIFIERS, $contents))) {
            $add($dir === 'tests' ? 'test' : 'term', $path);
        }
    }
}
foreach ($files('database/migrations', ['.php']) as $path => $contents) {
    preg_match_all("/Schema::(?:table|create)\\(\\s*'([a-z0-9_]+)'/", $contents, $altered);
    $touchesTable = array_filter($altered[1], fn (string $table): bool => (bool) preg_match(TABLES, $table));
    if ($touchesTable !== [] || preg_match(COLUMNS, $contents)) {
        $add('migration', $path);
    }
}
foreach ($files('resources', ['.blade.php', '.js', '.ts', '.vue', '.css']) as $path => $contents) {
    $relative = substr($path, strlen('resources/'));
    if (preg_match(VIEW_PATH, $relative) || str_contains($contents, "route('operations.communications.")) {
        $add('screen', $path);
    }
}
foreach ($files('app', ['.php']) as $path => $contents) {
    if (preg_match('/implements\s+[^{]*\bShouldQueue\b/', $contents) && ($inCodeDir($path) || $references($contents))) {
        $add('job', $path);
    }
    if (str_contains($contents, 'Illuminate\\Console\\Scheduling\\Schedule')) {
        preg_match_all("/'([a-z0-9-]+:[a-z0-9:-]+)'/", $contents, $matches);
        foreach (array_unique($matches[1]) as $command) {
            if (preg_match(SCHEDULED, $command)) {
                $add('schedule', $command.' in '.$path);
            }
        }
    }
}
foreach (CONFIGS as $config) {
    if (is_file($root.'/config/'.$config)) {
        $add('config', 'config/'.$config);
    }
}
foreach ($files('database/migrations', ['.php']) as $path => $contents) {
    preg_match_all("/Schema::create\\(\\s*'([a-z0-9_]+)'/", $contents, $matches);
    foreach ($matches[1] as $table) {
        if (preg_match(TABLES, $table)) {
            $add('table', $table);
        }
    }
}
if (isset($options['tables'])) {
    $tables = json_decode((string) @file_get_contents((string) $options['tables']), true);
    if (! is_array($tables) || $tables === []) {
        fwrite(STDERR, "The table list is empty or not JSON.\n");
        exit(2);
    }
    foreach ($tables as $table) {
        $table = substr(strrchr('.'.(string) $table, '.'), 1);
        if (preg_match(TABLES, $table)) {
            $add('table', $table);
        }
    }
}
foreach ($files('docs', ['.md']) as $path => $contents) {
    if (preg_match(VIEW_PATH, substr($path, strlen('docs/')))) {
        $add('doc', $path);
    }
}
foreach (['config/ark-permissions.php', 'app/Ark/Runtime/Authorization/ArkCapability.php'] as $file) {
    if (is_file($root.'/'.$file)) {
        preg_match_all(PERMISSION, (string) file_get_contents($root.'/'.$file), $matches);
        foreach (array_unique($matches[1]) as $permission) {
            $add('permission', $permission);
        }
    }
}
foreach ($files('database/seeders', ['.php']) as $path => $contents) {
    preg_match_all(PERMISSION, $contents, $matches);
    foreach (array_unique($matches[1]) as $permission) {
        $add('permission', $permission);
    }
}
if (is_file($root.'/routes/channels.php')) {
    preg_match_all("/Broadcast::channel\\(\\s*'([^']+)'/", (string) file_get_contents($root.'/routes/channels.php'), $matches);
    foreach ($matches[1] as $channel) {
        if (preg_match(CHANNEL, $channel)) {
            $add('channel', $channel);
        }
    }
}
foreach ($routes as $route) {
    $uri = (string) ($route['uri'] ?? '');
    $name = (string) ($route['name'] ?? '');
    if (preg_match(ROUTE_URI, $uri) || ($name !== '' && preg_match(ROUTE_NAME, $name))) {
        $add('route', str_replace('|HEAD', '', (string) ($route['method'] ?? '')).' '.$uri);
        $class = explode('@', (string) ($route['action'] ?? ''))[0];
        $handler = str_starts_with($class, 'App\\') ? 'app/'.str_replace('\\', '/', substr($class, 4)).'.php' : '';
        if ($handler !== '' && is_file($root.'/'.$handler) && ! $inCodeDir($handler)) {
            $add('handler', $handler);
        }
    }
}
foreach (['composer.json' => ['require', 'require-dev'], 'package.json' => ['dependencies', 'devDependencies']] as $manifest => $sections) {
    $data = is_file($root.'/'.$manifest) ? json_decode((string) file_get_contents($root.'/'.$manifest), true) : null;
    foreach ($sections as $section) {
        foreach (array_keys(is_array($data[$section] ?? null) ? $data[$section] : []) as $package) {
            if (preg_match(PACKAGES, (string) $package)) {
                $add('package', $manifest.' '.$package);
            }
        }
    }
}

// The workspace exception covers exactly its listed files (or route / permission / table subjects); a missing file entry is stale and fails.
foreach (array_keys(WORKSPACE_EXCEPTION) as $path) {
    if (preg_match('/^(GET|POST|PUT|PATCH|DELETE|OPTIONS)(\|[A-Z]+)* /', $path) === 1) {
        continue;
    }
    // Non-path subjects (permissions, table names) are not files.
    if (! str_contains($path, '/')) {
        continue;
    }
    if ($root === dirname(__DIR__) && ! is_file($root.'/'.$path)) {
        fwrite(STDERR, "WORKSPACE_EXCEPTION lists {$path}, which does not exist. Remove the entry.\n");
        exit(1);
    }
}
$violations = array_filter(
    $violations,
    function (string $key): bool {
        $subject = substr($key, strpos($key, ': ') + 2);

        return ! isset(WORKSPACE_EXCEPTION[$subject]) && ! isset(ALLOWED[$subject]);
    },
    ARRAY_FILTER_USE_KEY,
);
$found = array_keys($violations);
sort($found);

if (isset($options['write-baseline'])) {
    $exists = is_file($baselinePath);
    $previous = $exists ? (json_decode((string) file_get_contents($baselinePath), true)['violations'] ?? []) : [];
    $added = array_values(array_diff($found, $previous));
    if ($exists && $added !== []) {
        fwrite(STDERR, "Refusing to grow the baseline. New violations:\n- ".implode("\n- ", $added)."\n");
        exit(1);
    }
    file_put_contents($baselinePath, json_encode([
        'policy' => 'docs/PRODUCT_BOUNDARY.md',
        'note' => 'Communications code still being moved to ARK Shop. Entries may only be removed. The extraction ends with this list empty.',
        'violations' => $found,
    ], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES)."\n");
    fwrite(STDOUT, 'Baseline written: '.count($found)." entries.\n");
    exit(0);
}

if (! is_file($baselinePath)) {
    fwrite(STDERR, "The communications baseline is missing: {$baselinePath}.\n");
    exit(2);
}
$baseline = json_decode((string) file_get_contents($baselinePath), true)['violations'] ?? null;
if (! is_array($baseline)) {
    fwrite(STDERR, "The communications baseline is not valid JSON.\n");
    exit(2);
}

$grown = [];
if (isset($options['previous-baseline'])) {
    $previous = json_decode((string) @file_get_contents((string) $options['previous-baseline']), true)['violations'] ?? null;
    if (! is_array($previous)) {
        fwrite(STDERR, "The previous baseline is missing or not valid JSON.\n");
        exit(2);
    }
    $grown = array_values(array_diff($baseline, $previous));
}

$new = array_values(array_diff($found, $baseline));
$stale = array_values(array_diff($baseline, $found));
$byKind = [];
foreach ($found as $entry) {
    $kind = strstr($entry, ':', true);
    $byKind[$kind] = ($byKind[$kind] ?? 0) + 1;
}
ksort($byKind);
$summary = implode(', ', array_map(fn ($kind, $count) => "{$kind} {$count}", array_keys($byKind), $byKind));
fwrite(STDOUT, 'Communications still in Core: '.count($found).($summary === '' ? '' : " ({$summary})").".\n");

if ($new !== []) {
    fwrite(STDERR, "New communications code in Core. It belongs in ARK Shop (docs/PRODUCT_BOUNDARY.md):\n- ".implode("\n- ", $new)."\n");
}
if ($stale !== []) {
    fwrite(STDERR, "These baseline entries no longer occur. Remove them with --write-baseline:\n- ".implode("\n- ", $stale)."\n");
}
if ($grown !== []) {
    fwrite(STDERR, "The baseline gained entries the target branch does not have. It may only shrink:\n- ".implode("\n- ", $grown)."\n");
}
exit($new === [] && $stale === [] && $grown === [] ? 0 : 1);

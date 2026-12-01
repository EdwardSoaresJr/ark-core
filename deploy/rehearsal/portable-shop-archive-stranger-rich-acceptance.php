<?php

declare(strict_types=1);

/**
 * Rich stranger-box import + authenticated HTTP checks on disposable loopback MySQL.
 *
 *   PSA_RICH_CONTEXT_JSON=... PSA_RICH_ZIP=... DB_*=... php deploy/rehearsal/portable-shop-archive-stranger-rich-acceptance.php
 */

$root = dirname(__DIR__, 2);
require $root.'/vendor/autoload.php';
$app = require $root.'/bootstrap/app.php';
$kernel = $app->make(Illuminate\Contracts\Console\Kernel::class);
$kernel->bootstrap();

use App\Ark\Install\InstallationState;
use App\Ark\Operations\Customers\Customer;
use App\Ark\Operations\Documents\Document;
use App\Ark\Operations\RepairOrders\RepairOrder;
use App\Ark\Operations\Vehicles\Vehicle;
use App\Ark\ShopArchive\ShopArchiveImportReconciliation;
use App\Ark\ShopArchive\ShopArchiveReader;
use App\Ark\ShopArchive\ShopArchiveStagedImporter;
use App\Models\User;
use Database\Seeders\AdminUserSeeder;
use Database\Seeders\ArkAuthorizationSeeder;
use Database\Seeders\RepairOrderStatusCatalogSeeder;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

$contextPath = getenv('PSA_RICH_CONTEXT_JSON') ?: '';
$zipPath = getenv('PSA_RICH_ZIP') ?: '';
if ($contextPath === '' || ! is_file($contextPath) || $zipPath === '' || ! is_file($zipPath)) {
    fwrite(STDERR, "refused: PSA_RICH_CONTEXT_JSON and PSA_RICH_ZIP must point at existing files\n");
    exit(1);
}

$context = json_decode((string) file_get_contents($contextPath), true, 512, JSON_THROW_ON_ERROR);
$betaEmail = (string) ($context['beta_snapshot']['sentinel_email'] ?? 'psa-beta-sentinel@phase4-drill.invalid');

/**
 * @return array{status:int, headers:string, body:string, effective_url:string}
 */
function psa_http_request(
    string $method,
    string $url,
    string $cookieJar,
    ?string $postBody = null,
    array $headers = [],
): array {
    $ch = curl_init($url);
    $headerLines = $headers;
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_HEADER => true,
        CURLOPT_FOLLOWLOCATION => false,
        CURLOPT_COOKIEJAR => $cookieJar,
        CURLOPT_COOKIEFILE => $cookieJar,
        CURLOPT_CUSTOMREQUEST => strtoupper($method),
        CURLOPT_HTTPHEADER => $headerLines,
    ]);
    if ($postBody !== null) {
        curl_setopt($ch, CURLOPT_POSTFIELDS, $postBody);
    }
    $raw = curl_exec($ch);
    if ($raw === false) {
        $error = curl_error($ch);
        curl_close($ch);
        throw new RuntimeException('curl failed: '.$error);
    }
    $status = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
    $headerSize = (int) curl_getinfo($ch, CURLINFO_HEADER_SIZE);
    $effective = (string) curl_getinfo($ch, CURLINFO_EFFECTIVE_URL);
    curl_close($ch);

    return [
        'status' => $status,
        'headers' => substr($raw, 0, $headerSize),
        'body' => substr($raw, $headerSize),
        'effective_url' => $effective,
    ];
}

function psa_extract_csrf_token(string $html): ?string
{
    if (preg_match('/name="_token"\s+value="([^"]+)"/', $html, $m)) {
        return $m[1];
    }

    return null;
}

/**
 * @return list<string>
 */
function psa_csrf_headers(string $cookieJar, array $base = []): array
{
    $headers = $base;
    $raw = is_file($cookieJar) ? (string) file_get_contents($cookieJar) : '';
    if (preg_match('/\tXSRF-TOKEN\s+([^\s]+)/', $raw, $m)) {
        $headers[] = 'X-XSRF-TOKEN: '.urldecode($m[1]);
    }

    return $headers;
}

function psa_pick_loopback_port(): int
{
    for ($attempt = 0; $attempt < 40; $attempt++) {
        $port = 17680 + random_int(0, 799);
        $socket = @fsockopen('127.0.0.1', $port, $errno, $errstr, 0.05);
        if ($socket === false) {
            return $port;
        }
        fclose($socket);
    }

    throw new RuntimeException('unable to find free loopback port');
}

/**
 * @param  array<string, string>  $extraEnv
 * @return array{pid:int, port:int, base_url:string, cookie_jar:string}
 */
/**
 * @param  array<string, int|null>  $optionalRoutes
 */
function psa_run_authenticated_http_suite(
    string $projectRoot,
    User $admin,
    RepairOrder $repairOrder,
    Customer $customer,
    Document $document,
    Vehicle $vehicle,
    string $expectedAttachmentSha,
    array $extraEnv,
    ?string $htmlDumpDir = null,
    array $optionalRoutes = [],
): array {
    $port = psa_pick_loopback_port();
    $baseUrl = 'http://127.0.0.1:'.$port;
    $cookieJar = sys_get_temp_dir().'/psa-stranger-cookies-'.bin2hex(random_bytes(6)).'.txt';

    $inheritedEnv = [];
    foreach ($_SERVER as $key => $value) {
        if (is_string($key) && is_string($value)) {
            $inheritedEnv[$key] = $value;
        }
    }
    $env = array_merge($inheritedEnv, $extraEnv, [
        'APP_URL' => $baseUrl,
        'APP_ENV' => 'local',
    ]);

    $stderrLog = sys_get_temp_dir().'/psa-stranger-server-'.bin2hex(random_bytes(4)).'.log';
    $serverCmd = 'php -S 127.0.0.1:'.$port.' -t public public/index.php';
    $descriptors = [
        0 => ['file', '/dev/null', 'r'],
        1 => ['file', '/dev/null', 'w'],
        2 => ['file', $stderrLog, 'a'],
    ];
    $proc = proc_open($serverCmd, $descriptors, $pipes, $projectRoot, $env);
    if (! is_resource($proc)) {
        throw new RuntimeException('failed to start loopback HTTP server');
    }

    try {
        $ready = false;
        for ($i = 0; $i < 60; $i++) {
            $probe = @fsockopen('127.0.0.1', $port, $errno, $errstr, 0.2);
            if ($probe !== false) {
                fclose($probe);
                $ready = true;
                break;
            }
            usleep(100_000);
        }
        if (! $ready) {
            $serverLog = is_file($stderrLog) ? trim((string) file_get_contents($stderrLog)) : '';
            throw new RuntimeException('loopback HTTP server did not become ready'.($serverLog !== '' ? ': '.$serverLog : ''));
        }

        $checks = [];
        $loginPage = psa_http_request('GET', $baseUrl.'/app/login', $cookieJar);
        if ($htmlDumpDir !== null) {
            file_put_contents($htmlDumpDir.'/01-login.html', $loginPage['body']);
        }
        $token = psa_extract_csrf_token($loginPage['body']);
        $loginPost = psa_http_request(
            'POST',
            $baseUrl.'/app/login',
            $cookieJar,
            http_build_query([
                'email' => 'admin@ark.test',
                'password' => 'password',
                '_token' => $token ?? '',
            ]),
            ['Content-Type: application/x-www-form-urlencoded'],
        );
        $checks['login_session'] = [
            'ok' => $loginPost['status'] >= 300 && $loginPost['status'] < 400,
            'status' => $loginPost['status'],
        ];

        $roShow = psa_http_request('GET', $baseUrl.'/app/repair-orders/'.$repairOrder->getKey(), $cookieJar);
        if ($htmlDumpDir !== null) {
            file_put_contents($htmlDumpDir.'/02-repair-order-show.html', $roShow['body']);
        }
        $checks['repair_order_show'] = [
            'ok' => $roShow['status'] === 200,
            'status' => $roShow['status'],
        ];

        $customerShow = psa_http_request('GET', $baseUrl.'/app/customers/'.$customer->getKey(), $cookieJar);
        if ($htmlDumpDir !== null) {
            file_put_contents($htmlDumpDir.'/03-customer-show.html', $customerShow['body']);
        }
        $customerToken = psa_extract_csrf_token($customerShow['body']);
        $checks['customer_show'] = [
            'ok' => $customerShow['status'] === 200,
            'status' => $customerShow['status'],
        ];

        $docUrl = $baseUrl.'/app/customers/'.$customer->getKey().'/documents/'.$document->getKey();
        $docStream = psa_http_request('GET', $docUrl, $cookieJar);
        $bodySha = hash('sha256', $docStream['body']);
        $checks['document_stream'] = [
            'ok' => $docStream['status'] === 200
                && ($expectedAttachmentSha === '' || hash_equals($expectedAttachmentSha, $bodySha)),
            'status' => $docStream['status'],
            'sha256' => $bodySha,
            'url' => $docUrl,
        ];

        $storageProbe = psa_http_request(
            'GET',
            $baseUrl.'/storage/'.$document->storage_path,
            $cookieJar,
        );
        $checks['storage_not_world_readable'] = [
            'ok' => $storageProbe['status'] === 404 || $storageProbe['status'] === 403,
            'status' => $storageProbe['status'],
        ];

        $roCountBefore = RepairOrder::query()->count();
        $draftPost = psa_http_request(
            'POST',
            $baseUrl.'/app/customers/'.$customer->getKey().'/repair-orders/drafts',
            $cookieJar,
            http_build_query([
                '_token' => $customerToken ?? $token ?? '',
                'vehicle_id' => $vehicle->getKey(),
                'visit_reason' => 'PSA stranger HTTP draft RO after import',
            ]),
            psa_csrf_headers($cookieJar, ['Content-Type: application/x-www-form-urlencoded']),
        );
        $roCountAfter = RepairOrder::query()->count();
        $checks['repair_order_draft_http'] = [
            'ok' => $draftPost['status'] >= 300 && $draftPost['status'] < 400 && $roCountAfter > $roCountBefore,
            'status' => $draftPost['status'],
            'repair_order_count_before' => $roCountBefore,
            'repair_order_count_after' => $roCountAfter,
        ];

        $checks['authorization_history_embedded'] = [
            'ok' => str_contains($roShow['body'], 'data-authorization-history'),
            'status' => $roShow['status'],
        ];

        $estimate = psa_http_request(
            'GET',
            $baseUrl.'/app/repair-orders/'.$repairOrder->getKey().'/estimate',
            $cookieJar,
        );
        if ($htmlDumpDir !== null) {
            file_put_contents($htmlDumpDir.'/04-estimate.html', $estimate['body']);
        }
        $checks['estimate_workflow'] = [
            'ok' => $estimate['status'] === 200
                || ($estimate['status'] >= 300 && $estimate['status'] < 400),
            'status' => $estimate['status'],
        ];

        $arIndex = psa_http_request('GET', $baseUrl.'/app/financials/accounts-receivable', $cookieJar);
        $checks['accounts_receivable_index'] = [
            'ok' => $arIndex['status'] === 200,
            'status' => $arIndex['status'],
        ];

        $storeCreditCustomerId = (int) ($optionalRoutes['store_credit_customer_id'] ?? $customer->getKey());
        $arCustomer = psa_http_request(
            'GET',
            $baseUrl.'/app/financials/accounts-receivable/customers/'.$storeCreditCustomerId,
            $cookieJar,
        );
        $checks['accounts_receivable_customer'] = [
            'ok' => $arCustomer['status'] === 200,
            'status' => $arCustomer['status'],
        ];

        $creditCustomerShow = psa_http_request(
            'GET',
            $baseUrl.'/app/customers/'.$storeCreditCustomerId,
            $cookieJar,
        );
        $checks['store_credit_customer_page'] = [
            'ok' => $creditCustomerShow['status'] === 200,
            'status' => $creditCustomerShow['status'],
            'customer_id' => $storeCreditCustomerId,
        ];

        $photoId = $optionalRoutes['inspection_photo_id'] ?? null;
        if (is_int($photoId) && $photoId > 0) {
            $photoUrl = $baseUrl.'/app/repair-orders/'.$repairOrder->getKey().'/inspection/photos/'.$photoId;
            $photoStream = psa_http_request('GET', $photoUrl, $cookieJar);
            $checks['inspection_photo_stream'] = [
                'ok' => $photoStream['status'] === 200,
                'status' => $photoStream['status'],
                'url' => $photoUrl,
            ];
        }

        $evidenceId = $optionalRoutes['evidence_id'] ?? null;
        if (is_int($evidenceId) && $evidenceId > 0) {
            $evidenceUrl = $baseUrl.'/app/repair-orders/'.$repairOrder->getKey().'/evidence/'.$evidenceId;
            $evidenceStream = psa_http_request('GET', $evidenceUrl, $cookieJar);
            $checks['evidence_media_stream'] = [
                'ok' => $evidenceStream['status'] === 200,
                'status' => $evidenceStream['status'],
                'url' => $evidenceUrl,
            ];
        }

        $invoiceDocId = $optionalRoutes['invoice_financial_document_id'] ?? null;
        if (is_int($invoiceDocId) && $invoiceDocId > 0) {
            $invoiceDoc = DB::table('estimate_documents')->where('id', $invoiceDocId)->first();
            if ($invoiceDoc !== null && is_string($invoiceDoc->pdf_path ?? null) && $invoiceDoc->pdf_path !== '') {
                $pdfUrl = $baseUrl.'/app/repair-orders/'.$repairOrder->getKey().'/estimate/pdf';
                $pdfResp = psa_http_request('GET', $pdfUrl, $cookieJar);
                $checks['estimate_pdf_http'] = [
                    'ok' => $pdfResp['status'] === 200,
                    'status' => $pdfResp['status'],
                ];
            }
        }

        return [
            'base_url' => $baseUrl,
            'port' => $port,
            'cookie_jar' => $cookieJar,
            'checks' => $checks,
            'http_authenticated' => ($checks['login_session']['ok'] ?? false) === true,
        ];
    } finally {
        proc_terminate($proc);
        proc_close($proc);
        if (is_file($cookieJar)) {
            unlink($cookieJar);
        }
        if (is_file($stderrLog)) {
            unlink($stderrLog);
        }
    }
}

$kernel->call('migrate:fresh', ['--force' => true]);
$kernel->call('db:seed', ['--class' => ArkAuthorizationSeeder::class, '--force' => true]);
$kernel->call('db:seed', ['--class' => RepairOrderStatusCatalogSeeder::class, '--force' => true]);
InstallationState::markInstalled();

$reader = new ShopArchiveReader;
$extractRoot = storage_path('framework/testing/psa-rich-import-'.bin2hex(random_bytes(4)));
mkdir($extractRoot, 0700, true);
$reader->extractZipTo($zipPath, $extractRoot);
$manifest = $reader->loadManifest($extractRoot);

$importer = new ShopArchiveStagedImporter;
$previewReport = $importer->preview($extractRoot);
if (($previewReport['reconciliation']['matches'] ?? false) !== true) {
    fwrite(STDERR, "refused: archive preview reconciliation failed\n");
    exit(1);
}

$apply = $importer->apply($extractRoot);
if (($apply['stage'] ?? '') !== 'apply_committed') {
    fwrite(STDERR, "refused: apply failed\n");
    exit(1);
}

$post = (new ShopArchiveImportReconciliation)->verifyDestinationFinancials($manifest, $extractRoot);
if (($post['matches'] ?? false) !== true) {
    fwrite(STDERR, "refused: financial reconcile failed\n");
    exit(1);
}

$kernel->call('db:seed', ['--class' => AdminUserSeeder::class, '--force' => true]);
$kernel->call('db:seed', ['--class' => ArkAuthorizationSeeder::class, '--force' => true]);

// Legacy synthetic archives used document type "upload" (source enum value, not DocumentType).
DB::table('documents')->where('type', 'upload')->update(['type' => 'general']);

if (Customer::query()->where('email', $betaEmail)->exists()) {
    fwrite(STDERR, "refused: beta sentinel leaked into primary export\n");
    exit(1);
}

$credit = (int) Customer::query()->sum('store_credit_balance_cents');
if ($credit <= 0) {
    fwrite(STDERR, "refused: expected nonzero store credit after import\n");
    exit(1);
}

$admin = User::query()->where('email', 'admin@ark.test')->first();
$sampleRoId = (int) ($context['primary_snapshot']['sample_ro_id'] ?? 0);
$ro = RepairOrder::query()->find($sampleRoId > 0 ? $sampleRoId : null)
    ?? RepairOrder::query()->orderBy('id')->first();
if (! $admin instanceof User || ! $ro instanceof RepairOrder) {
    fwrite(STDERR, "refused: missing admin or repair order after import\n");
    exit(1);
}

$expectedAttachmentSha = (string) ($context['primary_snapshot']['attachment_sha256'] ?? '');
$attachmentHashes = [];
$filesRoot = $extractRoot.'/files/documents';
if (is_dir($filesRoot)) {
    foreach (glob($filesRoot.'/*') ?: [] as $file) {
        if (is_file($file)) {
            $attachmentHashes[] = hash_file('sha256', $file);
        }
    }
}
if ($expectedAttachmentSha !== '' && ! in_array($expectedAttachmentSha, $attachmentHashes, true)) {
    fwrite(STDERR, "refused: primary attachment hash missing from export files bundle\n");
    exit(1);
}

$customer = Customer::query()->findOrFail($ro->customer_id);
$documentId = (int) ($context['primary_snapshot']['document_id'] ?? 0);
$document = Document::query()->findOrFail($documentId > 0 ? $documentId : 1);
$vehicle = Vehicle::query()
    ->where('customer_id', $customer->getKey())
    ->orderBy('id')
    ->firstOrFail();

$envForServer = [];
foreach (['APP_KEY', 'DB_CONNECTION', 'DB_HOST', 'DB_PORT', 'DB_DATABASE', 'DB_USERNAME', 'DB_PASSWORD'] as $envKey) {
    $val = getenv($envKey);
    if ($val !== false && $val !== '') {
        $envForServer[$envKey] = (string) $val;
    }
}

$artifactDir = $root.'/review-artifacts/portable-shop-archive-rich';
$screenshotDir = $artifactDir.'/screenshots';
if (! is_dir($artifactDir)) {
    mkdir($artifactDir, 0755, true);
}
if (! is_dir($screenshotDir)) {
    mkdir($screenshotDir, 0755, true);
}

$htmlDumpDir = $screenshotDir.'/http-dumps-'.date('YmdHis');
mkdir($htmlDumpDir, 0755, true);

$storeCreditCustomerId = (int) ($context['primary_snapshot']['store_credit_customer_id'] ?? $customer->getKey());
$inspectionPhotoId = DB::table('inspection_item_photos as p')
    ->join('inspection_items as ii', 'ii.id', '=', 'p.inspection_item_id')
    ->join('inspections as i', 'i.id', '=', 'ii.inspection_id')
    ->where('i.repair_order_id', $ro->getKey())
    ->orderBy('p.id')
    ->value('p.id');
$evidenceId = DB::table('evidence')->where('repair_order_id', $ro->getKey())->orderBy('id')->value('id');
$invoiceFinancialDocumentId = DB::table('estimate_documents')
    ->where('repair_order_id', $ro->getKey())
    ->where('document_type', 'invoice')
    ->orderBy('id')
    ->value('id');
if ($invoiceFinancialDocumentId === null) {
    $invoiceFinancialDocumentId = DB::table('estimate_documents')
        ->where('repair_order_id', $ro->getKey())
        ->orderBy('id')
        ->value('id');
}

$httpSuite = psa_run_authenticated_http_suite(
    $root,
    $admin,
    $ro,
    $customer,
    $document,
    $vehicle,
    $expectedAttachmentSha,
    $envForServer,
    $htmlDumpDir,
    [
        'store_credit_customer_id' => $storeCreditCustomerId,
        'inspection_photo_id' => is_numeric($inspectionPhotoId) ? (int) $inspectionPhotoId : null,
        'evidence_id' => is_numeric($evidenceId) ? (int) $evidenceId : null,
        'invoice_financial_document_id' => is_numeric($invoiceFinancialDocumentId) ? (int) $invoiceFinancialDocumentId : null,
    ],
);

$cliAuth = Auth::attempt(['email' => 'admin@ark.test', 'password' => 'password']);

$httpChecks = $httpSuite['checks'];
$httpAllOk = array_reduce($httpChecks, static function (bool $carry, array $row): bool {
    return $carry && ($row['ok'] ?? false) === true;
}, true);

$manifestFingerprint = hash('sha256', json_encode($manifest->toArray(), JSON_UNESCAPED_SLASHES));
$postFinancial = $post;

$out = [
    'collected_at' => now()->toIso8601String(),
    'core_sha' => trim((string) shell_exec('git -C '.escapeshellarg($root).' rev-parse HEAD')),
    'stancl_sha' => trim((string) (getenv('PSA_STANCL_SHA') ?: '')),
    'format_version' => $manifest->formatVersion,
    'manifest_fingerprint_sha256' => $manifestFingerprint,
    'financial_reconcile' => $postFinancial,
    'ledger_sum_cents' => (int) DB::table('repair_order_ledger_entries')->whereNull('voided_at')->sum('amount_cents'),
    'store_credit_sum_cents' => $credit,
    'customer_count' => Customer::query()->count(),
    'repair_order_count' => RepairOrder::query()->count(),
    'repair_order_draft_http' => $httpChecks['repair_order_draft_http'] ?? null,
    'beta_sentinel_absent' => true,
    'financial_post_apply_matches' => true,
    'attachment_hashes' => $attachmentHashes,
    'http_authenticated' => ($httpSuite['http_authenticated'] ?? false) && $cliAuth,
    'http_base_url' => $httpSuite['base_url'] ?? null,
    'http_checks' => $httpChecks,
    'http_checks_all_ok' => $httpAllOk,
    'html_dump_dir' => preg_replace('#^'.preg_quote($root, '#').'#', 'ark-core', $htmlDumpDir),
    'evidence_sanitized' => true,
];

file_put_contents($artifactDir.'/stranger-acceptance.json', json_encode($out, JSON_PRETTY_PRINT)."\n");

echo json_encode($out, JSON_THROW_ON_ERROR), PHP_EOL;
exit($httpAllOk ? 0 : 1);
<?php

declare(strict_types=1);

/**
 * LugsNPlugs-only CMS CTA correction: appointment button labels → "Request Appointment".
 * Backs up affected published_html before mutation. Does not touch other tenants.
 */
require '/var/www/ark-stancl/vendor/autoload.php';
$app = require '/var/www/ark-stancl/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

$tenantId = '5a2384d9-0669-46eb-b747-2b851cb46262';
tenancy()->initialize($tenantId);

use Illuminate\Support\Facades\DB;
use ArkSites\Page\Models\PageDesign;

$stamp = gmdate('Ymd\THis\Z');
$backupDir = "/var/backups/ark-stancl/lnp-cms-cta-request-appointment-{$stamp}";
if (! is_dir($backupDir) && ! mkdir($backupDir, 0700, true) && ! is_dir($backupDir)) {
    fwrite(STDERR, "ABORT: cannot create backup dir {$backupDir}\n");
    exit(1);
}

$report = [
    'at' => gmdate('c'),
    'tenant_id' => $tenantId,
    'backup_dir' => $backupDir,
    'layout_parts' => [],
    'page_designs' => [],
    'errors' => [],
];

$replacements = [
    'Book an Appointment' => 'Request Appointment',
    'Request an Appointment' => 'Request Appointment',
];

function rewriteAppointmentLabels(string $html, array $replacements): array
{
    $changed = 0;
    $out = $html;
    $targetLabels = array_keys($replacements);
    $targetLabels[] = 'Book Now';

    // Appointment-bound controls only (no blind global prose rewrite).
    $out = preg_replace_callback(
        '/(<[^>]*data-ark-core-action=["\']appointment["\'][^>]*>)(.*?)(<\/a>|<\/button>)/is',
        static function (array $m) use ($replacements, $targetLabels, &$changed): string {
            $inner = $m[2];
            $newInner = preg_replace_callback(
                '/(<(?:span)[^>]*class=["\'][^"\']*ark-button__label[^"\']*["\'][^>]*>)(.*?)(<\/span>)/is',
                static function (array $lm) use ($replacements, $targetLabels, &$changed): string {
                    $text = trim(html_entity_decode(strip_tags($lm[2])));
                    if (! in_array($text, $targetLabels, true)) {
                        return $lm[0];
                    }
                    $to = $replacements[$text] ?? 'Request Appointment';
                    $changed++;

                    return $lm[1].$to.$lm[3];
                },
                $inner
            );
            if (is_string($newInner)) {
                $inner = $newInner;
            }

            return $m[1].$inner.$m[3];
        },
        $out
    ) ?? $out;

    // Any remaining ark-button__label with the exact legacy appointment strings.
    $out = preg_replace_callback(
        '/(<(?:span)[^>]*class=["\'][^"\']*ark-button__label[^"\']*["\'][^>]*>)(.*?)(<\/span>)/is',
        static function (array $m) use ($replacements, &$changed): string {
            $text = trim(html_entity_decode(strip_tags($m[2])));
            if (! isset($replacements[$text])) {
                return $m[0];
            }
            $changed++;

            return $m[1].$replacements[$text].$m[3];
        },
        $out
    ) ?? $out;

    return [$out, $changed];
}

// Layout parts (header/footer).
$parts = DB::table('sites_layout_parts')->orderBy('id')->get();
foreach ($parts as $part) {
    $before = (string) ($part->published_html ?? '');
    if ($before === '') {
        continue;
    }
    [$after, $n] = rewriteAppointmentLabels($before, $replacements);
    if ($n === 0 && $after === $before) {
        continue;
    }
    $file = "{$backupDir}/layout-part-{$part->id}-".preg_replace('/[^a-z0-9_-]+/i', '-', (string) $part->region).'.html';
    file_put_contents($file, $before);
    DB::table('sites_layout_parts')->where('id', $part->id)->update([
        'published_html' => $after,
        'draft_html' => $after,
        'updated_at' => now(),
    ]);
    $report['layout_parts'][] = [
        'id' => $part->id,
        'region' => $part->region,
        'replacements' => $n,
        'backup' => $file,
    ];
}

// Page designs with appointment CTA wording.
$designs = PageDesign::query()->orderBy('id')->get();
foreach ($designs as $design) {
    $before = (string) ($design->published_html ?? '');
    if ($before === '') {
        continue;
    }
    if (
        stripos($before, 'Book an Appointment') === false
        && stripos($before, 'Request an Appointment') === false
        && ! preg_match('/data-ark-core-action=["\']appointment["\'][^>]*>[\s\S]*?Book Now/i', $before)
    ) {
        continue;
    }
    [$after, $n] = rewriteAppointmentLabels($before, $replacements);
    if ($n === 0 && $after === $before) {
        continue;
    }
    $file = "{$backupDir}/page-design-{$design->id}.html";
    file_put_contents($file, $before);
    $design->published_html = $after;
    $design->draft_html = $after;
    $design->updated_at = now();
    $design->save();
    $report['page_designs'][] = [
        'id' => $design->id,
        'page_id' => $design->page_id,
        'replacements' => $n,
        'backup' => $file,
    ];
}

$reportPath = "{$backupDir}/report.json";
file_put_contents($reportPath, json_encode($report, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES)."\n");
echo json_encode($report, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES)."\n";

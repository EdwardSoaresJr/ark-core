@php
    $arkPrintLocId = null;
    $arkPrintKeyTagName = \App\Ark\Operations\Printing\ShopPrintingSettings::keyTagPrinter();
    $arkPrintOilStickerName = \App\Ark\Operations\Printing\ShopPrintingSettings::oilStickerPrinter();
    $arkPrintRoName = $arkPrintKeyTagName;
    $arkPrintLocationLabel = trim((string) (\App\Ark\Operations\Settings\ShopSettings::current()->shop_name ?? '')) ?: null;
    $arkPrintClientMetricsUrl = '';
    $arkQzSignUrl = route('operations.printing.qz.sign');
    $arkQzServerSigning = \App\Ark\Operations\Printing\QzTraySigning::isFullyConfigured();
    $arkQzServerCert = $arkQzServerSigning ? \App\Ark\Operations\Printing\QzTraySigning::certificateContents() : null;
    $arkQzServerSigning = $arkQzServerSigning
        && is_string($arkQzServerCert)
        && str_contains($arkQzServerCert, 'BEGIN CERTIFICATE')
        && str_contains($arkQzServerCert, 'END CERTIFICATE');
    if ($arkQzServerSigning) {
        $arkQzServerCert = trim($arkQzServerCert);
        if ($arkQzServerCert === ''
            || str_contains($arkQzServerCert, "\0")
            || stripos($arkQzServerCert, '</script>') !== false
        ) {
            $arkQzServerSigning = false;
            $arkQzServerCert = null;
        }
    }
    $arkQzJsSignAlgo = \App\Ark\Operations\Printing\QzTraySigning::javascriptSignatureAlgorithm();
    $arkKeyTagQzPage = \App\Ark\Operations\Printing\ShopPrintingSettings::keyTagQzPage();
    $arkKeyTagMediaType = \App\Ark\Operations\Printing\ShopPrintingSettings::keyTagMediaType();
    $arkKeyTagQzOrientation = \App\Ark\Operations\Printing\ShopPrintingSettings::keyTagQzOrientation();
    $arkKeyTagRasterDpi = app(\App\Ark\Operations\Printing\RasterDpiResolver::class)->resolve(request()->userAgent());
    $arkQlKeyTagScaleContent = \App\Ark\Operations\Printing\ShopPrintingSettings::qlKeyTagScaleContent();
    $arkOilStickerQzPage = \App\Ark\Operations\Printing\ShopPrintingSettings::oilStickerQzPage();
    $arkOilStickerQzOrientation = \App\Ark\Operations\Printing\ShopPrintingSettings::oilStickerQzOrientation();
    $arkQlOilStickerScaleContent = \App\Ark\Operations\Printing\ShopPrintingSettings::qlOilStickerScaleContent();
    $arkKeyTagQzDefaults = [
        'width_mm' => (float) config('printing.key_tag_qz_page.width_mm', 62),
        'height_mm' => (float) config('printing.key_tag_qz_page.height_mm', 38.1),
    ];
    $arkQzWizardUrl = route('operations.printing.setup');
    $arkPreflightKeyTagUrl = '';
    $arkPrintJsJsonFlags = JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT;
    $arkPrintJsMsgNeedKeyTagPrinter = json_encode(__('Configure a key tag printer first'), $arkPrintJsJsonFlags);
    $arkPrintJsMsgLearnedCleared = json_encode(__('Learned printer profile cleared for this browser'), $arkPrintJsJsonFlags);
    $arkPrintJsMsgOpeningPreview = json_encode(__('Opening print preview. Print once from your browser if needed; the next key tag print from ARK will try the label printer again.'), $arkPrintJsJsonFlags);
    $arkUserIsAdminForPrintBanner = auth()->user()?->can(\App\Ark\Runtime\Authorization\ArkCapability::SettingsManage->value) ?? false;
    $arkQzTrayScriptUrl = asset('vendor/qz/qz-tray.js');
    $arkQzLoadImmediately = false;
    $arkPrintingQlForceRaster = filter_var(config('printing.ql_force_raster', false), FILTER_VALIDATE_BOOLEAN);
    $arkQlKeyTagLockReferenceRaster = filter_var(config('printing.ql_key_tag_lock_reference_raster', true), FILTER_VALIDATE_BOOLEAN);
    $arkQlKeyTagLockReferencePx = config('printing.ql_key_tag_lock_reference_px', [203 => ['w' => 496, 'h' => 304], 300 => ['w' => 732, 'h' => 450]]);
    $arkQlLabelReferenceMm = config('printing.ql_label_reference_mm', ['width' => 62.0, 'height' => 38.1]);
    $arkPrintingPrinterResolveUrl = route('operations.printing.printer');
    $arkPdfJsVersion = '3.11.174';
    $arkPdfJsDistBase = 'https://cdn.jsdelivr.net/npm/pdfjs-dist@'.$arkPdfJsVersion.'/legacy/build/';
@endphp
{{-- Print helpers load on the first print. The printer setup page loads them immediately. --}}
@php
    $arkPrintHelpersPath = public_path('js/ark/print-helpers.js');
    $arkPrintLoaderPath = public_path('js/ark/print-helpers-loader.js');
    $arkQzKeyTagPath = public_path('js/ark/ark-qz-key-tag.js');
    $arkPrintHelpersVersion = is_file($arkPrintHelpersPath) ? filemtime($arkPrintHelpersPath) : 1;
    $arkPrintLoaderVersion = is_file($arkPrintLoaderPath) ? filemtime($arkPrintLoaderPath) : 1;
    $arkQzKeyTagVersion = is_file($arkQzKeyTagPath) ? filemtime($arkQzKeyTagPath) : 1;
@endphp
<script>
window.ARK_PRINT_LOCATION_LABEL = {!! \Illuminate\Support\Js::from($arkPrintLocationLabel) !!};
window.ARK_PRINT_LOCATION_ID = window.ARK_PRINT_LOCATION_ID ?? {!! \Illuminate\Support\Js::from($arkPrintLocId) !!};
window.ARK_PRINTERS = window.ARK_PRINTERS || {
    keyTag: {!! \Illuminate\Support\Js::from($arkPrintKeyTagName) !!},
    oilSticker: {!! \Illuminate\Support\Js::from($arkPrintOilStickerName) !!},
    default: {!! \Illuminate\Support\Js::from($arkPrintRoName) !!},
};
window.ARK_KEY_TAG_QZ_PAGE = window.ARK_KEY_TAG_QZ_PAGE || {!! \Illuminate\Support\Js::from($arkKeyTagQzPage) !!};
window.ARK_OIL_STICKER_QZ_PAGE = window.ARK_OIL_STICKER_QZ_PAGE || {!! \Illuminate\Support\Js::from($arkOilStickerQzPage) !!};
window.ARK_OIL_STICKER_QZ_ORIENTATION = window.ARK_OIL_STICKER_QZ_ORIENTATION || {!! \Illuminate\Support\Js::from($arkOilStickerQzOrientation) !!};
window.ARK_QL_OIL_STICKER_SCALE_CONTENT = window.ARK_QL_OIL_STICKER_SCALE_CONTENT !== undefined ? window.ARK_QL_OIL_STICKER_SCALE_CONTENT : {!! \Illuminate\Support\Js::from($arkQlOilStickerScaleContent) !!};
window.ARK_KEY_TAG_MEDIA_TYPE = window.ARK_KEY_TAG_MEDIA_TYPE || {!! \Illuminate\Support\Js::from($arkKeyTagMediaType) !!};
window.ARK_KEY_TAG_QZ_ORIENTATION = window.ARK_KEY_TAG_QZ_ORIENTATION || {!! \Illuminate\Support\Js::from($arkKeyTagQzOrientation) !!};
window.ARK_KEY_TAG_RASTER_DPI = window.ARK_KEY_TAG_RASTER_DPI || {!! \Illuminate\Support\Js::from($arkKeyTagRasterDpi) !!};
window.ARK_KEY_TAG_QZ_DEFAULTS = window.ARK_KEY_TAG_QZ_DEFAULTS || {!! \Illuminate\Support\Js::from($arkKeyTagQzDefaults) !!};
window.ARK_QZ_WIZARD_URL = window.ARK_QZ_WIZARD_URL || {!! \Illuminate\Support\Js::from($arkQzWizardUrl) !!};
window.ARK_PREFLIGHT_KEY_TAG_URL = window.ARK_PREFLIGHT_KEY_TAG_URL || {!! \Illuminate\Support\Js::from($arkPreflightKeyTagUrl) !!};
window.ARK_USER_IS_ADMIN = window.ARK_USER_IS_ADMIN ?? {!! \Illuminate\Support\Js::from($arkUserIsAdminForPrintBanner) !!};
@if ($arkQzServerSigning)
window.ARK_QZ_MODE = 'prod';
@else
window.ARK_QZ_MODE = window.ARK_QZ_MODE || 'dev';
@endif
window.ARK_DEBUG_PRINT = window.ARK_DEBUG_PRINT !== undefined ? window.ARK_DEBUG_PRINT : {!! \Illuminate\Support\Js::from(config('app.debug')) !!};
window.ARK_PRINT_CLIENT_METRICS_URL = {!! \Illuminate\Support\Js::from($arkPrintClientMetricsUrl) !!};
window.ARK_QZ_SIGN_MESSAGE_URL = {!! \Illuminate\Support\Js::from($arkQzSignUrl) !!};
window.ARK_PRINT_QUEUE = window.ARK_PRINT_QUEUE || [];
window.ARK_PRINT_QUEUE_RUNNING = !!window.ARK_PRINT_QUEUE_RUNNING;
window.ARK_PRINT_QUEUE_STOP = !!window.ARK_PRINT_QUEUE_STOP;
window.ARK_PRINT_QUEUE_LAST_HARD_ERROR = window.ARK_PRINT_QUEUE_LAST_HARD_ERROR || null;
window.ARK_PRINT_QUEUE_LAST_FAIL_URL = window.ARK_PRINT_QUEUE_LAST_FAIL_URL || null;
window.ARK_FAILED_PRINTS = window.ARK_FAILED_PRINTS || [];
window.ARK_RETRYING = !!window.ARK_RETRYING;
window.ARK_PRINT_STATS = window.ARK_PRINT_STATS || {
    queued: 0,
    succeeded: 0,
    failed: 0,
    retried: 0,
    cancelled: 0
};
window.ARK_PRINTING_QL_FORCE_RASTER = window.ARK_PRINTING_QL_FORCE_RASTER !== undefined
    ? window.ARK_PRINTING_QL_FORCE_RASTER
    : {!! \Illuminate\Support\Js::from($arkPrintingQlForceRaster) !!};
window.ARK_QL_KEY_TAG_LOCK_REFERENCE_RASTER = window.ARK_QL_KEY_TAG_LOCK_REFERENCE_RASTER !== undefined
    ? window.ARK_QL_KEY_TAG_LOCK_REFERENCE_RASTER
    : {!! \Illuminate\Support\Js::from($arkQlKeyTagLockReferenceRaster) !!};
window.ARK_QL_KEY_TAG_LOCK_REFERENCE_PX = window.ARK_QL_KEY_TAG_LOCK_REFERENCE_PX || {!! \Illuminate\Support\Js::from($arkQlKeyTagLockReferencePx) !!};
window.ARK_QL_KEY_TAG_REFERENCE_MM = window.ARK_QL_KEY_TAG_REFERENCE_MM || {!! \Illuminate\Support\Js::from([
    'width' => (float) ($arkQlLabelReferenceMm['width'] ?? 62.0),
    'height' => (float) ($arkQlLabelReferenceMm['height'] ?? 38.1),
]) !!};
window.ARK_PRINTING_PRINTER_RESOLVE_URL = window.ARK_PRINTING_PRINTER_RESOLVE_URL || {!! \Illuminate\Support\Js::from($arkPrintingPrinterResolveUrl) !!};
window.ARK_QZ_TRAY_SCRIPT_URL = {!! \Illuminate\Support\Js::from($arkQzTrayScriptUrl) !!};
window.ARK_QZ_LOAD_IMMEDIATELY = {!! \Illuminate\Support\Js::from($arkQzLoadImmediately) !!};
window.ARK_QZ_SERVER_CERT = {!! \Illuminate\Support\Js::from($arkQzServerSigning ? $arkQzServerCert : null) !!};
window.ARK_QZ_SERVER_SIGNING = {!! \Illuminate\Support\Js::from($arkQzServerSigning) !!};
window.ARK_QZ_SIGN_ALGO = {!! \Illuminate\Support\Js::from($arkQzJsSignAlgo) !!};
window.ARK_PDFJS_DIST_BASE = {!! \Illuminate\Support\Js::from($arkPdfJsDistBase) !!};
window.ARK_PRINT_MSG = {
    blackRedLearned: {!! \Illuminate\Support\Js::from(__('Black / red (learned)')) !!},
    blackRedSettings: {!! \Illuminate\Support\Js::from(__('Black / red (settings)')) !!},
    standardLearned: {!! \Illuminate\Support\Js::from(__('Standard (learned)')) !!},
    standardSettings: {!! \Illuminate\Support\Js::from(__('Standard (settings)')) !!},
    needKeyTagPrinter: {!! $arkPrintJsMsgNeedKeyTagPrinter !!},
    learnedCleared: {!! $arkPrintJsMsgLearnedCleared !!},
    queueCancelled: {!! \Illuminate\Support\Js::from(__('Print queue cancelled')) !!},
    openingPreview: {!! $arkPrintJsMsgOpeningPreview !!},
    printingTestLabel: {!! \Illuminate\Support\Js::from(__('Printing test label…')) !!},
    testLabelFailed: {!! \Illuminate\Support\Js::from(__('Could not prepare test label.')) !!},
    invalidResponse: {!! \Illuminate\Support\Js::from(__('Invalid response from server.')) !!},
    printedUsing: {!! \Illuminate\Support\Js::from(__('✔ Printed using :printer · :dpi DPI · :w × :h mm')) !!},
};
window.ARK_QZ_KEY_TAG_SCRIPT_URL = {!! \Illuminate\Support\Js::from(asset('js/ark/ark-qz-key-tag.js').'?v='.$arkQzKeyTagVersion) !!};
window.ARK_PRINT_HELPERS_SCRIPT_URL = {!! \Illuminate\Support\Js::from(asset('js/ark/print-helpers.js').'?v='.$arkPrintHelpersVersion) !!};
window.ARK_PRINT_HELPERS_LOAD_NOW = {!! \Illuminate\Support\Js::from(request()->routeIs('operations.printing.setup')) !!};
</script>
<script src="{{ asset('js/ark/print-helpers-loader.js') }}?v={{ $arkPrintLoaderVersion }}"></script>
<style>
    /** QZ not connected after initial check - optional styling for admins (see arkInitQZPrinterHealthHint / ensureQZConnection). */
    body.ark-print-offline {
        box-shadow: inset 0 3px 0 0 rgba(255, 193, 7, 0.9);
    }
    .ark-print-queue-panel {
        position: fixed;
        bottom: 20px;
        right: 20px;
        width: 320px;
        max-height: 400px;
        overflow-y: auto;
        background: #fff;
        border: 1px solid #ddd;
        border-radius: 8px;
        z-index: 9999;
        padding: 10px;
        box-shadow: 0 4px 12px rgba(0, 0, 0, 0.15);
    }
    body.dark-mode .ark-print-queue-panel,
    body.arksms-dark .ark-print-queue-panel {
        background: #1e293b;
        border-color: #334155;
        color: #e2e8f0;
    }
</style>

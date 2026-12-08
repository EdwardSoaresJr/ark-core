<?php

use App\Ark\Operations\Documents\PdfRuntimePaths;
use Spatie\Browsershot\Browsershot;

/**
 * Production-equivalent conversation panel geometry.
 *
 * Brandon Workman case: tall RO header + filter-mismatch banner + SMS tabs/textarea/Send
 * must keep composer controls fully inside the thread card. Luke Doster control: short
 * resolved header, no banner — also keeps composer visible.
 *
 * Asserts bounding rectangles, not merely that composer HTML exists.
 */
function inboxComposerLayoutChromeReady(): ?array
{
    $chrome = PdfRuntimePaths::resolveChromePath();
    $node = PdfRuntimePaths::resolveNodeBinary();
    $nodeModules = collect([
        base_path('node_modules'),
        getenv('PUPPETEER_NODE_MODULES') ?: null,
    ])->first(fn ($path) => is_string($path) && is_dir($path.DIRECTORY_SEPARATOR.'puppeteer'));

    if (
        ! is_string($chrome) || $chrome === '' || ! is_executable($chrome)
        || ! is_string($node) || $node === '' || ! is_executable($node)
        || ! is_string($nodeModules)
    ) {
        return null;
    }

    return compact('chrome', 'node', 'nodeModules');
}

function inboxComposerLayoutCssSlice(): string
{
    $css = (string) file_get_contents(resource_path('css/tabler.css'));
    $start = strpos($css, '.page:has(.ark-split)');
    $end = strpos($css, '.ark-comms-thread .chat-bubble {', $start === false ? 0 : $start);

    expect($start)->not->toBeFalse()
        ->and($end)->not->toBeFalse();

    return substr($css, (int) $start, (int) $end - (int) $start);
}

function inboxComposerLayoutPanelHtml(string $variant): string
{
    $name = $variant === 'brandon' ? 'Brandon Workman' : 'Luke Doster';
    $headerExtra = $variant === 'brandon'
        ? <<<'HTML'
            <div class="d-flex flex-nowrap align-items-center column-gap-2 small text-secondary overflow-hidden" data-comms-thread-visit>
                <span class="badge bg-red-lt flex-shrink-0">Needs attention</span>
                <a href="#" class="fw-medium flex-shrink-0">RO #1862</a>
                <span class="text-truncate">2014 Chevrolet Silverado 1500</span>
                <span class="badge bg-secondary-lt flex-shrink-0">Draft</span>
            </div>
            HTML
        : '<div class="d-flex flex-nowrap align-items-center column-gap-2 small text-secondary overflow-hidden" data-comms-thread-visit></div>';

    $banner = $variant === 'brandon'
        ? <<<'HTML'
            <div class="alert alert-info py-2 px-3 mb-0 rounded-0 border-0 border-bottom small" role="status" data-comms-out-of-filter>
                This conversation no longer matches your current filters. It is still open here.
                <a href="#" class="alert-link ms-1" data-comms-show-in-all>Show in All</a>
            </div>
            HTML
        : '';

    $messageCount = $variant === 'brandon' ? 28 : 10;
    $messages = str_repeat(
        '<div class="p-2 mb-2" style="background:#e9ecef;border-radius:1rem">Message about the truck, schedule, and parts that wraps across lines.</div>',
        $messageCount,
    );

    return <<<HTML
<section id="ops-comms-workspace-thread" class="d-flex flex-column" style="height:100%;min-height:0">
    <div class="card chat flex-fill overflow-hidden" data-comms-thread-card data-variant="{$variant}">
        <div class="card-header d-block py-2 ark-comms-thread-header" data-comms-thread-identity>
            <div class="d-flex align-items-center gap-2 ark-comms-thread-header-row">
                <div class="flex-fill overflow-hidden">
                    <div class="d-flex align-items-center column-gap-2 overflow-hidden">
                        <h3 class="card-title mb-0 text-truncate">{$name}</h3>
                    </div>
                    {$headerExtra}
                </div>
            </div>
        </div>
        {$banner}
        <div class="ark-comms-thread-wrap position-relative d-flex flex-column flex-fill">
            <div id="comms-workspace-thread-messages" class="card-body chat-bubbles ark-comms-thread gap-2 overflow-auto flex-fill p-2" data-comms-thread-body>
                {$messages}
            </div>
        </div>
        <footer class="card-footer p-0" data-comms-composer>
            <div data-comms-composer-tabs>
                <ul class="nav nav-tabs px-2 pt-1" role="tablist">
                    <li class="nav-item"><button type="button" class="nav-link active">SMS</button></li>
                    <li class="nav-item"><button type="button" class="nav-link">Email</button></li>
                    <li class="nav-item"><button type="button" class="nav-link">Internal note</button></li>
                </ul>
                <div class="px-3 pt-2 small text-secondary">SMS to (719) 666-4669</div>
                <div class="px-3 py-2" data-comms-composer-stack>
                    <textarea id="comms-thread-composer-body" class="form-control" rows="3" style="min-height:4.5rem">Write a text</textarea>
                    <div class="d-flex flex-wrap gap-1 mt-2" data-comms-quick-replies>
                        <button type="button" class="btn btn-sm">On my way</button>
                        <button type="button" class="btn btn-sm">Running late</button>
                        <button type="button" class="btn btn-sm">Parts ordered</button>
                        <button type="button" class="btn btn-sm">Ready for pickup</button>
                    </div>
                    <div class="d-flex align-items-center justify-content-between gap-2 mt-2">
                        <button type="button" class="btn btn-sm">Actions</button>
                        <button type="button" class="btn btn-primary btn-sm" data-comms-send>Send</button>
                    </div>
                </div>
            </div>
        </footer>
    </div>
</section>
HTML;
}

function inboxComposerLayoutMeasure(string $variant, int $panelHeight = 640): array
{
    $runtime = inboxComposerLayoutChromeReady();
    if ($runtime === null) {
        return ['skipped' => true];
    }

    $slice = inboxComposerLayoutCssSlice();
    $panel = inboxComposerLayoutPanelHtml($variant);

    $html = <<<HTML
<!doctype html>
<html>
<head>
<meta charset="utf-8">
<style>
html, body { margin: 0; height: 100%; font-family: system-ui, sans-serif; }
.page { height: 100dvh; display: flex; flex-direction: column; min-height: 0; }
.ark-split, .ark-split > .page-body, .ark-split > .page-body > .container-fluid {
    display: flex; flex-direction: column; flex: 1 1 0; min-height: 0;
}
.ark-split > .page-body > .container-fluid > .row {
    display: flex; flex: 1 1 0; min-height: 0; height: {$panelHeight}px;
}
.card { border: 1px solid #ced4da; background: #fff; }
.card-header, .card-footer { background: #f8f9fa; }
.card-title { font-size: 1rem; margin: 0; }
.alert { background: #cfe2ff; }
.nav-tabs { display: flex; list-style: none; margin: 0; padding: 0; gap: 0.25rem; border-bottom: 1px solid #dee2e6; }
.nav-link { border: 0; background: transparent; padding: 0.35rem 0.75rem; }
.nav-link.active { border-bottom: 2px solid #206bc4; }
.form-control { width: 100%; box-sizing: border-box; }
.btn { padding: 0.25rem 0.5rem; }
.btn-primary { background: #206bc4; color: #fff; border: 0; }
.badge { display: inline-block; padding: 0.15rem 0.4rem; background: #e9ecef; }
.d-flex { display: flex; }
.flex-column { flex-direction: column; }
.flex-fill { flex: 1 1 auto; }
.flex-shrink-0 { flex-shrink: 0; }
.overflow-hidden { overflow: hidden; }
.overflow-auto { overflow: auto; }
.position-relative { position: relative; }
{$slice}
</style>
</head>
<body>
<div class="page">
  <div class="ark-split">
    <div class="page-body">
      <div class="container-fluid">
        <div class="row">
          <div style="width:260px;border-right:1px solid #dee2e6;padding:8px;flex-shrink:0">list</div>
          <div style="flex:1 1 0;min-width:0;min-height:0;height:100%">{$panel}</div>
        </div>
      </div>
    </div>
  </div>
</div>
</body>
</html>
HTML;

    $browser = Browsershot::html($html)
        ->windowSize(1280, $panelHeight + 80)
        ->setChromePath($runtime['chrome'])
        ->setNodeBinary($runtime['node'])
        ->setNodeModulePath($runtime['nodeModules']);

    if ($npm = PdfRuntimePaths::resolveNpmBinary($runtime['node'])) {
        $browser->setNpmBinary($npm);
    }

    if (config('services.pdf.no_sandbox')) {
        $browser->noSandbox();
    }

    $payload = json_decode($browser->evaluate(<<<'JS'
(() => {
  const card = document.querySelector('[data-comms-thread-card]');
  const timeline = document.querySelector('[data-comms-thread-body]');
  const composer = document.querySelector('[data-comms-composer]');
  const tabs = document.querySelector('[data-comms-composer-tabs] .nav-tabs');
  const textarea = document.querySelector('#comms-thread-composer-body');
  const send = document.querySelector('[data-comms-send]');
  const banner = document.querySelector('[data-comms-out-of-filter]');
  const rect = (el) => {
    if (!el) return null;
    const r = el.getBoundingClientRect();
    return { top: r.top, bottom: r.bottom, height: r.height, width: r.width };
  };
  const cardRect = rect(card);
  const fullyInside = (el) => {
    const r = rect(el);
    if (!r || !cardRect) return false;
    return r.top >= cardRect.top - 0.5 && r.bottom <= cardRect.bottom + 0.5 && r.height > 0;
  };
  const cs = (el) => el ? getComputedStyle(el) : null;
  return JSON.stringify({
    variant: card?.dataset.variant ?? null,
    card: cardRect,
    timeline: rect(timeline),
    composer: rect(composer),
    tabs: rect(tabs),
    textarea: rect(textarea),
    send: rect(send),
    banner: rect(banner),
    tabsVisible: fullyInside(tabs),
    textareaVisible: fullyInside(textarea),
    sendVisible: fullyInside(send),
    composerVisible: fullyInside(composer),
    cardDisplay: cs(card)?.display ?? null,
    cardFlexDirection: cs(card)?.flexDirection ?? null,
    timelineMinHeight: cs(timeline)?.minHeight ?? null,
    composerFlexShrink: cs(composer)?.flexShrink ?? null,
    headerFlexShrink: cs(document.querySelector('.ark-comms-thread-header'))?.flexShrink ?? null,
  });
})()
JS), true);

    expect($payload)->toBeArray();

    return $payload;
}

test('brandon-like RO header and filter banner keep SMS textarea and Send inside the card', function () {
    if (inboxComposerLayoutChromeReady() === null) {
        $this->markTestSkipped('Chromium, Node, and puppeteer are required for composer geometry assertions.');
    }

    // Laptop-like conversation column after nav/list chrome (~520px usable).
    $payload = inboxComposerLayoutMeasure('brandon', 520);

    expect($payload['variant'])->toBe('brandon')
        ->and($payload['cardDisplay'])->toBe('flex')
        ->and($payload['cardFlexDirection'])->toBe('column')
        ->and($payload['banner'])->not->toBeNull()
        ->and($payload['tabsVisible'])->toBeTrue()
        ->and($payload['textareaVisible'])->toBeTrue()
        ->and($payload['sendVisible'])->toBeTrue()
        ->and($payload['composerVisible'])->toBeTrue()
        ->and($payload['textarea']['height'])->toBeGreaterThan(20.0)
        ->and($payload['send']['height'])->toBeGreaterThan(10.0)
        ->and($payload['composer']['bottom'])->toBeLessThanOrEqual($payload['card']['bottom'] + 0.5);
});

test('luke-like short resolved header keeps SMS composer fully visible', function () {
    if (inboxComposerLayoutChromeReady() === null) {
        $this->markTestSkipped('Chromium, Node, and puppeteer are required for composer geometry assertions.');
    }

    $payload = inboxComposerLayoutMeasure('luke', 520);

    expect($payload['variant'])->toBe('luke')
        ->and($payload['banner'])->toBeNull()
        ->and($payload['tabsVisible'])->toBeTrue()
        ->and($payload['textareaVisible'])->toBeTrue()
        ->and($payload['sendVisible'])->toBeTrue();
});

test('filter mismatch banner appearing still leaves Send accessible on a short panel', function () {
    if (inboxComposerLayoutChromeReady() === null) {
        $this->markTestSkipped('Chromium, Node, and puppeteer are required for composer geometry assertions.');
    }

    // Short column stresses header + banner + composer against any timeline min-height floor.
    $payload = inboxComposerLayoutMeasure('brandon', 460);

    expect($payload['banner'])->not->toBeNull()
        ->and($payload['sendVisible'])->toBeTrue()
        ->and($payload['textareaVisible'])->toBeTrue()
        ->and($payload['tabsVisible'])->toBeTrue()
        ->and($payload['timeline']['height'])->toBeGreaterThan(0.0)
        ->and($payload['composer']['bottom'])->toBeLessThanOrEqual($payload['card']['bottom'] + 0.5);
});

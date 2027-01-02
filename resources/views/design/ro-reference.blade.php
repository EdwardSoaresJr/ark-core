<!doctype html>
<html lang="en" data-accent="ark2">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>ARK · Repair order design reference</title>
    @fonts
    <link href="https://fonts.bunny.net/css?family=figtree:400,500,600,700,800&display=swap" rel="stylesheet">
    @foreach (['resources/css/staff-behavior.css', 'resources/css/tabler.css'] as $asset)
        <style>{!! \Illuminate\Support\Facades\Vite::content($asset) !!}</style>
    @endforeach
    <style>
        body { background: var(--ark-canvas); color: var(--ark-ink); }
        html { scroll-padding-bottom: 8rem; }
        .ro-demo { padding-bottom: 9rem; }
        .ro-demo h1 { font-size: 1.5rem; font-weight: 700; }
        .ro-demo h2 { font-size: 1.125rem; font-weight: 600; }
        .ro-demo .btn-primary { background: var(--ark-primary); border-color: var(--ark-primary); }
        .ro-demo footer { border-top: 3px solid var(--ark-primary); background: var(--ark-surface); }
        .ro-demo dialog { width: min(25rem, 94vw); border: 1px solid var(--ark-divider); border-radius: var(--ark-radius); }
        .ro-demo dialog::backdrop { background: #10101466; }
        .ro-demo summary { cursor: pointer; }
        .ro-demo .ro-actions { overflow-x: auto; white-space: nowrap; }
        .ro-demo { max-width: 1680px; margin: auto; }
        .ro-demo .ro-amount { font-size: 2rem; font-weight: 700; }
        .ro-demo .ro-summary { border-top: 3px solid var(--ark-primary); font-variant-numeric: tabular-nums; }
        .ro-demo .ro-summary dd { margin: 0; text-align: right; }
        .ro-demo .ro-summary dt { font-weight: 400; }
        .ro-demo .ro-summary dl { display: grid; grid-template-columns: 1fr auto; gap: .625rem; }
        .ro-demo .ro-summary .balance { color: #005e55; background: #e5f6f2; }
        .ro-demo .ro-ledger td, .ro-demo .ro-ledger th { padding: .65rem .55rem; white-space: nowrap; }
        .ro-demo .ro-ledger th { background: var(--ark-table-head); color: var(--ark-secondary); }
        .ro-demo .ro-ledger td:first-child { white-space: normal; min-width: 10rem; }
        .ro-demo .ro-ledger small { display: block; color: var(--ark-secondary); }
        .ro-demo .warning { color: #924000; }
        .ro-demo .ro-actions > * { flex: none; }
        .ro-demo .ro-actions button:disabled, .ro-demo .ro-summary button:disabled { opacity: 1; }
        .ro-demo .ro-actions button:disabled { background: white; color: var(--ark-secondary); }
        .ro-demo .ro-actions .btn-primary:disabled, .ro-demo .ro-summary .btn-primary:disabled { background: var(--ark-primary); color: white; }
        .ro-demo footer { box-shadow: 0 -3px 12px #14243c0d; }
        .ro-demo .ro-actions { min-height: 44px; align-items: center; }
        @media (min-width: 992px) {
            .ro-demo .ro-summary { max-height: calc(100dvh - 8rem); overflow-y: auto; top: .5rem; }
        }
        @media (max-width: 600px) {
            .ro-demo .card-body { padding: .75rem; }
            .ro-demo .ro-ledger thead { position: absolute; clip-path: inset(50%); width: 1px; height: 1px; overflow: hidden; }
            .ro-demo .ro-ledger tr { display: grid; grid-template-columns: repeat(2,minmax(0,1fr)); }
            .ro-demo .ro-ledger td:first-child { grid-column: 1 / -1; }
            .ro-demo .ro-ledger td[data-field] { white-space: normal; text-align: left !important; }
            .ro-demo .ro-ledger td[data-field]::before { display: block; content: attr(data-field); font-size: .75rem; color: var(--ark-secondary); }
        }
    </style>
</head>
<body>
<main class="container-fluid py-3">
    <div class="ro-demo">
        <div class="d-flex justify-content-between align-items-center mb-2">
            <span class="text-secondary">ARK • Design reference · Sample data only</span>
            <button class="btn btn-sm" id="defaults">My defaults</button>
        </div>
        <header class="card card-body mb-3">
            <div class="d-flex align-items-center gap-3 flex-wrap">
                <h1 class="m-0">Repair order #4</h1>
                <span class="badge bg-orange-lt">Waiting approval</span>
                <button class="btn ms-auto" type="button" aria-controls="visit" aria-expanded="false" id="expand">Expand details</button>
            </div>
            <div class="row mt-3">
                @foreach (['Customer' => 'Linda Patel', 'Vehicle' => '2019 Toyota RAV4 XLE', 'Location' => 'Bay 2', 'Advisor' => 'ARK Admin', 'Due' => 'No due time'] as $label => $value)
                    <div class="col-6 col-lg"><small class="text-secondary">{{ $label }}</small><div class="fw-semibold">{{ $value }}</div></div>
                @endforeach
            </div>
            <div id="visit" class="border-top mt-3 pt-3" hidden>Retail · Blue · 2.5L · Mileage not recorded · Scheduled visit · No previous repairs</div>
        </header>
        <div class="row g-3">
            <section class="col-lg-8 col-xl-9">
                <div class="card card-body gap-3">
                    <div class="nav nav-tabs flex-wrap" aria-label="Workspace context">
                        @foreach (['Work', 'Inspection', 'Parts', 'Recommendations', 'Communications', 'Media', 'History'] as $tab)
                            <span class="nav-link {{ $loop->first ? 'active' : '' }}">{{ $tab }}</span>
                        @endforeach
                    </div>
                    <div class="border-start border-3 border-teal ps-3"><small>Customer concern</small><div>Check brakes before mountain drive. No noise reported.</div></div>
                    <div class="d-flex align-items-center justify-content-between">
                        <h2 class="m-0">Recommended work</h2>
                        <button class="btn btn-sm" id="fold">Collapse all</button>
                    </div>
                    @foreach ([
                        ['Front brake pad replacement', '$300.26', 'Front pads at 2 mm', '1.2', '$198.00', 'Ceramic brake pad set', '$102.26', 4870],
                        ['Rear brake service', '$334.14', 'Inspect rear brakes', '1.5', '$247.50', 'Rear brake parts', '$86.64', 4100],
                        ['Brake fluid exchange', '$112.50', 'Maintenance recommendation', '0.5', '$82.50', 'Brake fluid', '$30.00', 1450],
                        ['Replace front wipers', '$25.00', 'Blades streaking', null, null, 'Wiper pair', '$25.00', 1200],
                    ] as [$job, $amount, $finding, $hours, $labor, $part, $price, $cost])
                        @php
                            // Synthetic line values in cents. Never infer a zero cost from missing data.
                            $sale = (int) str_replace(['$', '.'], '', $price);
                            $profit = $sale - $cost;
                            $margin = number_format($profit / $sale * 100, 1).'%';
                        @endphp
                        <x-ark.ro.job :title="$job" :amount="$amount" :expanded="$loop->first"
                            :details-summary="$finding" :lines-summary="$hours ? $hours.' hr · 1 part' : '1 part'"
                            activity-summary="No customer decision recorded">
                            <x-slot:priority><span class="badge bg-orange-lt">Pending approval</span></x-slot:priority>
                            <x-slot:operations>
                                @if ($hours === '1.2')
                                    <span class="badge bg-red-lt">Must do</span>
                                @endif
                                <span class="badge bg-secondary-lt">Not started</span>
                                <span>Demo technician</span>
                            </x-slot:operations>
                            <x-slot:policies>
                                @foreach (['Billing' => ['Retail', 'Fleet', 'Wholesale'], 'Tax & fees' => ['Tax & fees', 'No shop fee', 'Tax exempt'], 'Warranty' => ['Warranty', '12 mo / 12k mi', 'No warranty']] as $label => $options)
                                    <button type="button" class="btn btn-sm dropdown-toggle" aria-haspopup="dialog"
                                        data-label="{{ $label }}" data-values="{{ implode('|', $options) }}">{{ $options[0] }}</button>
                                @endforeach
                            </x-slot:policies>
                            <x-slot:details>
                                <label class="d-block">Verified findings<textarea class="form-control mt-1" rows="2">{{ $finding }}</textarea></label>
                            </x-slot:details>
                            <x-slot:lines>
                                <div class="table-responsive">
                                    <table class="table table-vcenter ro-ledger mb-0" aria-label="{{ $job }} estimate">
                                        <thead><tr>
                                            <th scope="col">Item</th>
                                            @foreach (['Qty / hrs', 'Unit cost', 'Rate / price', 'GP', 'Margin', 'Total'] as $heading)
                                                <th scope="col" class="text-end">{{ $heading }}</th>
                                            @endforeach
                                        </tr></thead>
                                        <tbody>
                                            @if ($hours)
                                                <tr>
                                                    <td><strong>{{ $job }}</strong><small>Labor · Demo technician · Not started</small></td>
                                                    <td data-field="Qty / hrs" class="text-end">{{ $hours }} hr</td>
                                                    <td data-field="Unit cost" class="text-end warning">Unknown</td>
                                                    <td data-field="Rate" class="text-end">$165.00</td>
                                                    <td data-field="GP" class="text-end">—</td>
                                                    <td data-field="Margin" class="text-end">—</td>
                                                    <td data-field="Total" class="text-end fw-bold">{{ $labor }}</td>
                                                </tr>
                                            @endif
                                            <tr>
                                                <td><strong>{{ $part }}</strong><small>Part · Select supplier · Not ordered</small></td>
                                                <td data-field="Qty" class="text-end">1</td>
                                                <td data-field="Unit cost" class="text-end">${{ number_format($cost / 100, 2) }}</td>
                                                <td data-field="Price" class="text-end">{{ $price }}</td>
                                                <td data-field="GP" class="text-end">${{ number_format($profit / 100, 2) }}</td>
                                                <td data-field="Margin" class="text-end">{{ $margin }}</td>
                                                <td data-field="Total" class="text-end fw-bold">{{ $price }}</td>
                                            </tr>
                                        </tbody>
                                    </table>
                                </div>
                                <div class="d-flex flex-wrap justify-content-between gap-2 pt-2 small">
                                    <span>Parts gross profit <strong>${{ number_format($profit / 100, 2) }}</strong> · {{ $margin }}</span>
                                    @if ($hours)
                                        <span class="warning">Labor cost missing · Job margin unavailable</span>
                                    @endif
                                </div>
                                <div class="draft" hidden>
                                    <label class="d-block mt-2"><span></span><input class="form-control" placeholder="Demo only · no changes to totals"></label>
                                </div>
                            </x-slot:lines>
                            <x-slot:activity>Estimate prepared. No approvals or work exceptions recorded.</x-slot:activity>
                            <x-slot:actions>
                                @foreach (['Labor', 'Part', 'Sublet', 'Note'] as $kind)
                                    <button class="btn btn-sm" type="button" data-add="{{ $kind }}">+ {{ $kind }}</button>
                                @endforeach
                            </x-slot:actions>
                        </x-ark.ro.job>
                    @endforeach
                </div>
            </section>
            <aside class="col-lg-4 col-xl-3">
                <div class="card card-body sticky-lg-top ro-summary">
                    <h2>Order summary</h2>
                    <small class="text-secondary">Estimate total</small>
                    <strong class="ro-amount">$832.98</strong>
                    <div class="progress progress-sm my-3"><div class="progress-bar bg-orange w-100"></div></div>
                    <dl class="border-bottom pb-3">
                        <dt>Pending · 4 jobs</dt><dd class="warning fw-bold">$832.98</dd>
                        <dt>Approved subtotal</dt><dd>$0.00</dd>
                    </dl>
                    <dl>
                        @foreach (['Labor' => '$528.00', 'Parts' => '$243.90', 'Fees' => '$40.95', 'Sales tax' => '$20.13'] as $label => $value)
                            <dt>{{ $label }}</dt><dd>{{ $value }}</dd>
                        @endforeach
                    </dl>
                    <div class="balance rounded p-2 d-flex justify-content-between fw-bold"><span>Balance due</span><span>$0.00</span></div>
                    <div class="d-flex justify-content-between mt-3"><span>Suggested deposit</span><strong>$275.09</strong></div>
                    <small class="text-secondary">No deposit collected</small>
                    <details class="my-3 border-top pt-2" open>
                        <summary class="fw-semibold">Profitability</summary>
                        <dl class="mt-2 mb-1">
                            <dt>Parts cost</dt><dd>$116.20</dd>
                            <dt>Parts gross profit</dt><dd>$127.70</dd>
                            <dt>Parts margin</dt><dd>52.4%</dd>
                        </dl>
                        <small class="warning">Overall margin unavailable until labor costs are entered.</small>
                    </details>
                    <button disabled class="btn btn-primary">Send estimate</button>
                    <div class="d-flex justify-content-between mt-2">
                        <button disabled class="btn btn-sm">Preview</button>
                        <button disabled class="btn btn-sm">Authorizations</button>
                    </div>
                </div>
            </aside>
        </div>
        <footer class="fixed-bottom p-2">
            <div class="container-fluid">
                <div class="d-flex gap-2 justify-content-between border-bottom pb-2 small">
                    <span class="text-truncate"><strong>RO #4</strong> · DEMO-VIN-004 · Linda Patel · 2019 Toyota RAV4 XLE</span>
                    <span class="text-nowrap">Waiting approval · Customer</span>
                </div>
                <div class="d-flex gap-2 mt-1 ro-actions">
                    @foreach (['+ Add Work', 'Import', 'Link parts quote', 'Labor Guide', '+ Add Document', 'Customer Display', 'Print'] as $action)
                        <button disabled class="btn btn-sm {{ $loop->first ? 'btn-primary' : '' }} {{ $loop->last ? 'ms-auto' : '' }}">{{ $action }}</button>
                    @endforeach
                    <a class="btn btn-sm" href="#expand" aria-label="Back to top">↑</a>
                </div>
            </div>
        </footer>
        <dialog id="policy" aria-labelledby="policy-title">
            <h2 id="policy-title"></h2>
            <p>Illustrative options only. Prices stay fixed.</p>
            <form method="dialog" class="d-grid gap-2"></form>
        </dialog>
        <dialog id="pref" aria-label="My defaults">
            <form method="dialog">
                <h2>My defaults</h2>
                <p>Apply to this preview only. Individual toggles never change your defaults.</p>
                @foreach (['details' => 'Job details', 'lines' => 'Parts & labor', 'activity' => 'Authorization & activity'] as $key => $label)
                    <label class="d-block mb-2"><input type="checkbox" value="{{ $key }}" @checked($key === 'lines')> {{ $label }}</label>
                @endforeach
                <button value="cancel" class="btn">Cancel</button>
                <button value="apply" class="btn btn-primary">Apply defaults</button>
            </form>
        </dialog>
    </div>
</main>
<script>
    // The component owns layout only. All example behavior is confined to this fixture.
    const byId = id => document.getElementById(id);
    const cards = [...document.querySelectorAll('.ark-job-ui')];
    const fold = byId('fold');
    const syncFold = () => fold.textContent = cards.some(card => card.open) ? 'Collapse all' : 'Expand all';
    cards.forEach(card => card.addEventListener('toggle', syncFold));
    fold.onclick = () => {
        const open = !cards.some(card => card.open);
        cards.forEach(card => card.open = open);
        syncFold();
    };
    byId('expand').onclick = event => {
        const visit = byId('visit');
        visit.hidden = !visit.hidden;
        event.currentTarget.setAttribute('aria-expanded', String(!visit.hidden));
        event.currentTarget.textContent = visit.hidden ? 'Expand details' : 'Collapse details';
    };
    const pref = byId('pref');
    let defaults = ['lines'];
    byId('defaults').onclick = () => {
        pref.querySelectorAll('input').forEach(box => box.checked = defaults.includes(box.value));
        pref.returnValue = '';
        pref.showModal();
    };
    pref.onclose = () => {
        if (pref.returnValue !== 'apply') return;
        defaults = [...pref.querySelectorAll('input:checked')].map(box => box.value);
        document.querySelectorAll('[data-job-section]').forEach(section => {
            section.open = defaults.includes(section.dataset.jobSection);
        });
    };
    document.querySelectorAll('[data-label][data-values]').forEach(button => {
        button.onclick = () => {
            const dialog = byId('policy');
            const form = dialog.querySelector('form');
            byId('policy-title').textContent = button.dataset.label;
            form.replaceChildren();
            button.dataset.values.split('|').forEach((value, index) => {
                const option = document.createElement('button');
                option.className = 'btn';
                option.textContent = index ? value : value + ' · Default';
                option.onclick = () => {
                    button.textContent = value;
                    button.dataset.override = String(index !== 0);
                };
                form.append(option);
            });
            const cancel = document.createElement('button');
            cancel.className = 'btn btn-link';
            cancel.textContent = 'Cancel';
            form.append(cancel);
            dialog.showModal();
        };
    });
    document.querySelectorAll('[data-add]').forEach(button => {
        button.onclick = () => {
            const lines = button.closest('.ark-job-ui').querySelector('[data-job-section="lines"]');
            lines.open = true;
            const kind = button.dataset.add;
            let draft = lines.querySelector('[data-draft="' + kind + '"]');
            if (!draft) {
                draft = lines.querySelector('.draft').cloneNode(true);
                draft.dataset.draft = kind;
                draft.querySelector('span').textContent = kind + ' description';
                draft.hidden = false;
                lines.append(draft);
            }
            const input = draft.querySelector('input');
            input.focus({preventScroll: true});
            input.scrollIntoView({block: 'center'});
        };
    });
</script>
</body>
</html>

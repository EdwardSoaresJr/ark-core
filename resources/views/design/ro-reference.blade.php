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
    </style>
</head>
<body>
<main class="container-xl py-3">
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
                @foreach (['Customer' => 'Sample customer', 'Vehicle' => '2019 Toyota RAV4 XLE', 'Location' => 'Bay 2', 'Advisor' => 'Shop advisor', 'Due' => 'No due time'] as $label => $value)
                    <div class="col-6 col-lg"><small class="text-secondary">{{ $label }}</small><div class="fw-semibold">{{ $value }}</div></div>
                @endforeach
            </div>
            <div id="visit" class="border-top mt-3 pt-3" hidden>Retail · Blue · 2.5L · Mileage not recorded · Scheduled visit · No previous repairs</div>
        </header>
        <div class="row g-3">
            <section class="col-lg-9">
                <div class="card card-body gap-3">
                    <h2 class="m-0">Work</h2>
                    <div class="border-start border-3 border-teal ps-3"><small>Customer concern</small><div>Check brakes before mountain drive. No noise reported.</div></div>
                    <div class="d-flex align-items-center justify-content-between">
                        <h2 class="m-0">Recommended work</h2>
                        <button class="btn btn-sm" id="fold">Collapse all</button>
                    </div>
                    @foreach ([
                        ['Front brake pad replacement', '$300.26', 'Front pads at 2 mm', '1.2', '$198.00', 'Ceramic brake pad set', '$102.26'],
                        ['Rear brake service', '$334.14', 'Inspect rear brakes', '1.5', '$247.50', 'Rear brake parts', '$86.64'],
                        ['Brake fluid exchange', '$112.50', 'Maintenance recommendation', '0.5', '$82.50', 'Brake fluid', '$30.00'],
                        ['Replace front wipers', '$25.00', 'Blades streaking', null, null, 'Wiper pair', '$25.00'],
                    ] as [$job, $amount, $finding, $hours, $labor, $part, $price])
                        <x-ark.ro.job :title="$job" :amount="$amount" :expanded="$loop->first"
                            :details-summary="$finding" :lines-summary="$hours ? $hours.' hr · 1 part' : '1 part'"
                            activity-summary="No customer decision recorded">
                            <x-slot:priority><span class="badge bg-orange-lt">Pending approval</span></x-slot:priority>
                            <x-slot:operations>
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
                                    <table class="table table-vcenter mb-0" aria-label="{{ $job }} estimate">
                                        <thead><tr><th>Item</th><th>Qty / hrs</th><th class="text-end">Amount</th></tr></thead>
                                        <tbody>
                                            @if ($hours)
                                                <tr><td>{{ $job }}</td><td>{{ $hours }} hr</td><td class="text-end">{{ $labor }}</td></tr>
                                            @endif
                                            <tr><td>{{ $part }}</td><td>1</td><td class="text-end">{{ $price }}</td></tr>
                                        </tbody>
                                    </table>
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
            <aside class="col-lg-3">
                <div class="card card-body sticky-lg-top">
                    <h2>Order summary</h2>
                    <small>Estimate total</small><strong class="display-6 mb-3">$832.98</strong>
                    @foreach (['Pending approval' => '$832.98', 'Approved subtotal' => '$0.00', 'Labor' => '$528.00', 'Parts' => '$243.90', 'Fees' => '$40.95', 'Sales tax' => '$20.13', 'Balance due' => '$0.00', 'Suggested deposit' => '$275.09'] as $label => $value)
                        <div class="d-flex justify-content-between my-1"><span>{{ $label }}</span><strong>{{ $value }}</strong></div>
                    @endforeach
                    <button disabled class="btn btn-primary mt-3">Send estimate</button>
                </div>
            </aside>
        </div>
        <footer class="fixed-bottom p-2">
            <div class="container-xl">
                <small>RO #4 · Sample customer · 2019 Toyota RAV4 XLE</small>
                <div class="d-flex gap-2 mt-1 ro-actions">
                    @foreach (['+ Add Work', 'Import', 'Labor Guide', '+ Add Document', 'Customer Display', 'Print'] as $action)
                        <button disabled class="btn btn-sm {{ $loop->first ? 'btn-primary' : '' }}">{{ $action }}</button>
                    @endforeach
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

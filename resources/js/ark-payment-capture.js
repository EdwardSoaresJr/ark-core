export function loadSquareSdk(url) {
    return new Promise((resolve, reject) => {
        if (window.Square) {
            resolve(window.Square);
            return;
        }

        const existing = document.querySelector('script[data-ark-payment-capture-sdk]');
        if (existing) {
            existing.addEventListener('load', () => resolve(window.Square));
            existing.addEventListener('error', reject);
            return;
        }

        const script = document.createElement('script');
        script.src = url;
        script.async = true;
        script.dataset.arkPaymentCaptureSdk = '1';
        script.onload = () => resolve(window.Square);
        script.onerror = reject;
        document.head.appendChild(script);
    });
}

/**
 * Hosted Elements keyed entry when public_config carries an elements SDK URL +
 * public key + session URL (provider adapters register window.arkKeyedCardAdapter).
 * Square Web Payments remains the built-in path for application_id/location_id.
 */
export function usesHostedElementsConfig(publicConfig) {
    const config = publicConfig && typeof publicConfig === 'object' ? publicConfig : null;

    return Boolean(
        config
        && config.elements_sdk_url
        && config.public_key
        && (config.elements_session_url || config.session_url),
    );
}

export function usesSquareWebPaymentsConfig(publicConfig) {
    const config = publicConfig && typeof publicConfig === 'object' ? publicConfig : null;

    return Boolean(config?.application_id && config?.location_id);
}

/**
 * @returns {Promise<{ tokenize: () => Promise<{ status: string, token?: string, errors?: array }>, destroy?: () => Promise<void> }|null>}
 */
export async function initializeKeyedCardForm({ publicConfig, containerId, existingCard = null }) {
    if (existingCard) {
        try {
            await existingCard.destroy?.();
        } catch {
            // ignore
        }
    }

    if (usesHostedElementsConfig(publicConfig)) {
        const adapter = globalThis.arkKeyedCardAdapter;
        if (! adapter || typeof adapter.initialize !== 'function') {
            throw new Error('hosted_elements_adapter_missing');
        }

        return adapter.initialize({ publicConfig, containerId });
    }

    if (! usesSquareWebPaymentsConfig(publicConfig)) {
        throw new Error('card_entry_not_configured');
    }

    const Square = await loadSquareSdk(
        publicConfig.web_payments_sdk_url
            || 'https://sandbox.web.squarecdn.com/v1/square.js',
    );
    const payments = Square.payments(
        publicConfig.application_id,
        publicConfig.location_id,
    );
    const card = await payments.card();
    await card.attach(`#${containerId}`);

    return card;
}

/**
 * Resolve the payment form without requiring a browser HTMLFormElement global
 * (Node unit tests and non-DOM hosts).
 */
export function paymentFormFromEvent(event) {
    const target = event?.target;
    if (target && typeof target.querySelector === 'function' && typeof target.submit === 'function') {
        return target;
    }

    return target?.closest?.('form') ?? null;
}

/**
 * Write the live capture fields onto the form before submit.
 * Alpine updates x-bind values on a later turn, so FormData would otherwise
 * post an empty card token on the first click.
 */
export function stampPaymentCaptureFields(form, state) {
    if (! form?.querySelector) {
        return;
    }

    const method = state?.method ?? '';
    const values = {
        capture_method: method,
        source_token: method === 'keyed' ? (state?.sourceToken ?? '') : '',
        device_ref: method === 'terminal' ? (state?.deviceRef ?? '') : '',
    };

    for (const [name, value] of Object.entries(values)) {
        const input = form.querySelector(`input[name="${name}"]`);

        if (input) {
            input.value = value;
        }
    }
}

const TERMINAL_SPINNING = new Set(['presenting', 'waiting', 'processing']);
const TERMINAL_BLOCKING = new Set(['presenting', 'waiting', 'processing', 'reconciliation']);
const TERMINAL_BOUND = new Set(['presenting', 'waiting', 'processing', 'reconciliation']);

export function paymentWorkspaceIsTransactionBound(phase) {
    return TERMINAL_BOUND.has(phase);
}

export function paymentCalendarMonth(iso) {
    return String(iso ?? '').slice(0, 7);
}

export function shiftPaymentCalendarMonth(month, delta, today) {
    const [year, monthNumber] = String(month).split('-').map((part) => Number.parseInt(part, 10));
    if (! year || ! monthNumber) {
        return paymentCalendarMonth(today);
    }

    const next = new Date(year, monthNumber - 1 + delta, 1);
    const shifted = `${next.getFullYear()}-${String(next.getMonth() + 1).padStart(2, '0')}`;
    const cap = paymentCalendarMonth(today);

    return shifted > cap ? month : shifted;
}

export function paymentCalendarCells(month, today, selected) {
    const [year, monthNumber] = String(month).split('-').map((part) => Number.parseInt(part, 10));
    if (! year || ! monthNumber) {
        return [];
    }

    const firstWeekday = new Date(year, monthNumber - 1, 1).getDay();
    const daysInMonth = new Date(year, monthNumber, 0).getDate();
    const chosen = selected || today;
    const cells = [];

    for (let blank = 0; blank < firstWeekday; blank += 1) {
        cells.push({ iso: '', label: '', disabled: true, selected: false, inMonth: false });
    }

    for (let day = 1; day <= daysInMonth; day += 1) {
        const iso = `${year}-${String(monthNumber).padStart(2, '0')}-${String(day).padStart(2, '0')}`;
        cells.push({
            iso,
            label: String(day),
            disabled: iso > today,
            selected: iso === chosen,
            inMonth: true,
        });
    }

    return cells;
}

export function paymentCalendarTitle(month) {
    const [year, monthNumber] = String(month).split('-').map((part) => Number.parseInt(part, 10));
    if (! year || ! monthNumber) {
        return '';
    }

    return new Date(year, monthNumber - 1, 1).toLocaleDateString(undefined, {
        month: 'long',
        year: 'numeric',
    });
}

export function paymentPaidDateLabel(iso, today, todayLabel) {
    if (! iso || iso === today) {
        return todayLabel;
    }

    const [year, month, day] = iso.split('-').map((part) => Number.parseInt(part, 10));
    if (! year || ! month || ! day) {
        return todayLabel;
    }

    return new Date(year, month - 1, day).toLocaleDateString(undefined, {
        month: 'short',
        day: 'numeric',
        year: 'numeric',
    });
}

/**
 * Shape a typed amount for the existing payment fields.
 * This does not decide what the customer owes.
 */
export function normalizePaymentAmount(raw) {
    const cleaned = String(raw ?? '').replace(/[^0-9.]/g, '');
    const pieces = cleaned.split('.');
    let whole = pieces[0] ?? '';
    const fraction = pieces.length > 1 ? pieces.slice(1).join('').slice(0, 2) : null;

    whole = whole.replace(/^0+(?=\d)/, '');

    if (whole === '' && fraction !== null) {
        whole = '0';
    }

    if (fraction === null) {
        return whole;
    }

    return `${whole}.${fraction}`;
}

export function nextPaymentAmount(amount, key, replace = false) {
    const current = replace ? '' : String(amount ?? '');

    if (key === 'backspace') {
        return current.slice(0, -1);
    }

    if (key === '.') {
        if (current.includes('.')) {
            return current;
        }

        return current === '' ? '0.' : `${current}.`;
    }

    if (!/^\d$/.test(key)) {
        return current;
    }

    return normalizePaymentAmount(`${current}${key}`);
}

export function formatTerminalAmount(value) {
    const amount = Number.parseFloat(String(value ?? '').replace(/[^0-9.]/g, ''));

    if (! Number.isFinite(amount)) {
        return '';
    }

    return new Intl.NumberFormat('en-US', {
        style: 'currency',
        currency: 'USD',
    }).format(amount);
}

export function presentingTerminalPayment(amount) {
    return {
        phase: 'presenting',
        headline: 'Presenting to reader',
        note: 'Sending this payment to the reader.',
        detail: '',
        amount: formatTerminalAmount(amount),
        spinning: true,
        blocksForm: true,
        refreshUrl: '',
    };
}

export function applyTerminalPayment(payload) {
    if (! payload?.phase) {
        return null;
    }

    return {
        phase: payload.phase,
        headline: payload.headline ?? '',
        note: payload.note ?? '',
        detail: payload.detail ?? '',
        amount: payload.amount ?? '',
        spinning: payload.spinning ?? TERMINAL_SPINNING.has(payload.phase),
        blocksForm: payload.blocks_form ?? payload.blocksForm ?? TERMINAL_BLOCKING.has(payload.phase),
        refreshUrl: payload.refresh_url ?? payload.refreshUrl ?? '',
        cancelUrl: payload.cancel_url ?? payload.cancelUrl ?? '',
    };
}

function readerIsAvailable(reader) {
    return Boolean(reader) && reader.available !== false;
}

/**
 * The reader this browser should start with. A remembered reader is kept while it is offline
 * or missing, so it comes back on its own. It is never swapped for another reader.
 */
export function chooseReader(readers, rememberedRef) {
    const list = Array.isArray(readers) ? readers : [];
    const remembered = typeof rememberedRef === 'string' ? rememberedRef : '';

    if (remembered !== '') {
        const known = list.find((reader) => reader?.device_ref === remembered);

        return { deviceRef: remembered, rememberedUnavailable: ! readerIsAvailable(known) };
    }

    const available = list.filter(readerIsAvailable);
    if (available.length === 1) {
        return { deviceRef: String(available[0].device_ref ?? ''), rememberedUnavailable: false };
    }

    return { deviceRef: '', rememberedUnavailable: false };
}

/**
 * The reader a payment may be sent to now, or null.
 */
export function payableReader(readers, deviceRef) {
    const reader = (Array.isArray(readers) ? readers : []).find((candidate) => candidate?.device_ref === deviceRef);

    return readerIsAvailable(reader) ? reader : null;
}

export function readerButtonLabel(amount, readers, deviceRef) {
    const reader = (Array.isArray(readers) ? readers : []).find((candidate) => candidate?.device_ref === deviceRef);
    const name = reader ? (reader.label || reader.device_ref) : '';

    if (readerIsAvailable(reader)) {
        return `Present $${amount} to ${name}`;
    }
    if (reader) {
        return `${name} is offline`;
    }
    if (deviceRef) {
        return 'Saved reader is not available';
    }

    return 'Choose a reader';
}

/**
 * What the closed reader control shows: the shop's name first, the device id as secondary text.
 */
export function readerDisplay(readers, deviceRef) {
    const reader = (Array.isArray(readers) ? readers : []).find((candidate) => candidate?.device_ref === deviceRef);

    if (reader) {
        const name = reader.label || reader.device_ref;

        return {
            primary: readerIsAvailable(reader) ? name : `${name} (offline)`,
            secondary: name !== reader.device_ref ? reader.device_ref : '',
        };
    }
    if (deviceRef) {
        return { primary: 'Saved reader is not available', secondary: deviceRef };
    }

    return { primary: 'Choose a reader', secondary: '' };
}

export function readerNotice(readers, deviceRef) {
    if (! deviceRef || payableReader(readers, deviceRef)) {
        return '';
    }
    const reader = (Array.isArray(readers) ? readers : []).find((candidate) => candidate?.device_ref === deviceRef);

    return reader
        ? `${reader.label || reader.device_ref} is offline. Payment waits until it reconnects, or choose another reader.`
        : 'The reader this browser used is not available. Choose another reader to continue.';
}

export function rememberedReader(storage, key) {
    try {
        return key ? (storage?.getItem(key) ?? '') : '';
    } catch {
        return '';
    }
}

export function rememberReaderChoice(storage, key, deviceRef) {
    try {
        if (key && deviceRef) {
            storage?.setItem(key, deviceRef);
        }
    } catch {
        // Private browsing or blocked storage - the choice lasts for this page only.
    }
}

/**
 * Take Payment rail - Terminal or keyed card (Square Web Payments, or a
 * hosted-elements adapter registered by the payment host). Core never sees PAN/CVV.
 */
export function arkPaymentCapture(config = {}) {
    const initialTerminal = applyTerminalPayment(config.terminal);
    const readers = Array.isArray(config.readers) ? config.readers : [];
    const readerStorageKey = String(config.readerStorageKey ?? '');
    const initialReader = chooseReader(readers, rememberedReader(globalThis.localStorage, readerStorageKey));

    const methodAvailability = config.methodAvailability && typeof config.methodAvailability === 'object'
        ? config.methodAvailability
        : {
            terminal: { available: false, reason: 'no_processor', message: '', action: 'explain' },
            keyed: { available: false, reason: 'no_processor', message: '', action: 'explain' },
            ark_pay: {
                show_cta: false,
                title: 'Accept payments with ARK Pay',
                body: '',
                primary_label: 'Get started with ARK Pay',
                primary_url: null,
                secondary_label: 'Not now',
                learn_more_label: null,
                learn_more_url: null,
            },
        };

    return {
        publicConfig: config.publicConfig ?? null,
        processorPublicConfigs: config.processorPublicConfigs && typeof config.processorPublicConfigs === 'object'
            ? config.processorPublicConfigs
            : {},
        collectibleCents: Number.isFinite(Number(config.collectibleCents)) ? Number(config.collectibleCents) : null,
        balanceUrl: String(config.balanceUrl || ''),
        estimateVersion: Number(config.estimateVersion || 0),
        method: config.defaultMethod ?? 'keyed',
        readers,
        readerStorageKey,
        deviceRef: initialReader.deviceRef,
        sourceToken: '',
        cardContainerId: config.cardContainerId ?? 'ark-payment-capture-card',
        card: null,
        cardReady: false,
        cardError: '',
        hasServerError: Boolean(config.hasServerError),
        busy: false,
        terminalPhase: initialTerminal?.phase ?? '',
        terminalHeadline: initialTerminal?.headline ?? '',
        terminalNote: initialTerminal?.note ?? '',
        terminalDetail: initialTerminal?.detail ?? '',
        terminalAmount: initialTerminal?.amount ?? '',
        terminalSpinning: initialTerminal?.spinning ?? false,
        terminalBlocksForm: initialTerminal?.blocksForm ?? false,
        terminalRefreshUrl: initialTerminal?.refreshUrl ?? '',
        terminalCancelUrl: initialTerminal?.cancelUrl ?? '',
        workspace: Boolean(config.workspace),
        open: Boolean(config.open),
        suggestedAmount: String(config.suggestedAmount ?? ''),
        // Soft ceiling for deposit/advance: suggested is the default keypad amount;
        // maxAmount (remaining authorized) rejects overage without clamping the field.
        maxAmount: config.maxAmount == null || config.maxAmount === ''
            ? null
            : String(config.maxAmount),
        amount: String(config.suggestedAmount ?? ''),
        amountTouched: false,
        manualMethods: Array.isArray(config.manualMethods) ? config.manualMethods : [],
        paidDateToday: String(config.paidDateToday ?? ''),
        paidDateTodayLabel: String(config.paidDateTodayLabel ?? ''),
        paidOn: String(config.paidOn ?? ''),
        paidDateOpen: false,
        calendarMonth: paymentCalendarMonth(config.paidOn || config.paidDateToday),
        methodAvailability,
        billingCountry: String(config.billingCountry || config.publicConfig?.billing_country || 'US'),
        availabilityDialogOpen: false,
        availabilityDialogTitle: '',
        availabilityDialogBody: '',
        availabilityDialogPrimaryLabel: '',
        availabilityDialogPrimaryUrl: null,
        availabilityDialogSecondaryLabel: 'Not now',
        availabilityDialogLearnMoreLabel: null,
        availabilityDialogLearnMoreUrl: null,
        _terminalTimer: null,
        _terminalDestroyed: false,
        // Monotonic generation so overlapping keyed mounts cannot overwrite a newer selection.
        _keyedMountGeneration: 0,
        // Serialize mount/teardown so a stale destroy cannot clear a newer shared container.
        _keyedMountChain: Promise.resolve(),
        _keyedMountInFlight: null,

        selectedReader() {
            return payableReader(this.readers, this.deviceRef);
        },

        rememberReader() {
            if (this.selectedReader()) {
                rememberReaderChoice(globalThis.localStorage, this.readerStorageKey, this.deviceRef);
            }
        },

        presentToReaderLabel(amount) {
            return readerButtonLabel(amount, this.readers, this.deviceRef);
        },

        readerNotice() {
            return readerNotice(this.readers, this.deviceRef);
        },

        readerDisplay() {
            return readerDisplay(this.readers, this.deviceRef);
        },

        init() {
            this.$watch('open', () => this.syncPaymentLayer());
            this.$watch('cardError', (message) => {
                if (message) {
                    this.revealWorkspaceError();
                }
            });
            this.$watch('amount', () => {
                if (this.amountExceedsMax()) {
                    this.revealWorkspaceError();
                }
            });
            this.syncPaymentLayer();

            this._onPaymentSaveFailed = (event) => {
                if (! this.open) {
                    return;
                }

                const message = String(event?.detail?.message ?? '').trim();
                if (message) {
                    this.cardError = message;
                }
            };
            window.addEventListener('ark-workspace-modal-save-failed', this._onPaymentSaveFailed);

            this.syncCancelButton();

            if (this.hasServerError) {
                this.revealWorkspaceError();
            }

            if (this.terminalPhase === 'waiting' || this.terminalPhase === 'processing') {
                this.queueTerminalPoll();
            }
        },

        workspaceErrorVisible() {
            return Boolean(this.hasServerError || this.cardError || this.amountExceedsMax());
        },

        revealWorkspaceError() {
            this.$nextTick(() => {
                const alert = this.$root?.querySelector?.('[data-payment-workspace-error]');
                if (alert && this.open && this.workspaceErrorVisible()) {
                    alert.focus({ preventScroll: false });
                }
            });
        },

        paymentWorkspaceErrorText() {
            const alert = document.querySelector('[data-payment-workspace-modal] [data-payment-workspace-error]');

            return [...(alert?.querySelectorAll?.('p') ?? [])]
                .map((node) => node.textContent.trim())
                .find((text) => text && ! text.startsWith('Amount exceeds')) || '';
        },

        absorbWorkspaceFailure() {
            const serverText = this.paymentWorkspaceErrorText();

            if (! this.cardError && serverText) {
                this.cardError = serverText;
                this.hasServerError = true;
            }

            if (this.cardError || this.hasServerError || this.amountExceedsMax()) {
                this.open = true;
                this.syncPaymentLayer();
                this.revealWorkspaceError();
            }
        },

        syncCancelButton() {
            const button = this.$root?.querySelector?.('[data-payment-workspace-cancel]');

            if (button) {
                const visible = this.terminalCancelUrl !== '';
                button.hidden = ! visible;
                button.style.display = visible ? '' : 'none';
            }
        },

        syncPaymentLayer() {
            const rail = this.$root?.closest?.('.ops-review-rail');

            rail?.classList.toggle('ops-review-rail--payment-open', this.open);

            const modal = this.$root?.querySelector?.('[data-payment-workspace-modal]');
            if (modal) {
                modal.style.setProperty('display', this.open ? 'flex' : 'none');
            }
        },

        transactionBound() {
            return paymentWorkspaceIsTransactionBound(this.terminalPhase);
        },

        openWorkspace() {
            if (! this.transactionBound()) {
                this.amount = this.suggestedAmount;
                this.amountTouched = false;
                this.paidOn = String(config.paidOn ?? '');
            }

            this.paidDateOpen = false;
            this.open = true;
            this.syncPaymentLayer();
            // Default method is often keyed; mount secure fields without requiring a second Keyed click.
            // Re-check method/open after nextTick so a fast switch to cash/external does not get reset.
            if (this.method === 'keyed' && this.publicConfig) {
                this.$nextTick(() => {
                    if (this.open && this.method === 'keyed') {
                        // Automatic open must not surface the availability dialog.
                        void this.openKeyed({ showAvailabilityDialog: false });
                    }
                });
            }
        },

        pressAmount(key) {
            if (this.transactionBound()) {
                return;
            }

            const replace = ! this.amountTouched && key !== 'backspace';
            this.amount = nextPaymentAmount(this.amount, key, replace);
            this.amountTouched = true;
        },

        onAmountTyped(event) {
            if (this.transactionBound()) {
                return;
            }

            this.amountTouched = true;
            this.amount = normalizePaymentAmount(event?.target?.value ?? '');
        },

        pressAmountKey(event) {
            if (! this.open || this.transactionBound()) {
                return;
            }

            const tag = event.target?.tagName;
            if (tag === 'INPUT' || tag === 'TEXTAREA' || tag === 'SELECT') {
                if (! event.target?.hasAttribute?.('data-payment-workspace-amount')) {
                    return;
                }
            }

            if (event.key === 'Backspace') {
                event.preventDefault();
                this.pressAmount('backspace');

                return;
            }

            if (event.key === '.' || event.key === 'Decimal') {
                event.preventDefault();
                this.pressAmount('.');

                return;
            }

            if (/^\d$/.test(event.key)) {
                event.preventDefault();
                this.pressAmount(event.key);
            }
        },

        requestClose(event) {
            if (this.transactionBound()) {
                event?.preventDefault?.();

                return;
            }

            this.paidDateOpen = false;
            this.open = false;
            this.syncPaymentLayer();
        },

        paidDateLabel() {
            return paymentPaidDateLabel(this.paidOn, this.paidDateToday, this.paidDateTodayLabel);
        },

        togglePaidDate() {
            if (this.transactionBound()) {
                return;
            }

            this.calendarMonth = paymentCalendarMonth(this.paidOn || this.paidDateToday);
            this.paidDateOpen = ! this.paidDateOpen;
        },

        closePaidDate() {
            this.paidDateOpen = false;
        },

        calendarTitle() {
            return paymentCalendarTitle(this.calendarMonth);
        },

        calendarCells() {
            return paymentCalendarCells(this.calendarMonth, this.paidDateToday, this.paidOn);
        },

        canShiftCalendar(delta) {
            return shiftPaymentCalendarMonth(this.calendarMonth, delta, this.paidDateToday) !== this.calendarMonth;
        },

        shiftCalendar(delta) {
            this.calendarMonth = shiftPaymentCalendarMonth(this.calendarMonth, delta, this.paidDateToday);
        },

        choosePaidDate(iso) {
            if (! iso || iso > this.paidDateToday) {
                return;
            }

            this.paidOn = iso === this.paidDateToday ? '' : iso;
            this.paidDateOpen = false;
        },

        amountExceedsMax() {
            if (this.maxAmount == null) {
                return false;
            }

            const amount = Number.parseFloat(this.amount);
            const max = Number.parseFloat(this.maxAmount);

            return Number.isFinite(amount) && Number.isFinite(max) && amount > max + 0.00001;
        },

        amountCanSubmit() {
            const amount = Number.parseFloat(this.amount);
            if (this.collectibleCents !== null && this.collectibleCents < 1) {
                return false;
            }

            return Number.isFinite(amount) && amount > 0 && ! this.amountExceedsMax();
        },

        isLedgerMethod() {
            return this.method === 'cash' || this.manualMethods.some((method) => method.key === this.method);
        },

        stampWorkspaceAmount(form) {
            const input = form?.querySelector?.('[name="amount"]');
            if (input) {
                input.value = this.amount;
            }

            const manual = form?.querySelector?.('[name="payment_method"]');
            if (manual && this.isLedgerMethod()) {
                manual.value = this.method;
            }

            const paidAt = form?.querySelector?.('[name="paid_at"]');
            if (paidAt) {
                // Integrated reader/keyed captures ignore staff-selected dates server-side.
                paidAt.value = this.isLedgerMethod() && this.paidOn && this.paidOn !== this.paidDateToday
                    ? this.paidOn
                    : '';
            }
        },

        destroy() {
            this._terminalDestroyed = true;
            this.clearTerminalTimer();
            if (this._onPaymentSaveFailed) {
                window.removeEventListener('ark-workspace-modal-save-failed', this._onPaymentSaveFailed);
            }
            this.$root?.closest?.('.ops-review-rail')?.classList.remove('ops-review-rail--payment-open');
        },

        showTerminal(view) {
            if (! view) {
                this.clearTerminal();

                return;
            }

            this.terminalPhase = view.phase;
            this.terminalHeadline = view.headline;
            this.terminalNote = view.note;
            this.terminalDetail = view.detail;
            if (view.phase !== 'waiting' && view.phase !== 'processing') {
                this._cancelNotice = '';
            } else if (this._cancelNotice) {
                this.terminalDetail = this._cancelNotice;
            }
            this.terminalAmount = view.amount;
            this.terminalSpinning = view.spinning;
            this.terminalBlocksForm = view.blocksForm;
            this.terminalRefreshUrl = view.refreshUrl ?? '';
            this.terminalCancelUrl = view.cancelUrl ?? '';
            this.syncCancelButton();
            if (this.workspace && view.phase) {
                this.open = true;
                this.syncPaymentLayer();
            }
        },

        clearTerminal() {
            this.terminalPhase = '';
            this.terminalHeadline = '';
            this.terminalNote = '';
            this.terminalDetail = '';
            this.terminalAmount = '';
            this.terminalSpinning = false;
            this.terminalBlocksForm = false;
            this.terminalRefreshUrl = '';
            this.terminalCancelUrl = '';
            this._cancelNotice = '';
            this.syncCancelButton();
        },

        clearTerminalTimer() {
            if (this._terminalTimer) {
                clearTimeout(this._terminalTimer);
                this._terminalTimer = null;
            }
        },

        queueTerminalPoll() {
            if (this._terminalDestroyed) {
                return;
            }

            if (this.terminalPhase !== 'waiting' && this.terminalPhase !== 'processing') {
                return;
            }

            this.clearTerminalTimer();
            this._terminalTimer = setTimeout(() => {
                this.pollTerminal();
            }, 1500);
        },

        async pollTerminal() {
            if (this._terminalDestroyed || ! this.terminalRefreshUrl) {
                return;
            }

            try {
                const response = await fetch(this.terminalRefreshUrl, {
                    method: 'POST',
                    headers: {
                        'X-Requested-With': 'XMLHttpRequest',
                        Accept: 'application/json',
                        'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.content ?? '',
                    },
                });

                if (this._terminalDestroyed) {
                    return;
                }

                if (! response.ok) {
                    this.queueTerminalPoll();

                    return;
                }

                const body = await response.json();
                const next = applyTerminalPayment(body?.terminal);

                if (! next) {
                    this.queueTerminalPoll();

                    return;
                }

                const stillOpen = next.phase === 'waiting' || next.phase === 'processing';
                this.showTerminal(next);

                if (stillOpen) {
                    this.queueTerminalPoll();

                    return;
                }

                this.clearTerminalTimer();

                if (next.phase === 'reconciliation') {
                    return;
                }

                await new Promise((resolve) => setTimeout(resolve, 1200));

                if (! this._terminalDestroyed) {
                    await this.refreshTerminalRail();
                }
            } catch {
                if (! this._terminalDestroyed) {
                    this.queueTerminalPoll();
                }
            }
        },

        async cancelTerminal() {
            const url = this.terminalCancelUrl;

            if (url === '' || this.busy) {
                return;
            }

            this.clearTerminalTimer();
            this.busy = true;

            try {
                const response = await fetch(url, {
                    method: 'POST',
                    credentials: 'same-origin',
                    headers: {
                        'X-Requested-With': 'XMLHttpRequest',
                        Accept: 'application/json',
                        'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.content ?? '',
                    },
                });
                const body = await response.json().catch(() => null);
                const next = applyTerminalPayment(body?.terminal);

                if (response.ok && next?.phase === 'canceled') {
                    this.showTerminal(next);
                    await new Promise((resolve) => setTimeout(resolve, 900));

                    if (! this._terminalDestroyed && this.terminalPhase === 'canceled') {
                        await this.restorePaymentWorkspace();
                    }

                    return;
                }

                this._cancelNotice = body?.message || 'The reader could not be canceled. The payment is still with the customer.';

                if (next) {
                    this.showTerminal(next);
                }

                this.terminalDetail = this._cancelNotice;

                this.queueTerminalPoll();
            } catch {
                this.queueTerminalPoll();
            } finally {
                this.busy = false;
            }
        },

        async restorePaymentWorkspace() {
            const current = this.$root;
            const formsPresent = current?.querySelector?.('[data-payment-workspace-keypad]');

            if (formsPresent) {
                this.clearTerminal();

                return;
            }

            if (! current?.isConnected) {
                return;
            }

            const response = await fetch(window.location.href, {
                credentials: 'same-origin',
                cache: 'no-store',
                headers: { Accept: 'text/html' },
            });

            if (! response.ok) {
                this.clearTerminal();

                return;
            }

            const doc = new DOMParser().parseFromString(await response.text(), 'text/html');
            const fresh = doc.querySelector('[data-payment-workspace]');

            if (! fresh || ! current.isConnected) {
                this.clearTerminal();

                return;
            }

            window.Alpine?.destroyTree?.(current);
            const next = fresh.cloneNode(true);
            current.replaceWith(next);
            window.Alpine?.initTree?.(next);
        },

        async refreshTerminalRail() {
            const panel = this.$root?.querySelector?.('[data-terminal-payment]') ?? this.$root;
            let el = this.$root;

            while (el) {
                const data = window.Alpine?.$data?.(el);

                if (data && typeof data.refreshWorksheet === 'function') {
                    await data.refreshWorksheet(window.location.href, panel);

                    return;
                }

                el = el.parentElement;
            }
        },

        terminalMethodClass() {
            if (! this.methodAvailability?.terminal?.available) {
                return 'btn-outline-secondary opacity-50';
            }

            return this.method === 'terminal' ? 'btn-primary' : 'btn-outline-secondary';
        },

        keyedMethodClass() {
            if (! this.methodAvailability?.keyed?.available) {
                return 'btn-outline-secondary opacity-50';
            }

            return this.method === 'keyed' ? 'btn-primary' : 'btn-outline-secondary';
        },

        openAvailabilityDialog(kind) {
            const state = this.methodAvailability?.[kind] ?? {};
            const arkPay = this.methodAvailability?.ark_pay ?? {};
            const contextualArkPay = ['onboard', 'continue'].includes(state.action) && arkPay.show_cta;
            const troubleshooting = state.action === 'troubleshoot';

            this.availabilityDialogTitle = contextualArkPay
                ? (arkPay.title || 'Accept payments with ARK Pay')
                : (kind === 'terminal' ? 'Reader unavailable' : 'Keyed card unavailable');
            this.availabilityDialogBody = contextualArkPay
                ? (arkPay.body || state.message || '')
                : (state.message || arkPay.body || 'This payment method is not available right now.');
            this.availabilityDialogPrimaryLabel = arkPay.primary_label || 'Get started with ARK Pay';
            this.availabilityDialogPrimaryUrl = contextualArkPay && arkPay.primary_url ? arkPay.primary_url : null;
            this.availabilityDialogLearnMoreLabel = contextualArkPay ? (arkPay.learn_more_label || null) : null;
            this.availabilityDialogLearnMoreUrl = contextualArkPay && arkPay.learn_more_url ? arkPay.learn_more_url : null;
            this.availabilityDialogSecondaryLabel = troubleshooting
                ? 'Close'
                : (arkPay.secondary_label || 'Not now');
            this.availabilityDialogOpen = true;
        },

        closeAvailabilityDialog() {
            this.availabilityDialogOpen = false;
        },

        selectTerminal() {
            if (! this.methodAvailability?.terminal?.available) {
                this.openAvailabilityDialog('terminal');

                return;
            }

            this.method = 'terminal';
        },

        async selectKeyed() {
            if (! this.methodAvailability?.keyed?.available) {
                this.openAvailabilityDialog('keyed');

                return;
            }

            await this.openKeyed();
        },

        async openKeyed({ showAvailabilityDialog = true } = {}) {
            if (! this.methodAvailability?.keyed?.available) {
                if (showAvailabilityDialog) {
                    this.openAvailabilityDialog('keyed');
                }

                return;
            }

            this.method = 'keyed';
            this.cardError = '';
            this.cardReady = false;
            if (! await this.confirmCollectibleBalance()) {
                return;
            }
            if (this.publicConfig) {
                const generation = ++this._keyedMountGeneration;
                await this.$nextTick();
                if (! this.open || this.method !== 'keyed' || generation !== this._keyedMountGeneration) {
                    return;
                }
                await this.initializeCard(generation);
            }
        },

        selectProcessor(processor) {
            const next = this.processorPublicConfigs?.[processor] ?? null;
            this.publicConfig = next;
            this.cardReady = false;
            this.card = null;
            if (this.open && this.method === 'keyed' && this.publicConfig) {
                void this.initializeCard();
            }
        },

        async confirmCollectibleBalance() {
            const typedCents = Math.round(Number(this.amount || 0) * 100);
            if ((this.collectibleCents !== null && this.collectibleCents < 1) || typedCents < 1) {
                this.cardError = 'Nothing is due. Card entry stays closed.';
                this.cardReady = false;
                return false;
            }
            if (! this.balanceUrl) {
                return true;
            }
            try {
                const response = await fetch(this.balanceUrl, {
                    headers: { Accept: 'application/json' },
                    credentials: 'same-origin',
                });
                if (! response.ok) {
                    this.cardError = 'The current balance could not be confirmed. Refresh before collecting payment.';
                    return false;
                }
                const body = await response.json();
                const current = Number(body.collectible_cents ?? 0);
                this.collectibleCents = current;
                if (current < 1 || typedCents > current || Number(body.estimate_version || 0) !== this.estimateVersion) {
                    this.cardError = current < 1
                        ? 'Nothing is due. Refresh to see the current balance.'
                        : 'The collectible balance changed. Refresh to use the current amount of $' + (current / 100).toFixed(2) + '.';
                    this.cardReady = false;
                    window.location.reload();
                    return false;
                }
            } catch {
                this.cardError = 'The current balance could not be confirmed. Refresh before collecting payment.';
                return false;
            }

            return true;
        },

        async initializeCard(generation = null) {
            if (! await this.confirmCollectibleBalance()) {
                return;
            }
            if (! usesSquareWebPaymentsConfig(this.publicConfig) && ! usesHostedElementsConfig(this.publicConfig)) {
                this.cardError = 'Card entry is not configured.';
                return;
            }

            const mountGeneration = generation ?? ++this._keyedMountGeneration;
            this.cardReady = false;

            const run = async () => {
                if (! this.open || this.method !== 'keyed' || mountGeneration !== this._keyedMountGeneration) {
                    return;
                }

                const previous = this.card;
                this.card = null;

                try {
                    const card = await initializeKeyedCardForm({
                        publicConfig: this.publicConfig,
                        containerId: this.cardContainerId,
                        existingCard: previous,
                    });
                    if (! this.open || this.method !== 'keyed' || mountGeneration !== this._keyedMountGeneration) {
                        try {
                            await card?.destroy?.();
                        } catch {
                            // ignore stale mount cleanup
                        }

                        return;
                    }
                    this.card = card;
                    this.cardReady = Boolean(this.card);
                    this.cardError = '';
                } catch (e) {
                    if (! this.open || this.method !== 'keyed' || mountGeneration !== this._keyedMountGeneration) {
                        return;
                    }
                    this.card = null;
                    this.cardReady = false;
                    this.cardError = e?.message === 'hosted_elements_adapter_missing'
                        ? 'Card entry is not available for this payment processor.'
                        : 'Card form could not load.';
                }
            };

            // Keep the chain alive after failures so later mounts still serialize.
            this._keyedMountChain = this._keyedMountChain.then(run, run);
            this._keyedMountInFlight = this._keyedMountChain;
            await this._keyedMountInFlight;
        },

        async submitWorkspace(event) {
            const form = paymentFormFromEvent(event);

            this.stampWorkspaceAmount(form);

            if (this.method === 'terminal' || this.method === 'keyed') {
                await this.prepareAndSubmit(event);

                return;
            }

            const confirmed = form?.querySelector?.('[name="deposit_confirmed"]');
            if (confirmed) {
                confirmed.value = '1';
            }

            this.busy = true;

            try {
                let el = event?.target;
                while (el) {
                    const data = window.Alpine?.$data?.(el);
                    if (data && data !== this && typeof data.submitWorksheetForm === 'function') {
                        const result = await data.submitWorksheetForm(event);
                        const failure = this.paymentWorkspaceErrorText();
                        if (failure) {
                            this.cardError = this.cardError || failure;
                            this.absorbWorkspaceFailure();
                        } else if (result) {
                            this.open = false;
                        } else {
                            this.absorbWorkspaceFailure();
                        }

                        return;
                    }
                    el = el.parentElement;
                }

                form?.submit();
            } finally {
                this.busy = false;
            }
        },

        async submitTerminalCapture(form) {
            if (! form?.action) {
                this.clearTerminal();
                this.cardError = 'The reader did not take the payment.';

                return;
            }

            const response = await fetch(form.action, {
                method: 'POST',
                body: new FormData(form),
                credentials: 'same-origin',
                headers: {
                    'X-Requested-With': 'XMLHttpRequest',
                    Accept: 'application/json',
                    'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.content ?? '',
                },
            });
            const body = await response.json().catch(() => null);
            const next = applyTerminalPayment(body?.terminal);

            if (! response.ok || ! next) {
                this.clearTerminal();
                this.cardError = body?.message || 'The reader did not take the payment.';

                return;
            }

            this.showTerminal(next);

            if (next.phase === 'waiting' || next.phase === 'processing') {
                this.queueTerminalPoll();

                return;
            }

            if (next.phase === 'reconciliation') {
                return;
            }

            await new Promise((resolve) => setTimeout(resolve, 1200));

            if (! this._terminalDestroyed) {
                this.clearTerminal();
                await this.refreshTerminalRail();
            }
        },

        async prepareAndSubmit(event) {
            if (this.method === 'terminal' && ! this.selectedReader()) {
                this.cardError = 'Choose a reader.';

                return;
            }

            this.busy = true;
            this.cardError = '';
            const form = paymentFormFromEvent(event);

            if (this.method === 'terminal') {
                this.showTerminal(presentingTerminalPayment(form?.querySelector?.('input[name="amount"]')?.value ?? ''));
            }

            try {
                if (this.method === 'keyed' && this.publicConfig) {
                    if (! await this.confirmCollectibleBalance()) {
                        this.busy = false;
                        return;
                    }
                    if (this._keyedMountInFlight) {
                        await this._keyedMountInFlight;
                    }
                    // Re-check after any mount wait — method/close can change during fallback init.
                    if (! this.open || this.method !== 'keyed') {
                        this.busy = false;
                        return;
                    }
                    if (! this.cardReady || ! this.card) {
                        await this.initializeCard();
                    }
                    if (! this.open || this.method !== 'keyed') {
                        this.busy = false;
                        return;
                    }
                    if (! this.cardReady || ! this.card) {
                        this.cardError = 'Card form is not ready.';
                        this.busy = false;
                        return;
                    }
                    const tokenResult = await this.card.tokenize();
                    if (! this.open || this.method !== 'keyed') {
                        this.sourceToken = '';
                        this.busy = false;
                        return;
                    }
                    if (tokenResult.status !== 'OK' || ! tokenResult.token) {
                        this.cardError = tokenResult.errors?.[0]?.message || 'Card could not be tokenized.';
                        this.busy = false;
                        return;
                    }
                    this.sourceToken = tokenResult.token;
                } else if (this.method === 'keyed' && ! this.publicConfig) {
                    // Stub / non-Square transport: placeholder token for local seam tests only.
                    this.sourceToken = this.sourceToken || 'tok_stub_phase1';
                } else {
                    this.sourceToken = '';
                }

                if (! this.open) {
                    this.sourceToken = '';
                    this.busy = false;
                    return;
                }

                stampPaymentCaptureFields(form, this);

                if (this.method === 'terminal') {
                    await this.submitTerminalCapture(form);

                    return;
                }

                // Walk up to the RO worksheet Alpine scope (nested x-data).
                const alpine = globalThis.window?.Alpine ?? globalThis.Alpine;
                let el = event?.target;
                let submitted = false;
                while (el) {
                    const data = alpine?.$data?.(el);
                    if (data && typeof data.submitWorksheetForm === 'function') {
                        const result = await data.submitWorksheetForm(event);
                        if (! result || this.paymentWorkspaceErrorText()) {
                            this.absorbWorkspaceFailure();
                        }
                        submitted = true;
                        break;
                    }
                    el = el.parentElement;
                }
                if (! submitted && typeof event?.target?.submit === 'function') {
                    event.target.submit();
                }
            } catch {
                this.cardError = 'Payment could not start.';
                if (this.method === 'terminal') {
                    this.clearTerminal();
                }
            } finally {
                this.busy = false;
            }
        },
    };
}

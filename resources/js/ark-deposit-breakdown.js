let activeOverlay = null;

function formatDepositCents(cents) {
    return new Intl.NumberFormat('en-US', {
        style: 'currency',
        currency: 'USD',
    }).format(cents / 100);
}

function syncDepositAmountFields(repairOrderId, cents) {
    document.querySelectorAll(`[data-suggested-deposit-amount="${repairOrderId}"]`).forEach((element) => {
        element.textContent = formatDepositCents(cents);
    });
}

function initDepositBreakdownDialog(mount) {
    const dialog = mount.querySelector('[data-deposit-breakdown-dialog]');

    if (! dialog) {
        return;
    }

    const repairOrderId = dialog.dataset.repairOrderId;
    const totalElement = dialog.querySelector('[data-deposit-breakdown-total]');
    const checkboxes = dialog.querySelectorAll('[data-deposit-line-checkbox]');

    const recalculate = () => {
        let totalCents = 0;

        checkboxes.forEach((checkbox) => {
            if (! checkbox.checked) {
                checkbox.closest('tr')?.classList.add('opacity-50');

                return;
            }

            checkbox.closest('tr')?.classList.remove('opacity-50');
            totalCents += Number.parseInt(checkbox.dataset.amountCents || '0', 10);
        });

        if (totalElement) {
            totalElement.textContent = formatDepositCents(totalCents);
        }

        if (repairOrderId) {
            syncDepositAmountFields(repairOrderId, totalCents);
        }
    };

    checkboxes.forEach((checkbox) => {
        checkbox.addEventListener('change', recalculate);
    });

    dialog.querySelector('[data-deposit-request-suggested]')?.addEventListener('click', (event) => {
        const button = event.currentTarget;
        const form = button.closest('form');
        const amount = button.getAttribute('data-suggested-amount') || '';
        const previewTotal = dialog.querySelector('[data-deposit-breakdown-total]')?.textContent || '';
        const previewAmount = previewTotal.replace(/[^0-9.]/g, '');

        if (! form) {
            return;
        }

        const action = form.querySelector('[name="deposit_action"]');
        const requested = form.querySelector('[name="requested_deposit"]');

        if (action) {
            action.value = 'custom_fixed';
            action.dispatchEvent(new Event('change', { bubbles: true }));
        }

        if (requested) {
            requested.value = previewAmount || amount;
        }

        form.requestSubmit();
    });

    recalculate();
}

function depositOverlay() {
    let overlay = document.getElementById('ops-deposit-breakdown-overlay');

    if (! overlay) {
        overlay = document.createElement('div');
        overlay.id = 'ops-deposit-breakdown-overlay';
        overlay.className = 'ops-deposit-breakdown-modal';
        overlay.setAttribute('aria-hidden', 'true');
        overlay.innerHTML = `
            <button type="button" class="ops-deposit-breakdown-modal__backdrop" data-ops-deposit-breakdown-close aria-label="Close deposit breakdown"></button>
            <div data-deposit-breakdown-mount></div>
        `;
        document.body.appendChild(overlay);
    }

    return overlay;
}

function closeDepositBreakdown() {
    const overlay = document.getElementById('ops-deposit-breakdown-overlay');

    if (! overlay) {
        return;
    }

    overlay.classList.remove('is-open');
    overlay.setAttribute('aria-hidden', 'true');
    overlay.querySelector('[data-deposit-breakdown-mount]')?.replaceChildren();
    document.body.classList.remove('ops-deposit-modal-open');
    activeOverlay = null;
}

function openDepositBreakdown(templateId) {
    const template = document.getElementById(templateId);

    if (! template || ! (template instanceof HTMLTemplateElement)) {
        return;
    }

    const overlay = depositOverlay();
    const mount = overlay.querySelector('[data-deposit-breakdown-mount]');

    if (! mount) {
        return;
    }

    mount.replaceChildren(template.content.cloneNode(true));
    if (window.Alpine?.initTree) {
        window.Alpine.initTree(mount);
    }
    initDepositBreakdownDialog(mount);
    overlay.classList.add('is-open');
    overlay.setAttribute('aria-hidden', 'false');
    document.body.classList.add('ops-deposit-modal-open');
    activeOverlay = overlay;

    mount.querySelector('[data-ops-deposit-breakdown-close]')?.focus();
}

export function initDepositBreakdowns() {
    document.addEventListener('click', (event) => {
        const manageTrigger = event.target.closest('[data-ops-deposit-manage-open]');

        if (manageTrigger) {
            event.preventDefault();
            openDepositBreakdown(manageTrigger.getAttribute('data-ops-deposit-manage-open'));

            return;
        }

        const openTrigger = event.target.closest('[data-ops-deposit-breakdown-open]');

        if (openTrigger) {
            event.preventDefault();
            openDepositBreakdown(openTrigger.getAttribute('data-ops-deposit-breakdown-open'));

            return;
        }

        if (event.target.closest('[data-ops-deposit-breakdown-close], [data-ops-deposit-manage-close]')) {
            event.preventDefault();
            closeDepositBreakdown();
        }
    });

    document.addEventListener('keydown', (event) => {
        if (event.key === 'Escape' && activeOverlay?.classList.contains('is-open')) {
            closeDepositBreakdown();
        }
    });
}

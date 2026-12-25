let activeOverlay = null;

function formatDepositCents(cents) {
    return new Intl.NumberFormat('en-US', {
        style: 'currency',
        currency: 'USD',
    }).format(cents / 100);
}

function selectedAction(dialog) {
    return dialog.querySelector('[name="deposit_mode_choice"]:checked')?.value
        || dialog.querySelector('[data-deposit-action-field]')?.value
        || 'shop';
}

function linePercent(checkbox, action, dialog) {
    if (action === 'custom_percent') {
        if (checkbox.dataset.lineKind === 'part') {
            return Math.max(0, Math.min(100, Number(dialog.querySelector('[data-deposit-parts-percent]')?.value || 0)));
        }

        const laborPercent = Math.max(0, Math.min(100, Number(dialog.querySelector('[data-deposit-labor-percent]')?.value || 0)));
        if (checkbox.dataset.category === 'diagnostic' && laborPercent <= 0) {
            return Math.max(0, Math.min(100, Number(checkbox.dataset.percent || 0)));
        }

        return laborPercent;
    }

    return Math.max(0, Math.min(100, Number(checkbox.dataset.percent || 0)));
}

function lineAmountCents(checkbox, action, dialog) {
    const sell = Number.parseInt(checkbox.dataset.sellCents || '0', 10);
    const tax = checkbox.dataset.includeTaxAndFees === '1' ? Number.parseInt(checkbox.dataset.taxCents || '0', 10) : 0;
    const fee = checkbox.dataset.includeTaxAndFees === '1' ? Number.parseInt(checkbox.dataset.feeCents || '0', 10) : 0;
    const basis = Math.max(0, sell + tax + fee);
    const percent = linePercent(checkbox, action, dialog);

    return Math.round(basis * (percent / 100));
}

function initDepositBreakdownDialog(mount) {
    const dialog = mount.querySelector('[data-deposit-breakdown-dialog]');

    if (! dialog) {
        return;
    }

    const form = dialog.querySelector('[data-deposit-manage-editor]') || dialog;
    const totalElement = dialog.querySelector('[data-deposit-breakdown-total]');
    const requestAmount = dialog.querySelector('[data-deposit-request-amount]');
    const requestVerb = dialog.querySelector('[data-deposit-request-verb]');
    const requestButton = dialog.querySelector('[data-deposit-request-suggested]');
    const saveButton = dialog.querySelector('[data-deposit-save]');
    const intentField = dialog.querySelector('[data-deposit-intent]');
    const actionField = dialog.querySelector('[data-deposit-action-field]');
    const checkboxes = dialog.querySelectorAll('[data-deposit-line-checkbox]');

    const recalculate = () => {
        const action = selectedAction(dialog);
        let totalCents = 0;

        checkboxes.forEach((checkbox) => {
            const amountCents = checkbox.checked ? lineAmountCents(checkbox, action, dialog) : 0;
            checkbox.closest('tr')?.classList.toggle('opacity-50', ! checkbox.checked);
            const amountCell = checkbox.closest('tr')?.querySelector('[data-deposit-line-amount]');
            if (amountCell) {
                amountCell.textContent = formatDepositCents(amountCents);
            }
            totalCents += amountCents;
        });

        if (action === 'custom_fixed') {
            const fixed = Math.max(0, Math.round(Number(dialog.querySelector('[data-deposit-fixed-amount]')?.value || 0) * 100));
            totalCents = totalCents > 0 ? fixed : 0;
        }

        if (action === 'waive') {
            totalCents = 0;
        }

        if (totalElement) {
            totalElement.textContent = formatDepositCents(totalCents);
        }

        if (requestAmount) {
            requestAmount.textContent = formatDepositCents(totalCents);
        }

        if (requestVerb) {
            requestVerb.textContent = requestButton?.getAttribute('data-deposit-requested') === '1'
                ? 'Update Deposit'
                : 'Request Deposit';
        }

        if (requestButton) {
            requestButton.hidden = action === 'waive' || totalCents <= 0;
            requestButton.setAttribute('data-suggested-amount', (totalCents / 100).toFixed(2));
        }

        if (saveButton) {
            saveButton.textContent = action === 'waive' ? 'Waive Deposit' : 'Save Changes';
        }

        if (actionField) {
            actionField.value = action === 'shop' ? 'shop' : action;
        }
    };

    checkboxes.forEach((checkbox) => {
        checkbox.addEventListener('change', recalculate);
    });

    dialog.querySelectorAll('[name="deposit_mode_choice"], [data-deposit-parts-percent], [data-deposit-labor-percent], [data-deposit-fixed-amount]').forEach((input) => {
        input.addEventListener('input', recalculate);
        input.addEventListener('change', recalculate);
    });

    form.addEventListener('submit', () => {
        if (intentField && intentField.value !== 'request') {
            intentField.value = 'save';
        }
        if (actionField) {
            actionField.value = selectedAction(dialog);
        }
    });

    requestButton?.addEventListener('click', (event) => {
        event.preventDefault();
        const amount = requestButton.getAttribute('data-suggested-amount') || '';
        const requested = dialog.querySelector('[name="requested_deposit"]');

        if (intentField) {
            intentField.value = 'request';
        }

        if (actionField) {
            actionField.value = selectedAction(dialog) === 'custom_fixed' ? 'custom_fixed' : selectedAction(dialog);
        }

        if (requested) {
            requested.value = amount;
        } else {
            const hiddenAmount = document.createElement('input');
            hiddenAmount.type = 'hidden';
            hiddenAmount.name = 'requested_deposit';
            hiddenAmount.value = amount;
            form.appendChild(hiddenAmount);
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
            <button type="button" class="ops-deposit-breakdown-modal__backdrop" data-ops-deposit-breakdown-close aria-label="Close deposit manager"></button>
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
        const manageTrigger = event.target.closest('[data-ops-deposit-manage-open], [data-ops-deposit-breakdown-open]');

        if (manageTrigger) {
            event.preventDefault();
            const templateId = manageTrigger.getAttribute('data-ops-deposit-manage-open')
                || manageTrigger.getAttribute('data-ops-deposit-breakdown-open');
            const manageId = templateId?.replace('deposit-breakdown-template-', 'deposit-manage-template-') || templateId;
            openDepositBreakdown(document.getElementById(manageId) ? manageId : templateId);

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

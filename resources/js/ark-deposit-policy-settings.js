export function arkDepositPolicySettings(config = {}) {
    return {
        depositEnabled: Boolean(config.depositEnabled),
        depositIncludeDiagnostics: Boolean(config.depositIncludeDiagnostics),
        policyMode: config.policyMode || 'manual',
        amountKind: config.amountKind === 'fixed' ? 'fixed' : 'percent',
        partsPercent: Number(config.partsPercent || 0),
        laborPercent: Number(config.laborPercent || 0),
        fixedAmount: Number(config.fixedAmount || 0),
        includeTaxAndFees: Boolean(config.includeTaxAndFees),
        minApprovedParts: Number(config.minApprovedParts || 0),
        minApprovedRepair: Number(config.minApprovedRepair || 0),
        minDeposit: Number(config.minDeposit || 0),
        maxDeposit: Number(config.maxDeposit || 0),
        previewParts: Number(config.previewParts || 0),
        previewLabor: Number(config.previewLabor || 0),
        previewPartsTax: Number(config.previewPartsTax || 0),
        previewPartsFees: Number(config.previewPartsFees || 0),
        previewLaborTax: Number(config.previewLaborTax || 0),
        previewLaborFees: Number(config.previewLaborFees || 0),
        money(cents) {
            return new Intl.NumberFormat('en-US', { style: 'currency', currency: 'USD' }).format((cents || 0) / 100);
        },
        preview() {
            const partsCents = Math.max(0, Math.round(Number(this.previewParts || 0) * 100));
            const laborCents = Math.max(0, Math.round(Number(this.previewLabor || 0) * 100));
            const partsTaxCents = Math.max(0, Math.round(Number(this.previewPartsTax || 0) * 100));
            const partsFeeCents = Math.max(0, Math.round(Number(this.previewPartsFees || 0) * 100));
            const laborTaxCents = Math.max(0, Math.round(Number(this.previewLaborTax || 0) * 100));
            const laborFeeCents = Math.max(0, Math.round(Number(this.previewLaborFees || 0) * 100));
            const taxAndFeeCents = partsTaxCents + partsFeeCents + laborTaxCents + laborFeeCents;
            const totalCents = partsCents + laborCents + taxAndFeeCents;
            const minRepair = Math.max(0, Math.round(Number(this.minApprovedRepair || 0) * 100));
            const minParts = Math.max(0, Math.round(Number(this.minApprovedParts || 0) * 100));
            const minDeposit = Math.max(0, Math.round(Number(this.minDeposit || 0) * 100));
            const maxDeposit = Math.max(0, Math.round(Number(this.maxDeposit || 0) * 100));

            if (this.policyMode === 'none') {
                return { depositCents: 0, remainingCents: totalCents, totalCents };
            }
            if (minRepair > 0 && totalCents < minRepair) {
                return { depositCents: 0, remainingCents: totalCents, totalCents };
            }

            let partsBase = partsCents;
            if (minParts > 0 && partsCents < minParts) {
                partsBase = 0;
            }
            let laborBase = laborCents;
            if (this.includeTaxAndFees && taxAndFeeCents > 0 && (partsCents + laborCents) > 0) {
                const partsShare = Math.round(taxAndFeeCents * (partsCents / (partsCents + laborCents)));
                partsBase += partsShare;
                laborBase += taxAndFeeCents - partsShare;
            }

            let amount = 0;
            if (this.amountKind === 'fixed') {
                amount = Math.max(0, Math.round(Number(this.fixedAmount || 0) * 100));
                if (partsBase <= 0 && laborBase <= 0 && totalCents <= 0) {
                    amount = 0;
                }
            } else {
                amount = Math.round(partsBase * (Math.max(0, Math.min(100, Number(this.partsPercent || 0))) / 100))
                    + Math.round(laborBase * (Math.max(0, Math.min(100, Number(this.laborPercent || 0))) / 100));
            }

            if (amount <= 0) {
                return { depositCents: 0, remainingCents: totalCents, totalCents };
            }
            if (minDeposit > 0) {
                amount = Math.max(amount, minDeposit);
            }
            if (maxDeposit > 0) {
                amount = Math.min(amount, maxDeposit);
            }
            amount = Math.min(amount, totalCents);

            return { depositCents: amount, remainingCents: Math.max(0, totalCents - amount), totalCents };
        },
        previewTotalLabel() {
            return this.money(this.preview().totalCents);
        },
        previewDepositLabel() {
            return this.money(this.preview().depositCents);
        },
        previewRemainingLabel() {
            return this.money(this.preview().remainingCents);
        },
        previewExplanation() {
            if (this.policyMode === 'none') {
                return 'Deposit collection is disabled.';
            }
            if (this.amountKind === 'fixed') {
                return 'A fixed-dollar deposit applies when the eligible base is greater than zero, then stays within the repair total and any maximum.';
            }

            const taxNote = this.includeTaxAndFees
                ? ' Taxes and fees are included in the repair total and allocated across the parts and labor bases.'
                : ' Taxes and fees stay in the repair total and outside the percentage bases.';

            return `${Number(this.partsPercent || 0)}% of parts and ${Number(this.laborPercent || 0)}% of labor.${taxNote}`;
        },
    };
}

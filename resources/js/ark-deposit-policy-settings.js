export function arkDepositPolicySettings(config = {}) {
    return {
        depositEnabled: Boolean(config.depositEnabled),
        depositIncludeDiagnostics: Boolean(config.depositIncludeDiagnostics),
        policyMode: config.policyMode || 'manual',
        amountKind: config.amountKind || 'percent',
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
        previewTaxFees: Number(config.previewTaxFees || 0),
        money(cents) {
            return new Intl.NumberFormat('en-US', { style: 'currency', currency: 'USD' }).format((cents || 0) / 100);
        },
        preview() {
            const partsCents = Math.max(0, Math.round(Number(this.previewParts || 0) * 100));
            const laborCents = Math.max(0, Math.round(Number(this.previewLabor || 0) * 100));
            const taxFeesCents = this.includeTaxAndFees
                ? Math.max(0, Math.round(Number(this.previewTaxFees || 0) * 100))
                : 0;
            const totalCents = partsCents + laborCents + taxFeesCents;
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
            if (this.includeTaxAndFees && taxFeesCents > 0) {
                if (Number(this.laborPercent || 0) <= 0 || laborCents <= 0) {
                    partsBase += taxFeesCents;
                } else if (partsCents + laborCents > 0) {
                    const partsShare = Math.round(taxFeesCents * (partsCents / (partsCents + laborCents)));
                    partsBase += partsShare;
                    laborBase += taxFeesCents - partsShare;
                }
            }
            let amount = 0;
            if (this.amountKind === 'fixed') {
                amount = Math.max(0, Math.round(Number(this.fixedAmount || 0) * 100));
                if (partsBase <= 0 && laborBase <= 0) {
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
        previewDepositLabel() {
            return this.money(this.preview().depositCents);
        },
        previewRemainingLabel() {
            return this.money(this.preview().remainingCents);
        },
        previewExplanation() {
            if (this.policyMode === 'none') {
                return 'Deposit collection is disabled. The preview shows no suggested or required deposit.';
            }
            if (this.policyMode === 'manual') {
                return 'Staff request the suggested deposit. Manual collection uses the same calculation rules as automatic collection.';
            }
            if (this.amountKind === 'fixed') {
                return 'A fixed-dollar deposit is collected when the eligible approved base is greater than zero, then limited by the approved total and any maximum.';
            }

            const taxNote = this.includeTaxAndFees
                ? ' Live repair orders also add applicable taxes and fees to the included bases.'
                : ' Taxes and fees stay outside the percentage bases unless advanced settings include them.';

            return `This preview uses ${Number(this.partsPercent || 0)}% of approved parts and ${Number(this.laborPercent || 0)}% of approved labor.${taxNote} A minimum deposit never creates a required deposit when the eligible base is zero.`;
        },
    };
}

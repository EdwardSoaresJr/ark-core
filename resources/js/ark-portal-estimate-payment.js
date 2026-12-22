export function arkPortalEstimatePaymentGate() {
    return {
        open: false,
        openPayment() {
            this.open = true;
            this.$nextTick(() => {
                window.dispatchEvent(new CustomEvent('portal-estimate-pay-open'));
                document.getElementById('portal-estimate-deposit')?.scrollIntoView({ behavior: 'smooth', block: 'start' });
            });
        },
    };
}

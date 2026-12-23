export function arkDepositLinkActions(config = {}) {
    return {
        copying: false,
        copied: false,
        sending: false,
        failed: false,
        message: '',
        async copyLink() {
            if (! config.canCopy) {
                this.failed = true;
                this.message = config.linkBlockReason || 'Payment link unavailable.';

                return;
            }

            this.copying = true;
            this.failed = false;
            this.message = '';
            this.copied = false;

            try {
                const response = await fetch(config.copyUrl, {
                    headers: {
                        Accept: 'application/json',
                        'X-Requested-With': 'XMLHttpRequest',
                    },
                    credentials: 'same-origin',
                });
                const payload = await response.json().catch(() => ({}));

                if (! response.ok) {
                    throw new Error(payload.message || 'Could not create payment link.');
                }

                if (! navigator.clipboard || typeof navigator.clipboard.writeText !== 'function') {
                    throw new Error('Clipboard is not available in this browser.');
                }

                await navigator.clipboard.writeText(payload.url);
                this.copied = true;
                this.message = `Payment link copied for ${payload.amount_display || 'the requested deposit'}. The customer was not notified.`;
                setTimeout(() => {
                    this.copied = false;
                }, 2500);
            } catch (exception) {
                this.failed = true;
                this.message = exception?.message || 'Could not copy payment link.';
            } finally {
                this.copying = false;
            }
        },
        async sendLink(delivery) {
            if (this.sending) {
                return;
            }

            this.sending = true;
            this.failed = false;
            this.message = '';

            try {
                const response = await fetch(config.sendUrl, {
                    method: 'POST',
                    headers: {
                        Accept: 'application/json',
                        'Content-Type': 'application/json',
                        'X-CSRF-TOKEN': config.csrf,
                        'X-Requested-With': 'XMLHttpRequest',
                    },
                    credentials: 'same-origin',
                    body: JSON.stringify({
                        amount: config.amount,
                        delivery,
                    }),
                });
                const payload = await response.json().catch(() => ({}));

                if (! response.ok) {
                    throw new Error(payload.message || 'Payment link could not be sent.');
                }

                this.message = delivery === 'email'
                    ? 'Payment link emailed. Payment has not been collected.'
                    : 'Payment link sent. Payment has not been collected.';
            } catch (exception) {
                this.failed = true;
                this.message = exception?.message || 'Payment link could not be sent.';
            } finally {
                this.sending = false;
            }
        },
    };
}

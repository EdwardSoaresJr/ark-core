/**
 * Customer / Team / All Activity mode switch for the RO Communications tab.
 * Keeps drafts separate so an internal note never lands in the customer composer.
 */
export function arkRoCommsModes(initialMode = 'customer') {
    const mode = ['customer', 'team', 'all'].includes(initialMode) ? initialMode : 'customer';

    return {
        mode,
        customerDraft: '',
        teamDraft: '',

        init() {
            this.$nextTick(() => this.focusTargetMessage());
            window.addEventListener('ark:ro-comms-tab-loaded', () => this.focusTargetMessage());
        },

        setMode(next) {
            if (! ['customer', 'team', 'all'].includes(next) || next === this.mode) {
                return;
            }

            const teamBody = this.$root?.querySelector?.('[data-ro-team-note-body]');
            if (this.mode === 'team' && teamBody) {
                this.teamDraft = teamBody.value ?? '';
            }

            this.mode = next;
            this.$root?.setAttribute?.('data-comms-mode', next);

            this.$nextTick(() => {
                const restored = this.$root?.querySelector?.('[data-ro-team-note-body]');
                if (next === 'team' && restored && this.teamDraft !== '') {
                    restored.value = this.teamDraft;
                    restored.dispatchEvent(new Event('input', { bubbles: true }));
                }
            });
        },

        focusTargetMessage() {
            const root = this.$root;
            if (! root) {
                return;
            }

            const focusId = root.getAttribute('data-focus-message-id');
            if (! focusId) {
                return;
            }

            const target = root.querySelector(`[data-message-id="${focusId}"]`)
                || document.getElementById(`msg-${focusId}`);
            if (! target) {
                return;
            }

            target.scrollIntoView({ block: 'center', behavior: 'smooth' });
            target.classList.add('border', 'border-azure', 'rounded');
            window.setTimeout(() => target.classList.remove('border', 'border-azure', 'rounded'), 4000);
        },
    };
}

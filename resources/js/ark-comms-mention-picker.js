/**
 * Compact @mention picker for staff-only internal notes.
 * Loads eligible staff once, filters as the advisor types after `@`.
 */
export function arkCommsMentionPicker(staffUrl) {
    return {
        staffUrl,
        staff: [],
        selected: [],
        body: '',
        open: false,
        query: '',
        activeIndex: 0,
        loaded: false,
        mentionStart: -1,

        async load() {
            if (this.loaded || ! this.staffUrl) {
                return;
            }

            this.loaded = true;

            try {
                const response = await fetch(this.staffUrl, {
                    headers: { Accept: 'application/json' },
                    credentials: 'same-origin',
                });

                if (response.ok) {
                    this.staff = (await response.json()).staff ?? [];
                }
            } catch (error) {
                this.staff = [];
            }
        },

        get filtered() {
            const q = this.query.trim().toLowerCase();
            const selectedIds = new Set(this.selected.map((person) => person.id));

            return this.staff
                .filter((person) => ! selectedIds.has(person.id))
                .filter((person) => {
                    if (q === '') {
                        return true;
                    }

                    return String(person.name ?? '').toLowerCase().includes(q)
                        || String(person.reason ?? '').toLowerCase().includes(q);
                })
                .slice(0, 8);
        },

        onInput() {
            const el = this.$refs.body;
            const caret = el?.selectionStart ?? this.body.length;
            const before = this.body.slice(0, caret);
            const match = before.match(/(^|[\s([{])@([^\s@]*)$/);

            if (! match) {
                this.open = false;
                this.query = '';
                this.mentionStart = -1;

                return;
            }

            this.mentionStart = caret - match[2].length - 1;
            this.query = match[2];
            this.open = true;
            this.activeIndex = 0;
            this.load();
        },

        onKeydown(event) {
            if (! this.open) {
                return;
            }

            if (event.key === 'ArrowDown') {
                event.preventDefault();
                this.activeIndex = Math.min(this.activeIndex + 1, Math.max(this.filtered.length - 1, 0));

                return;
            }

            if (event.key === 'ArrowUp') {
                event.preventDefault();
                this.activeIndex = Math.max(this.activeIndex - 1, 0);

                return;
            }

            if (event.key === 'Enter' || event.key === 'Tab') {
                const person = this.filtered[this.activeIndex];

                if (person) {
                    event.preventDefault();
                    this.choose(person);
                }

                return;
            }

            if (event.key === 'Escape') {
                event.preventDefault();
                this.open = false;
            }
        },

        choose(person) {
            if (! person || this.selected.some((row) => row.id === person.id)) {
                this.open = false;

                return;
            }

            const el = this.$refs.body;
            const caret = el?.selectionStart ?? this.body.length;
            const start = this.mentionStart >= 0 ? this.mentionStart : caret;
            const before = this.body.slice(0, start);
            const after = this.body.slice(caret);
            const insert = `@${person.name} `;

            this.body = `${before}${insert}${after}`;
            this.selected = [...this.selected, { id: person.id, name: person.name, reason: person.reason ?? null }];
            this.open = false;
            this.query = '';
            this.mentionStart = -1;

            this.$nextTick(() => {
                if (! el) {
                    return;
                }

                const pos = before.length + insert.length;
                el.focus();
                el.setSelectionRange(pos, pos);
            });
        },

        remove(id) {
            this.selected = this.selected.filter((person) => person.id !== id);
        },
    };
}

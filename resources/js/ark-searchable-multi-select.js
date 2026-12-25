export function arkSearchableMultiSelect(config = {}) {
    const options = Array.isArray(config.options) ? config.options : [];
    const selected = Array.isArray(config.selected) ? config.selected.map(String) : [];

    return {
        open: false,
        query: '',
        activeIndex: 0,
        options,
        selected,
        init() {
            this.syncInputs();
            this.$watch('selected', () => this.syncInputs());
        },
        syncInputs() {
            const root = this.$root.querySelector('[data-searchable-multi-select-inputs]');
            if (! root) {
                return;
            }

            const name = root.getAttribute('data-name');
            root.replaceChildren();
            if (this.selected.length === 0) {
                const input = document.createElement('input');
                input.type = 'hidden';
                input.name = `${name}[]`;
                input.value = '';
                input.disabled = true;
                root.appendChild(input);

                return;
            }

            this.selected.forEach((key) => {
                const input = document.createElement('input');
                input.type = 'hidden';
                input.name = `${name}[]`;
                input.value = key;
                root.appendChild(input);
            });
        },
        get filtered() {
            const needle = this.query.trim().toLowerCase();

            if (needle === '') {
                return this.options;
            }

            return this.options.filter((option) => String(option.name || '').toLowerCase().includes(needle)
                || String(option.key || '').toLowerCase().includes(needle));
        },
        get summary() {
            if (this.selected.length === 0) {
                return config.emptyLabel || 'None selected';
            }

            if (this.selected.length === 1) {
                return this.labelFor(this.selected[0]);
            }

            return `${this.selected.length} selected`;
        },
        labelFor(key) {
            return this.options.find((option) => String(option.key) === String(key))?.name || key;
        },
        isSelected(key) {
            return this.selected.includes(String(key));
        },
        toggle() {
            this.open = ! this.open;
            if (this.open) {
                this.activeIndex = 0;
                this.$nextTick(() => this.$refs.search?.focus());
            }
        },
        close() {
            this.open = false;
            this.query = '';
        },
        toggleOption(key) {
            const value = String(key);
            if (this.isSelected(value)) {
                this.selected = this.selected.filter((item) => item !== value);
            } else {
                this.selected = [...this.selected, value];
            }
        },
        move(delta) {
            const count = this.filtered.length;
            if (count === 0) {
                this.activeIndex = 0;

                return;
            }

            this.activeIndex = (this.activeIndex + delta + count) % count;
        },
        chooseActive() {
            const option = this.filtered[this.activeIndex];
            if (option) {
                this.toggleOption(option.key);
            }
        },
        onEscape(event) {
            if (! this.open) {
                return;
            }

            event.preventDefault();
            this.close();
        },
    };
}

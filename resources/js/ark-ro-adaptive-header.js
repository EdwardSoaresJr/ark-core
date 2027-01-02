export function arkRoAdaptiveHeader(config = {}) {
    return {
        repairOrderId: config.repairOrderId ?? '',
        expanded: false,
        sheetOpen: false,
        section: 'customer',
        mobile: false,
        scrollY: 0,
        lastFocus: null,
        compact: false,
        init() {
            this.mobile = this.isMobileLayout();
            if (! this.mobile) {
                const stored = window.localStorage.getItem(this.storageKey());
                this.expanded = stored === null ? true : stored === '1';
            }
            this.onScroll = () => {
                if (this.mobile) {
                    this.compact = false;
                } else {
                    this.compact = window.scrollY > 72;
                    if (this.compact && window.localStorage.getItem(this.storageKey()) !== '1') {
                        this.expanded = false;
                    }
                }
                this.sync();
            };
            window.addEventListener('scroll', this.onScroll, { passive: true });
            this.sync();
            this.onResize = () => {
                const nextMobile = this.isMobileLayout();
                if (nextMobile !== this.mobile) {
                    this.mobile = nextMobile;
                    if (this.mobile) {
                        this.expanded = false;
                    } else {
                        this.sheetOpen = false;
                        this.expanded = window.localStorage.getItem(this.storageKey()) === '1';
                    }
                    this.sync();
                }
            };
            this.onKey = (event) => {
                if (event.key === 'Escape' && this.sheetOpen) {
                    event.preventDefault();
                    this.closeSheet();
                }
            };
            window.addEventListener('resize', this.onResize);
            window.addEventListener('keydown', this.onKey);
        },
        destroy() {
            window.removeEventListener('resize', this.onResize);
            window.removeEventListener('keydown', this.onKey);
            window.removeEventListener('scroll', this.onScroll);
        },
        storageKey() {
            return `ark:ro-header-expanded:${this.repairOrderId}`;
        },
        isMobileLayout() {
            const portrait = window.matchMedia('(orientation: portrait)').matches;
            return window.innerWidth < 768 || (window.innerWidth < 1100 && portrait);
        },
        rememberScroll() {
            this.scrollY = window.scrollY;
        },
        restoreScroll() {
            window.scrollTo(0, this.scrollY);
        },
        toggle() {
            this.rememberScroll();
            if (this.mobile) {
                this.sheetOpen = ! this.sheetOpen;
                if (this.sheetOpen) {
                    this.lastFocus = document.activeElement;
                    this.section = this.section || 'customer';
                }
            } else {
                this.expanded = ! this.expanded;
                window.localStorage.setItem(this.storageKey(), this.expanded ? '1' : '0');
            }
            this.sync();
            this.$nextTick(() => this.restoreScroll());
        },
        openSection(section) {
            this.rememberScroll();
            this.section = section;
            if (this.mobile) {
                this.sheetOpen = true;
                this.lastFocus = document.activeElement;
            } else {
                this.expanded = true;
                window.localStorage.setItem(this.storageKey(), '1');
            }
            this.sync();
            this.$nextTick(() => {
                const target = this.$el.querySelector(`[data-identity-present="${section}"]`);
                if (target && ! this.mobile) {
                    target.scrollIntoView({ block: 'nearest' });
                }
                this.restoreScroll();
                if (this.mobile) {
                    this.$el.querySelector('[data-ro-header-close]')?.focus();
                }
            });
        },
        closeSheet() {
            this.rememberScroll();
            this.sheetOpen = false;
            this.sync();
            this.$nextTick(() => {
                this.restoreScroll();
                if (this.lastFocus && typeof this.lastFocus.focus === 'function') {
                    this.lastFocus.focus();
                }
            });
        },
        sync() {
            this.$el.dataset.roHeaderExpanded = this.expanded ? 'true' : 'false';
            this.$el.dataset.roHeaderSheet = this.sheetOpen ? 'true' : 'false';
            this.$el.dataset.roHeaderSection = this.section;
            this.$el.dataset.roHeaderCompact = this.compact ? 'true' : 'false';
            document.body.classList.toggle('ark-ro-header-sheet-open', this.sheetOpen);
        },
    };
}

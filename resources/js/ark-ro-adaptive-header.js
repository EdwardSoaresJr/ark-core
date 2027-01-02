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
        pinnedExpanded: false,
        init() {
            this.mobile = this.isMobileLayout();
            this.expanded = false;
            this.pinnedExpanded = false;
            this.onScroll = () => {
                if (this.mobile) {
                    this.compact = false;
                } else {
                    this.compact = window.scrollY > 72;
                    if (this.compact && ! this.pinnedExpanded) {
                        this.expanded = false;
                    }
                }
                this.sync();
            };
            window.addEventListener('scroll', this.onScroll, { passive: true });
            this.sync();
            if (typeof ResizeObserver !== 'undefined') {
                this.sizes = new ResizeObserver(() => this.measure());
                this.sizes.observe(this.root());
            }
            this.onResize = () => {
                const nextMobile = this.isMobileLayout();
                if (nextMobile !== this.mobile) {
                    this.mobile = nextMobile;
                    if (this.mobile) {
                        this.expanded = false;
                    } else {
                        this.sheetOpen = false;
                        this.expanded = this.pinnedExpanded;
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
            this.sizes?.disconnect();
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
                this.pinnedExpanded = this.expanded;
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
                this.pinnedExpanded = true;
            }
            this.sync();
            this.$nextTick(() => {
                const target = this.root().querySelector(`[data-identity-present="${section}"]`);
                if (target && ! this.mobile) {
                    target.scrollIntoView({ block: 'nearest' });
                }
                this.restoreScroll();
                if (this.mobile) {
                    this.root().querySelector('[data-ro-header-close]')?.focus();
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
        root() {
            return this.$root ?? this.$el.closest('[data-ro-adaptive-header]') ?? this.$el;
        },
        sync() {
            const root = this.root();
            root.dataset.roHeaderExpanded = this.expanded ? 'true' : 'false';
            root.dataset.roHeaderSheet = this.sheetOpen ? 'true' : 'false';
            root.dataset.roHeaderSection = this.section;
            root.dataset.roHeaderCompact = this.compact ? 'true' : 'false';
            document.body.classList.toggle('ark-ro-header-sheet-open', this.sheetOpen);
            this.measure();
        },
        measure() {
            const height = Math.round(this.root().getBoundingClientRect().height);
            document.documentElement.style.setProperty('--ark-ro-header-height', `${height}px`);
            // The financial sidebar sticks below the collapsed header, so it refits when that height changes.
            if (! this.expanded && height !== this.stickyHeight && this.root().hasAttribute('data-ro-header-condensed')) {
                this.stickyHeight = height;
                document.documentElement.style.setProperty('--ark-ro-header-sticky', `${height}px`);
                window.dispatchEvent(new Event('resize'));
            }
        },
    };
}

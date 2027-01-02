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
        rest: null,
        pinnedHold: 0,
        fittedWidth: 0,
        init() {
            this.mobile = this.isMobileLayout();
            this.expanded = false;
            this.pinnedExpanded = false;
            this.onScroll = () => {
                if (this.mobile) {
                    this.compact = false;
                } else {
                    const next = this.singleRow() ? this.wantsSingleRow() : window.scrollY > 72;
                    if (this.singleRow() && next === this.compact) {
                        return;
                    }
                    this.compact = next;
                    if (this.compact && ! this.pinnedExpanded) {
                        this.expanded = false;
                    }
                }
                this.sync();
            };
            window.addEventListener('scroll', this.onScroll, { passive: true });
            this.sync();
            if (this.singleRow()) {
                this.onScroll();
            }
            if (typeof ResizeObserver !== 'undefined') {
                this.sizes = new ResizeObserver(() => {
                    this.measure();
                    if (this.singleRow() && this.compact && this.root().clientWidth !== this.fittedWidth) {
                        this.rest = null;
                        this.sync();
                    }
                });
                this.sizes.observe(this.root());
            }
            this.onResize = () => {
                this.rest = null;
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
                } else if (event.key === 'Escape' && ! event.defaultPrevented && this.compact && this.expanded && this.singleRow()
                    && this.root().contains(document.activeElement) && ! this.root().querySelector('.dropdown-menu.show')) {
                    event.preventDefault();
                    this.toggle();
                    this.root().querySelector('[data-ro-header-expand]')?.focus({ preventScroll: true });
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
            window.scrollTo({ top: this.scrollY, behavior: 'instant' });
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
                if (target && ! this.mobile && this.compact && this.singleRow()) {
                    const panel = this.root().querySelector('[data-ro-header-details]');
                    const below = target.getBoundingClientRect().bottom - panel.getBoundingClientRect().bottom;
                    if (below > 0) {
                        panel.scrollTop += Math.min(below, target.getBoundingClientRect().top - panel.getBoundingClientRect().top);
                    }
                    if (! document.activeElement?.checkVisibility?.()) {
                        this.root().querySelector('[data-ro-header-expand]')?.focus({ preventScroll: true });
                    }
                } else if (target && ! this.mobile) {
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
        singleRow() {
            return this.root().hasAttribute('data-ro-header-condensed');
        },
        // The scrolled row keeps the resting header's place in the page flow, and only
        // appears once that space is above the viewport. Content never shifts.
        measureRest() {
            const root = this.root();
            const { roHeaderCompact, roHeaderExpanded } = root.dataset;
            const hold = root.style.getPropertyValue('--ark-ro-header-hold');
            root.style.removeProperty('--ark-ro-header-hold');
            root.dataset.roHeaderCompact = 'false';
            root.dataset.roHeaderExpanded = 'false';
            const style = getComputedStyle(root);
            const height = root.getBoundingClientRect().height;
            const gap = parseFloat(style.marginBottom) || 0;
            const sticky = parseFloat(style.top) || 0;
            root.style.position = 'static';
            const top = root.getBoundingClientRect().top + window.scrollY;
            root.style.removeProperty('position');
            root.dataset.roHeaderCompact = roHeaderCompact ?? 'false';
            root.dataset.roHeaderExpanded = roHeaderExpanded ?? 'false';
            if (hold) {
                root.style.setProperty('--ark-ro-header-hold', hold);
            }
            this.rest = { height, gap, lead: Math.max(0, top - sticky) };

            return this.rest;
        },
        wantsSingleRow() {
            const y = window.scrollY;
            if (y <= 0) {
                return false;
            }
            const rest = this.rest ?? this.measureRest();
            const held = this.compact ? this.pinnedHold : (this.expanded ? this.expandedExtra() : 0);

            return y >= Math.ceil(rest.lead + held + Math.max(0, rest.height - 46) + rest.gap);
        },
        // Details pinned open at the top keep their space while scrolled, so content stays put.
        expandedExtra() {
            return Math.max(0, this.root().getBoundingClientRect().height - this.rest.height);
        },
        placeIdentity(compact) {
            const root = this.root();
            const identity = root.querySelector('.ark-ro-adaptive-header__identity');
            const row = root.querySelector('.ark-ro-adaptive-header__title-row');
            const workflow = row?.querySelector('.ark-ro-adaptive-header__workflow');
            if (! identity || ! workflow || (identity.parentElement === row) === compact) {
                return;
            }
            const focused = identity.contains(document.activeElement) ? document.activeElement : null;
            if (compact) {
                workflow.before(identity);
            } else {
                row.after(identity);
            }
            focused?.focus({ preventScroll: true });
        },
        fitRow() {
            const root = this.root();
            const last = root.querySelector('[data-ro-header-expand]');
            const limit = root.querySelector('[data-ro-header-fold]') ? 4 : 1;
            this.fittedWidth = root.clientWidth;
            root.setAttribute('data-ro-header-fitting', '');
            for (let level = 0; level <= limit; level++) {
                root.dataset.roHeaderFolded = String(level);
                const edge = root.getBoundingClientRect().right - (parseFloat(getComputedStyle(root).paddingRight) || 0);
                if (! last || last.getBoundingClientRect().right <= edge) {
                    break;
                }
            }
            root.removeAttribute('data-ro-header-fitting');
        },
        sync() {
            const root = this.root();
            let release = 0;
            if (this.singleRow()) {
                const compact = this.compact && ! this.mobile;
                if (compact && root.dataset.roHeaderCompact !== 'true') {
                    this.rest = this.rest ?? this.measureRest();
                    this.pinnedHold = this.expanded && root.dataset.roHeaderExpanded === 'true' ? this.expandedExtra() : 0;
                } else if (compact && ! this.expanded && this.pinnedHold > 0) {
                    let anchor = root.nextElementSibling;
                    while (anchor && anchor.getClientRects().length === 0) {
                        anchor = anchor.nextElementSibling;
                    }
                    release = { anchor, top: anchor?.getBoundingClientRect().top ?? 0 };
                    this.pinnedHold = 0;
                }
                if (! compact) {
                    this.pinnedHold = 0;
                    root.style.removeProperty('--ark-ro-header-hold');
                    delete root.dataset.roHeaderFolded;
                    this.rest = null;
                }
                this.placeIdentity(compact);
                root.dataset.roHeaderCompact = compact ? 'true' : 'false';
                if (compact) {
                    const rest = this.rest ?? this.measureRest();
                    const held = rest.height - root.getBoundingClientRect().height;
                    root.style.setProperty('--ark-ro-header-hold', `${rest.gap + Math.max(0, held) + this.pinnedHold}px`);
                    this.fitRow();
                }
            }
            root.dataset.roHeaderExpanded = this.expanded ? 'true' : 'false';
            root.dataset.roHeaderSheet = this.sheetOpen ? 'true' : 'false';
            root.dataset.roHeaderSection = this.section;
            root.dataset.roHeaderCompact = this.compact ? 'true' : 'false';
            document.body.classList.toggle('ark-ro-header-sheet-open', this.sheetOpen);
            if (release?.anchor) {
                this.scrollY = Math.max(0, window.scrollY + release.anchor.getBoundingClientRect().top - release.top);
                this.restoreScroll();
            }
            this.measure();
        },
        measure() {
            const height = Math.round(this.root().getBoundingClientRect().height);
            document.documentElement.style.setProperty('--ark-ro-header-height', `${height}px`);
            // The financial sidebar sticks below the collapsed header, so it refits when that height changes.
            // A window resize would also make the workspace strip scroll the page.
            if (! this.expanded && height !== this.stickyHeight && this.root().hasAttribute('data-ro-header-condensed')) {
                this.stickyHeight = height;
                document.documentElement.style.setProperty('--ark-ro-header-sticky', `${height}px`);
                window.dispatchEvent(new Event('ark-ro-header-resize'));
            }
        },
    };
}

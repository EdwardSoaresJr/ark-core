/**
 * Repair order Canned Job picker: search, structural preview, historical labor.
 */
export function arkSavedWorkPicker(config = {}) {
    return {
        searchUrl: config.searchUrl || '',
        previewUrlTemplate: config.previewUrlTemplate || '',
        recallUrlTemplate: config.recallUrlTemplate || '',
        concernId: config.concernId || null,
        priorities: config.priorities || [],
        recommendationPosture: config.defaultPosture || '',
        query: '',
        category: 'all',
        categories: [],
        results: [],
        page: 1,
        hasMore: false,
        filterState: 'ok',
        filterMessage: '',
        selected: null,
        selectedId: null,
        preview: null,
        duplicates: [],
        duplicateConfirmed: false,
        lockVersion: null,
        previewFingerprint: '',
        recall: null,
        laborHours: '',
        laborConfirmed: false,
        loading: false,
        previewLoading: false,
        recallLoading: false,
        errorMessage: '',
        activeIndex: -1,
        searchSeq: 0,
        previewSeq: 0,
        recallSeq: 0,
        confirmationsWatched: false,

        async boot() {
            await this.resetForOpen();
        },

        clearHostValidation() {
            const modal = this.$el?.closest?.('#workspace-modal-host');
            const data = modal ? window.Alpine?.$data?.(modal) : null;
            if (data) {
                data.validationMessage = '';
            }
        },

        async resetForOpen() {
            this.query = '';
            this.category = 'all';
            this.clearSelection();
            this.clearHostValidation();
            this.errorMessage = '';
            this.filterState = 'ok';
            this.filterMessage = '';
            this.syncFromModal();
            this.watchConfirmations();
            await this.search();
            this.$nextTick?.(() => {
                this.$el?.querySelector?.('#workspace-saved-work-search')?.focus();
            });
        },

        syncCategorySelect() {
            this.$nextTick?.(() => {
                const root = this.$root instanceof HTMLElement ? this.$root : this.$el;
                const select = root?.querySelector?.('#workspace-saved-work-category');

                if (select && select.value !== this.category) {
                    select.value = this.category;
                }
            });
        },

        watchConfirmations() {
            if (this.confirmationsWatched || typeof this.$watch !== 'function') {
                return;
            }

            this.confirmationsWatched = true;
            this.$watch('duplicateConfirmed', () => this.clearHostValidation());
            this.$watch('laborConfirmed', () => this.clearHostValidation());
        },

        syncFromModal() {
            const apply = () => {
                const modal = this.$el?.closest?.('#workspace-modal-host');
                const data = modal ? window.Alpine?.$data?.(modal) : null;
                const fromContext = data?.context?.concernId;
                this.concernId = fromContext != null && fromContext !== '' ? fromContext : null;
            };

            apply();

            const modal = this.$el?.closest?.('#workspace-modal-host');
            const data = modal ? window.Alpine?.$data?.(modal) : null;

            if (typeof this.$watch === 'function' && data) {
                this.$watch(
                    () => data.context?.concernId,
                    () => apply(),
                );
            }
        },

        async search(reset = true) {
            if (! this.searchUrl) {
                return;
            }

            if (reset) {
                this.page = 1;
                this.results = [];
                this.hasMore = false;
                this.activeIndex = -1;
                this.clearSelection();
            }

            const seq = ++this.searchSeq;
            this.loading = true;
            this.errorMessage = '';

            try {
                const url = new URL(this.searchUrl, window.location.origin);
                if (this.query.trim() !== '') {
                    url.searchParams.set('q', this.query.trim());
                }
                url.searchParams.set('category', this.category || 'all');
                url.searchParams.set('page', String(this.page));

                const response = await fetch(url.toString(), {
                    headers: {
                        Accept: 'application/json',
                        'X-Requested-With': 'XMLHttpRequest',
                    },
                    credentials: 'same-origin',
                });

                if (! response.ok) {
                    if (seq !== this.searchSeq) {
                        return;
                    }
                    this.results = [];
                    this.hasMore = false;
                    this.errorMessage = 'Canned jobs could not be loaded.';
                    return;
                }

                const payload = await response.json();
                if (seq !== this.searchSeq) {
                    return;
                }
                const rows = Array.isArray(payload.templates) ? payload.templates : [];
                this.results = reset ? rows : this.results.concat(rows);
                this.hasMore = Boolean(payload.has_more);
                this.categories = Array.isArray(payload.categories) ? payload.categories : [];
                this.filterState = payload.filter?.state || 'ok';
                this.filterMessage = payload.filter?.message || '';
                this.syncCategorySelect();
            } catch {
                if (seq !== this.searchSeq) {
                    return;
                }
                this.results = [];
                this.hasMore = false;
                this.errorMessage = 'Canned jobs could not be loaded.';
            } finally {
                if (seq === this.searchSeq) {
                    this.loading = false;
                }
            }
        },

        async loadMore() {
            if (! this.hasMore || this.loading) {
                return;
            }

            this.page += 1;
            await this.search(false);
        },

        async changeCategory() {
            this.clearSelection();
            this.clearHostValidation();
            await this.search();
        },

        clearSelection() {
            this.clearHostValidation();
            this.selected = null;
            this.selectedId = null;
            this.preview = null;
            this.duplicates = [];
            this.duplicateConfirmed = false;
            this.lockVersion = null;
            this.previewFingerprint = '';
            this.recall = null;
            this.laborConfirmed = false;
            this.laborHours = '';
            this.previewSeq += 1;
            this.recallSeq += 1;
            this.previewLoading = false;
            this.recallLoading = false;
        },

        async select(item, index = -1) {
            this.clearHostValidation();
            this.selected = item;
            this.selectedId = item?.id ?? null;
            this.activeIndex = index;
            this.preview = null;
            this.duplicates = [];
            this.duplicateConfirmed = false;
            this.lockVersion = null;
            this.previewFingerprint = '';
            this.recall = null;
            this.laborConfirmed = false;
            this.laborHours = '';
            this.errorMessage = '';

            if (! this.selectedId) {
                return;
            }

            await Promise.all([this.loadPreview(), this.loadRecall()]);
        },

        async loadPreview() {
            if (! this.previewUrlTemplate || ! this.selectedId) {
                return;
            }

            const seq = ++this.previewSeq;
            const selectedId = this.selectedId;
            this.previewLoading = true;

            try {
                const url = new URL(
                    this.previewUrlTemplate.replace('__TEMPLATE__', String(this.selectedId)),
                    window.location.origin,
                );
                if (this.concernId) {
                    url.searchParams.set('concern_id', String(this.concernId));
                }

                const response = await fetch(url.toString(), {
                    headers: {
                        Accept: 'application/json',
                        'X-Requested-With': 'XMLHttpRequest',
                    },
                    credentials: 'same-origin',
                });

                if (! response.ok) {
                    if (seq !== this.previewSeq || this.selectedId !== selectedId) {
                        return;
                    }
                    this.errorMessage = 'This canned job preview is no longer available.';
                    this.clearSelection();
                    return;
                }

                const payload = await response.json();
                if (seq !== this.previewSeq || this.selectedId !== selectedId) {
                    return;
                }
                if (Number(payload.template_id) !== Number(selectedId)) {
                    return;
                }
                this.preview = payload.preview || null;
                this.duplicates = Array.isArray(payload.duplicates) ? payload.duplicates : [];
                this.lockVersion = payload.lock_version ?? null;
                this.previewFingerprint = payload.preview_fingerprint || '';
                this.recommendationPosture = this.preview?.information_only
                    ? 'information_only'
                    : (this.preview?.recommendation_priority || this.preview?.recommendation_posture || '');
                this.laborHours = this.templateLaborHours(this.preview) ?? '';
            } catch {
                if (seq !== this.previewSeq || this.selectedId !== selectedId) {
                    return;
                }
                this.errorMessage = 'This canned job preview could not be loaded.';
                this.preview = null;
            } finally {
                if (seq === this.previewSeq) {
                    this.previewLoading = false;
                }
            }
        },

        async loadRecall() {
            if (! this.selectedId || ! this.recallUrlTemplate) {
                return;
            }

            const seq = ++this.recallSeq;
            const selectedId = this.selectedId;
            this.recallLoading = true;

            try {
                const url = this.recallUrlTemplate.replace('__TEMPLATE__', String(this.selectedId));
                const response = await fetch(url, {
                    headers: {
                        Accept: 'application/json',
                        'X-Requested-With': 'XMLHttpRequest',
                    },
                    credentials: 'same-origin',
                });

                if (! response.ok) {
                    return;
                }

                const payload = await response.json();
                if (seq !== this.recallSeq || this.selectedId !== selectedId) {
                    return;
                }
                if (Number(payload.template_id) !== Number(selectedId)) {
                    return;
                }
                this.recall = payload.recall || null;

                if (this.recall?.prepares_labor && this.recall.preview_labor_hours != null) {
                    this.laborHours = String(this.recall.preview_labor_hours);
                } else if (this.recall?.template_default_hours != null) {
                    this.laborHours = String(this.recall.template_default_hours);
                }
            } catch {
                if (seq !== this.recallSeq || this.selectedId !== selectedId) {
                    return;
                }
                this.recall = null;
            } finally {
                if (seq === this.recallSeq) {
                    this.recallLoading = false;
                }
            }
        },

        onSearchKey(event) {
            if (event.key === 'ArrowDown') {
                event.preventDefault();
                this.moveSelection(1);
            } else if (event.key === 'ArrowUp') {
                event.preventDefault();
                this.moveSelection(-1);
            } else if (event.key === 'Enter' && this.activeIndex >= 0 && this.results[this.activeIndex]) {
                event.preventDefault();
                this.select(this.results[this.activeIndex], this.activeIndex);
            }
        },

        moveSelection(delta) {
            if (this.results.length === 0) {
                return;
            }

            const next = Math.min(this.results.length - 1, Math.max(0, this.activeIndex + delta));
            this.activeIndex = next;
            // Search and option key handlers run with Alpine $el set to that control.
            const root = this.$root instanceof HTMLElement ? this.$root : this.$el;
            const button = root?.querySelector?.(`[data-canned-job-index="${next}"]`);
            button?.focus();
        },

        linesOf(type) {
            return (this.preview?.lines || []).filter((line) => line.type === type);
        },

        incompletePricing() {
            return (this.preview?.lines || []).filter((line) => line.unknown_cost || line.unresolved_sell);
        },

        templateLaborHours(item) {
            const labor = (item?.lines || []).find((line) => line.type === 'labor');

            return labor?.hours ?? labor?.quantity ?? null;
        },

        canSubmit() {
            if (! this.selectedId || ! this.preview || ! this.previewFingerprint || this.previewLoading) {
                return false;
            }

            if (this.recall?.requires_review && ! this.laborConfirmed) {
                return false;
            }

            if (this.duplicates.length > 0 && ! this.duplicateConfirmed) {
                return false;
            }

            return true;
        },

        applyHoursValue() {
            if (! this.recall?.prepares_labor) {
                return '';
            }

            if (this.recall.requires_review && ! this.laborConfirmed) {
                return '';
            }

            return this.laborHours || '';
        },

        cancel() {
            const modal = this.$el?.closest?.('#workspace-modal-host');
            const data = modal ? window.Alpine?.$data?.(modal) : null;
            data?.close?.({ force: true });
        },
    };
}

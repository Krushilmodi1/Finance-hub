/**
 * Finance Hub — UI Utilities: Modals, Confirmations, Toasts, Empty SVGs,
 * Sorting/Pagination, Notification Swipe, Bento Drag & Keyboard Reorder.
 */
(function (global) {
    let lastFocusedEl = null;

    function esc(str) {
        const d = document.createElement('div');
        d.textContent = str == null ? '' : String(str);
        return d.innerHTML;
    }

    function toast(message, type = 'success', options = {}) {
        const container = document.getElementById('toastContainer');
        if (!container) return;

        const sticky = options.sticky || type === 'error';
        const el = document.createElement('div');
        el.className = `toast toast-${type}`;
        el.setAttribute('role', type === 'error' ? 'alert' : 'status');
        el.innerHTML = `
            <span style="flex:1">${esc(message)}</span>
            <button type="button" class="btn btn-ghost btn-xs" aria-label="Dismiss notification" style="padding:2px 6px;min-height:24px">&times;</button>
        `;
        el.querySelector('button').onclick = () => el.remove();
        container.appendChild(el);

        if (!sticky) {
            setTimeout(() => { if (el.parentNode) el.remove(); }, options.duration || 4200);
        }
    }

    function openModal(id) {
        const overlay = document.getElementById(id);
        if (!overlay) return;
        lastFocusedEl = document.activeElement;
        overlay.classList.add('active');
        const focusable = overlay.querySelector('input:not([type="hidden"]), select, textarea, button:not(.modal-close)');
        if (focusable) setTimeout(() => focusable.focus(), 40);
    }

    function closeModal(id) {
        const overlay = document.getElementById(id);
        if (!overlay) return;
        overlay.classList.remove('active');
        if (lastFocusedEl && typeof lastFocusedEl.focus === 'function') {
            lastFocusedEl.focus();
            lastFocusedEl = null;
        }
    }

    function ensureConfirmModal() {
        let overlay = document.getElementById('fhConfirmModal');
        if (overlay) return overlay;

        overlay = document.createElement('div');
        overlay.id = 'fhConfirmModal';
        overlay.className = 'modal-overlay';
        overlay.innerHTML = `
            <div class="modal lg-elevated" style="max-width:440px" role="dialog" aria-modal="true" aria-labelledby="fhConfirmTitle">
                <div class="modal-header">
                    <h2 id="fhConfirmTitle">Confirm Action</h2>
                    <button type="button" class="modal-close" id="fhConfirmClose" aria-label="Close">
                        <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><line x1="18" y1="6" x2="6" y2="18"/><line x1="6" y1="6" x2="18" y2="18"/></svg>
                    </button>
                </div>
                <div class="modal-body">
                    <p id="fhConfirmMessage" style="color:var(--text-secondary);font-size:0.93rem"></p>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" id="fhConfirmCancel">Cancel</button>
                    <button type="button" class="btn btn-primary" id="fhConfirmOk">Confirm</button>
                </div>
            </div>
        `;
        document.body.appendChild(overlay);
        return overlay;
    }

    function confirm({ title = 'Confirm Action', message = 'Are you sure?', confirmLabel = 'Confirm', variant = 'primary' } = {}) {
        return new Promise((resolve) => {
            const overlay = ensureConfirmModal();
            const prevFocus = document.activeElement;
            document.getElementById('fhConfirmTitle').textContent = title;
            document.getElementById('fhConfirmMessage').textContent = message;

            const okBtn = document.getElementById('fhConfirmOk');
            const cancelBtn = document.getElementById('fhConfirmCancel');
            const closeBtn = document.getElementById('fhConfirmClose');

            okBtn.textContent = confirmLabel;
            okBtn.className = `btn btn-${variant === 'danger' ? 'danger' : 'primary'}`;

            const cleanup = (result) => {
                overlay.classList.remove('active');
                okBtn.onclick = null;
                cancelBtn.onclick = null;
                closeBtn.onclick = null;
                overlay.onclick = null;
                document.removeEventListener('keydown', onEsc);
                if (prevFocus && typeof prevFocus.focus === 'function') prevFocus.focus();
                resolve(result);
            };

            const onEsc = (e) => { if (e.key === 'Escape') cleanup(false); };
            document.addEventListener('keydown', onEsc);

            okBtn.onclick = () => cleanup(true);
            cancelBtn.onclick = () => cleanup(false);
            closeBtn.onclick = () => cleanup(false);
            overlay.onclick = (e) => { if (e.target === overlay) cleanup(false); };

            overlay.classList.add('active');
            setTimeout(() => okBtn.focus(), 40);
        });
    }

    function emptySvg(kind = 'ledger') {
        const icons = {
            branch:  '<path d="M22 44V20l14-8 14 8v24"/><path d="M30 44v-8h12v8"/>',
            pending: '<circle cx="36" cy="29" r="14"/><path d="M36 22v7l4 3"/>',
            alert:   '<path d="M36 14L52 44H20L36 14z"/><line x1="36" y1="25" x2="36" y2="33"/>',
            ledger:  '<rect x="16" y="12" width="40" height="34" rx="6"/><path d="M24 23h16M24 31h24M24 38h14"/>'
        };
        const d = icons[kind] || icons.ledger;
        return `
            <svg width="72" height="58" viewBox="0 0 72 58" fill="none" xmlns="http://www.w3.org/2000/svg" style="margin:0 auto" aria-hidden="true">
                <rect x="6" y="4" width="60" height="50" rx="14" fill="var(--fh-soft)" stroke="var(--lg-border)" stroke-width="1.5"/>
                <g stroke="var(--fh-accent)" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">${d}</g>
            </svg>
        `;
    }

    function sortRows(rows, key, dir = 'desc') {
        const factor = dir === 'asc' ? 1 : -1;
        return [...rows].sort((a, b) => {
            const va = a[key];
            const vb = b[key];
            const na = Number(va);
            const nb = Number(vb);
            if (!isNaN(na) && !isNaN(nb) && va !== '' && vb !== '' && typeof va !== 'boolean') {
                return (na - nb) * factor;
            }
            return String(va ?? '').localeCompare(String(vb ?? ''), undefined, { sensitivity: 'base' }) * factor;
        });
    }

    function paginate(rows, page = 1, pageSize = 10) {
        const total = rows.length;
        const totalPages = Math.max(1, Math.ceil(total / pageSize));
        const safePage = Math.min(Math.max(1, page), totalPages);
        const start = (safePage - 1) * pageSize;
        return {
            items: rows.slice(start, start + pageSize),
            page: safePage,
            totalPages,
            total,
            start: total === 0 ? 0 : start + 1,
            end: Math.min(total, start + pageSize)
        };
    }

    function renderPagination(containerId, meta, onPageChange) {
        const el = document.getElementById(containerId);
        if (!el) return;
        if (meta.total === 0) {
            el.innerHTML = '<span>Showing 0 records</span>';
            return;
        }
        el.innerHTML = `
            <span>Showing ${meta.start}–${meta.end} of ${meta.total}</span>
            <div class="pagination-controls">
                <button type="button" class="btn btn-secondary btn-xs" ${meta.page <= 1 ? 'disabled' : ''} data-pg="${meta.page - 1}">Previous</button>
                <span style="padding:0 6px;font-weight:600">Page ${meta.page} / ${meta.totalPages}</span>
                <button type="button" class="btn btn-secondary btn-xs" ${meta.page >= meta.totalPages ? 'disabled' : ''} data-pg="${meta.page + 1}">Next</button>
            </div>
        `;
        el.querySelectorAll('button[data-pg]').forEach(btn => {
            btn.addEventListener('click', () => onPageChange(Number(btn.dataset.pg)));
        });
    }

    function attachSwipeDismiss(el, onDismiss) {
        let startX = 0;
        let dx = 0;
        el.addEventListener('pointerdown', (e) => {
            if (e.pointerType === 'mouse') return;
            startX = e.clientX;
            dx = 0;
        });
        el.addEventListener('pointermove', (e) => {
            if (!startX) return;
            dx = e.clientX - startX;
            if (dx > 12) {
                el.style.transform = `translateX(${dx}px)`;
                el.style.opacity = String(Math.max(0.35, 1 - dx / 180));
            }
        });
        el.addEventListener('pointerup', () => {
            if (dx > 95 && typeof onDismiss === 'function') {
                onDismiss();
            } else {
                el.style.transform = '';
                el.style.opacity = '';
            }
            startX = 0;
            dx = 0;
        });
    }

    function moveBentoWidget(boardSelector, widgetId, delta, onSaveOrder) {
        const board = document.querySelector(boardSelector);
        if (!board) return;
        const widgets = Array.from(board.children);
        const idx = widgets.findIndex(w => w.dataset.widgetId === widgetId);
        const nextIdx = idx + delta;
        if (idx < 0 || nextIdx < 0 || nextIdx >= widgets.length) return;
        if (delta < 0) {
            board.insertBefore(widgets[idx], widgets[nextIdx]);
        } else {
            board.insertBefore(widgets[idx], widgets[nextIdx].nextSibling);
        }
        if (typeof onSaveOrder === 'function') {
            onSaveOrder(Array.from(board.children).map(w => w.dataset.widgetId).filter(Boolean));
        }
    }

    function initBentoReorder(boardSelector, onSaveOrder) {
        const board = document.querySelector(boardSelector);
        if (!board) return;
        let dragged = null;

        board.querySelectorAll('.bento-widget').forEach(widget => {
            widget.setAttribute('draggable', 'true');
            widget.addEventListener('dragstart', (e) => {
                dragged = widget;
                widget.classList.add('is-dragging');
                e.dataTransfer.effectAllowed = 'move';
            });
            widget.addEventListener('dragend', () => {
                if (dragged) dragged.classList.remove('is-dragging');
                board.querySelectorAll('.bento-widget').forEach(w => w.classList.remove('drag-over'));
                dragged = null;
            });
            widget.addEventListener('dragover', (e) => {
                e.preventDefault();
                if (dragged && dragged !== widget) widget.classList.add('drag-over');
            });
            widget.addEventListener('dragleave', () => widget.classList.remove('drag-over'));
            widget.addEventListener('drop', (e) => {
                e.preventDefault();
                widget.classList.remove('drag-over');
                if (!dragged || dragged === widget) return;
                const widgets = Array.from(board.children);
                const fromIdx = widgets.indexOf(dragged);
                const toIdx = widgets.indexOf(widget);
                if (fromIdx < toIdx) {
                    board.insertBefore(dragged, widget.nextSibling);
                } else {
                    board.insertBefore(dragged, widget);
                }
                if (typeof onSaveOrder === 'function') {
                    onSaveOrder(Array.from(board.children).map(w => w.dataset.widgetId).filter(Boolean));
                }
            });
        });
    }

    let lastCopyWarnTs = 0;

    function warnProtectedCopy() {
        const now = Date.now();
        if (now - lastCopyWarnTs > 2200) {
            lastCopyWarnTs = now;
            toast('Protected content — This information is confidential.', 'warning');
        }
    }

    function isEditableOrAllowedTarget(target) {
        if (!target || !target.closest) return true;
        if (target.closest('input, textarea, select, [contenteditable="true"], .allow-copy, a[download], #receiptDownloadLink')) {
            return true;
        }
        return false;
    }

    function initCopyDeterrence() {
        if (global.__fhCopyDeterBound) return;
        global.__fhCopyDeterBound = true;
        let lastProtectedHover = null;

        const isProtectedTarget = (target) => {
            if (!document.body.classList.contains('copy-deterrence-on')) return false;
            if (!target || isEditableOrAllowedTarget(target)) return false;
            return !!(target.closest && target.closest('.sensitive-copy-guard, #receiptModalBody'));
        };

        document.addEventListener('pointerover', (e) => {
            lastProtectedHover = isProtectedTarget(e.target) ? e.target : null;
        }, { passive: true });

        document.addEventListener('copy', (e) => {
            const selNode = global.getSelection && global.getSelection().anchorNode;
            const node = selNode && selNode.nodeType === 3 ? selNode.parentElement : (selNode || e.target);
            if (isProtectedTarget(e.target) || isProtectedTarget(node) || isProtectedTarget(lastProtectedHover)) {
                e.preventDefault();
                warnProtectedCopy();
            }
        });

        document.addEventListener('cut', (e) => {
            if (isProtectedTarget(e.target) || isProtectedTarget(lastProtectedHover)) {
                e.preventDefault();
                warnProtectedCopy();
            }
        });

        document.addEventListener('keydown', (e) => {
            if (!(e.ctrlKey || e.metaKey)) return;
            const k = (e.key || '').toLowerCase();
            if (k !== 'c' && k !== 'x') return;
            if (isEditableOrAllowedTarget(document.activeElement) || isEditableOrAllowedTarget(e.target)) return;
            const selNode = global.getSelection && global.getSelection().anchorNode;
            const node = selNode && selNode.nodeType === 3 ? selNode.parentElement : selNode;
            if (isProtectedTarget(node) || isProtectedTarget(lastProtectedHover) || isProtectedTarget(e.target)) {
                e.preventDefault();
                warnProtectedCopy();
            }
        });

        document.addEventListener('dragstart', (e) => {
            if (isProtectedTarget(e.target) || (e.target && e.target.tagName === 'IMG' && document.body.classList.contains('copy-deterrence-on') && e.target.closest('#receiptModalBody'))) {
                e.preventDefault();
                warnProtectedCopy();
            }
        });

        document.addEventListener('contextmenu', (e) => {
            if (isProtectedTarget(e.target)) {
                e.preventDefault();
                warnProtectedCopy();
            }
        });

        document.addEventListener('mousedown', (e) => {
            if (e.detail >= 2 && isProtectedTarget(e.target)) {
                const sel = global.getSelection && global.getSelection();
                if (sel && sel.removeAllRanges) setTimeout(() => sel.removeAllRanges(), 0);
                warnProtectedCopy();
            }
        });
    }

    document.addEventListener('keydown', (e) => {
        if (e.key !== 'Escape') return;
        const active = document.querySelectorAll('.modal-overlay.active');
        if (active.length) {
            const top = active[active.length - 1];
            if (top.id !== 'fhConfirmModal') closeModal(top.id);
        }
    });

    global.FHUI = {
        esc,
        toast,
        openModal,
        closeModal,
        confirm,
        emptySvg,
        sortRows,
        paginate,
        renderPagination,
        attachSwipeDismiss,
        moveBentoWidget,
        initBentoReorder,
        initCopyDeterrence
    };
})(window);

/**
 * Finance Hub — Global Command Palette (Ctrl+K / Cmd+K)
 * Searches authorized views, expenses, branches, reports, and preferences.
 */
(function (global) {
    let providerFn = () => [];
    let activeIdx = 0;
    let filteredItems = [];

    function open() {
        const overlay = document.getElementById('fhCommandPalette');
        const input = document.getElementById('fhCmdInput');
        if (!overlay || !input) return;
        input.value = '';
        activeIdx = 0;
        render('');
        global.FHUI.openModal('fhCommandPalette');
        setTimeout(() => input.focus(), 30);
    }

    function close() {
        global.FHUI.closeModal('fhCommandPalette');
    }

    function render(query) {
        const box = document.getElementById('fhCmdResults');
        if (!box) return;
        const q = (query || '').trim().toLowerCase();
        const items = providerFn() || [];
        filteredItems = q
            ? items.filter(it => (it.title + ' ' + (it.subtitle || '') + ' ' + (it.group || '')).toLowerCase().includes(q)).slice(0, 14)
            : items.slice(0, 12);

        if (!filteredItems.length) {
            box.innerHTML = '<div class="empty-state" style="padding:1.5rem"><p>No matching commands or authorized records.</p></div>';
            return;
        }
        if (activeIdx >= filteredItems.length) activeIdx = 0;

        box.innerHTML = filteredItems.map((it, idx) => `
            <button type="button" class="command-item ${idx === activeIdx ? 'active' : ''}" data-cmd-idx="${idx}" role="option" aria-selected="${idx === activeIdx}">
                <div>
                    <div class="command-item-title">${global.FHUI.esc(it.title)}</div>
                    <div class="command-item-sub">${global.FHUI.esc(it.subtitle || '')}</div>
                </div>
                <span class="badge badge-info">${global.FHUI.esc(it.group || 'Action')}</span>
            </button>
        `).join('');

        box.querySelectorAll('.command-item').forEach(btn => {
            btn.addEventListener('click', () => execute(Number(btn.dataset.cmdIdx)));
        });
    }

    function execute(idx) {
        const item = filteredItems[idx];
        if (!item) return;
        close();
        if (typeof item.run === 'function') item.run();
    }

    function init(getItemsProvider) {
        providerFn = getItemsProvider;
        const input = document.getElementById('fhCmdInput');
        if (!input) return;

        input.addEventListener('input', () => {
            activeIdx = 0;
            render(input.value);
        });

        input.addEventListener('keydown', (e) => {
            if (e.key === 'ArrowDown') {
                e.preventDefault();
                if (filteredItems.length) { activeIdx = (activeIdx + 1) % filteredItems.length; render(input.value); }
            } else if (e.key === 'ArrowUp') {
                e.preventDefault();
                if (filteredItems.length) { activeIdx = (activeIdx - 1 + filteredItems.length) % filteredItems.length; render(input.value); }
            } else if (e.key === 'Enter') {
                e.preventDefault();
                execute(activeIdx);
            }
        });

        document.addEventListener('keydown', (e) => {
            if ((e.ctrlKey || e.metaKey) && e.key.toLowerCase() === 'k') {
                e.preventDefault();
                const overlay = document.getElementById('fhCommandPalette');
                if (overlay && overlay.classList.contains('active')) close();
                else open();
            }
        });
    }

    global.FHCommandPalette = { init, open, close };
})(window);

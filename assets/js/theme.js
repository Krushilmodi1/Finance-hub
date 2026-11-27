/**
 * Finance Hub — Liquid Glass Theme, Wallpaper & Personalization Engine
 * Uses View Transitions API where supported and persists UI preferences via MySQL API.
 */
(function (global) {
    const DEFAULTS = {
        theme: 'system',
        wallpaper: 'auto',
        accent: 'blue',
        glassOpacity: 'balanced',
        glassBlur: 'medium',
        bgDim: 'low',
        density: 'comfortable',
        sidebarStyle: 'glass',
        motion: 'full',
        ambient: 'on',
        reducedTransparency: 'off',
        privacyDefault: 'off'
    };

    const listeners = [];
    let state = Object.assign({}, DEFAULTS, global.__FH_INITIAL_PREFS__ || {});
    let endpointUrl = null;
    let csrfToken = null;
    let privacySessionOverride = null;

    function resolveTheme(mode) {
        if (mode === 'system') {
            return global.matchMedia && global.matchMedia('(prefers-color-scheme: dark)').matches ? 'dark' : 'light';
        }
        return mode === 'dark' ? 'dark' : 'light';
    }

    function resolveWallpaper(wpMode, resolvedTheme) {
        if (!wpMode || wpMode === 'auto') {
            return resolvedTheme === 'dark' ? 'midnight-landscape' : 'alpine-dawn';
        }
        return wpMode;
    }

    function applyToDom(withViewTransition = false) {
        const update = () => {
            const root = document.documentElement;
            const resolved = resolveTheme(state.theme);
            const wp = resolveWallpaper(state.wallpaper, resolved);
            const privacyOn = privacySessionOverride !== null ? privacySessionOverride : state.privacyDefault === 'on';

            root.setAttribute('data-theme', resolved);
            root.setAttribute('data-theme-mode', state.theme);
            root.setAttribute('data-wallpaper', wp);
            root.setAttribute('data-wallpaper-mode', state.wallpaper);
            root.setAttribute('data-accent', state.accent);
            root.setAttribute('data-glass-opacity', state.glassOpacity);
            root.setAttribute('data-glass-blur', state.glassBlur);
            root.setAttribute('data-bg-dim', state.bgDim);
            root.setAttribute('data-density', state.density);
            root.setAttribute('data-sidebar-style', state.sidebarStyle);
            root.setAttribute('data-motion', state.motion);
            root.setAttribute('data-ambient', state.ambient);
            root.setAttribute('data-reduced-transparency', state.reducedTransparency);
            root.setAttribute('data-privacy', privacyOn ? 'on' : 'off');

            const labels = { light: 'Light', dark: 'Dark', system: 'Auto' };
            document.querySelectorAll('[data-theme-label]').forEach(el => {
                el.textContent = labels[state.theme] || 'Auto';
            });

            document.querySelectorAll('[data-set-theme]').forEach(b => b.classList.toggle('active', b.dataset.setTheme === state.theme));
            document.querySelectorAll('[data-set-wallpaper]').forEach(b => b.classList.toggle('active', b.dataset.setWallpaper === state.wallpaper));
            document.querySelectorAll('[data-set-accent]').forEach(b => b.classList.toggle('active', b.dataset.setAccent === state.accent));
            document.querySelectorAll('[data-set-opacity]').forEach(b => b.classList.toggle('active', b.dataset.setOpacity === state.glassOpacity));
            document.querySelectorAll('[data-set-blur]').forEach(b => b.classList.toggle('active', b.dataset.setBlur === state.glassBlur));
            document.querySelectorAll('[data-set-dim]').forEach(b => b.classList.toggle('active', b.dataset.setDim === state.bgDim));
            document.querySelectorAll('[data-set-density]').forEach(b => b.classList.toggle('active', b.dataset.setDensity === state.density));
            document.querySelectorAll('[data-set-sidebar]').forEach(b => b.classList.toggle('active', b.dataset.setSidebar === state.sidebarStyle));
            document.querySelectorAll('[data-set-motion]').forEach(b => b.classList.toggle('active', b.dataset.setMotion === state.motion));
            document.querySelectorAll('[data-set-ambient]').forEach(b => b.classList.toggle('active', b.dataset.setAmbient === state.ambient));
            document.querySelectorAll('[data-set-reduced-transparency]').forEach(b => b.classList.toggle('active', b.dataset.setReducedTransparency === state.reducedTransparency));

            const privBtn = document.getElementById('privacyToggleBtn');
            if (privBtn) {
                privBtn.classList.toggle('is-active', privacyOn);
                privBtn.setAttribute('aria-pressed', privacyOn ? 'true' : 'false');
            }
        };

        const reduced = state.motion === 'off' || (global.matchMedia && global.matchMedia('(prefers-reduced-motion: reduce)').matches);
        if (withViewTransition && !reduced && typeof document.startViewTransition === 'function') {
            document.startViewTransition(update);
        } else {
            update();
        }
    }

    function persist() {
        try { localStorage.setItem('fh_ui_prefs', JSON.stringify(state)); } catch (e) {}
        if (endpointUrl && csrfToken) {
            fetch(endpointUrl, {
                method: 'POST',
                credentials: 'same-origin',
                headers: { 'Content-Type': 'application/json', 'X-CSRF-Token': csrfToken },
                body: JSON.stringify(Object.assign({}, state, { csrf_token: csrfToken }))
            }).catch(() => {});
        }
    }

    function notify() {
        const resolved = resolveTheme(state.theme);
        listeners.forEach(fn => {
            try { fn(Object.assign({ resolvedTheme: resolved }, state)); } catch (e) {}
        });
    }

    function setPref(key, value) {
        state[key] = value;
        applyToDom(key === 'theme' || key === 'wallpaper');
        persist();
        notify();
    }

    function setTheme(mode) { setPref('theme', mode); }
    function setAccent(accent) { setPref('accent', accent); }

    function cycleTheme() {
        const order = ['light', 'dark', 'system'];
        const next = order[(order.indexOf(state.theme) + 1) % order.length];
        setTheme(next);
    }

    function togglePrivacy() {
        const currentlyOn = document.documentElement.getAttribute('data-privacy') === 'on';
        privacySessionOverride = !currentlyOn;
        applyToDom(false);
        notify();
        if (global.FHUI && global.FHUI.toast) {
            global.FHUI.toast(
                privacySessionOverride ? 'Visual privacy mask enabled (hover values to peek).' : 'Visual privacy mask disabled.',
                'success'
            );
        }
    }

    function restoreDefaults() {
        state = Object.assign({}, DEFAULTS);
        privacySessionOverride = null;
        applyToDom(true);
        persist();
        notify();
        if (global.FHUI && global.FHUI.toast) {
            global.FHUI.toast('Restored default Finance Hub appearance.', 'success');
        }
    }

    let autoPrivacyMinutes = 0;
    let autoPrivacyTimer = null;
    let activityBound = false;

    function resetAutoPrivacyTimer() {
        if (autoPrivacyTimer) {
            clearTimeout(autoPrivacyTimer);
            autoPrivacyTimer = null;
        }
        if (autoPrivacyMinutes > 0) {
            autoPrivacyTimer = setTimeout(() => {
                if (document.documentElement.getAttribute('data-privacy') !== 'on') {
                    privacySessionOverride = true;
                    applyToDom(false);
                    notify();
                    if (global.FHUI && global.FHUI.toast) {
                        global.FHUI.toast('Visual privacy mask activated due to inactivity.', 'info');
                    }
                }
            }, autoPrivacyMinutes * 60 * 1000);
        }
    }

    function configureAutoPrivacy(minutes) {
        autoPrivacyMinutes = Math.max(0, Number(minutes) || 0);
        if (!activityBound && autoPrivacyMinutes > 0) {
            activityBound = true;
            ['mousemove', 'keydown', 'touchstart', 'scroll'].forEach(ev => {
                document.addEventListener(ev, resetAutoPrivacyTimer, { passive: true });
            });
        }
        resetAutoPrivacyTimer();
    }

    function configureBackend(url, token, serverPrefs) {
        endpointUrl = url;
        csrfToken = token;
        if (serverPrefs && typeof serverPrefs === 'object' && Object.keys(serverPrefs).length) {
            state = Object.assign({}, DEFAULTS, state, serverPrefs);
            applyToDom(false);
            try { localStorage.setItem('fh_ui_prefs', JSON.stringify(state)); } catch (e) {}
            notify();
        }
    }

    function getPrefs() { return Object.assign({ resolvedTheme: resolveTheme(state.theme) }, state); }
    function onChange(fn) { if (typeof fn === 'function') listeners.push(fn); }

    if (global.matchMedia) {
        const mq = global.matchMedia('(prefers-color-scheme: dark)');
        if (mq.addEventListener) {
            mq.addEventListener('change', () => {
                if (state.theme === 'system') {
                    applyToDom(false);
                    notify();
                }
            });
        }
    }

    document.addEventListener('DOMContentLoaded', () => applyToDom(false));

    global.FHTheme = {
        setPref,
        setTheme,
        setAccent,
        cycleTheme,
        togglePrivacy,
        restoreDefaults,
        configureBackend,
        configureAutoPrivacy,
        getPrefs,
        onChange
    };
})(window);

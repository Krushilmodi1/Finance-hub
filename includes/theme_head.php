<?php
/**
 * Shared Head Bootstrap: Zero-flash Theme, Wallpaper & Liquid Glass Material Initialization
 * Finance Hub
 */

declare(strict_types=1);

$fhAssetPrefix = $fhAssetPrefix ?? '../';
$fhPageCss = $fhPageCss ?? [];
$fhUserPrefsJson = $fhUserPrefsJson ?? 'null';
?>
<link rel="icon" type="image/svg+xml" href="data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 36 36'%3E%3Cpath d='M18 2.5L31 10V26L18 33.5L5 26V10L18 2.5Z' fill='%23376DE8' fill-opacity='0.22' stroke='%23376DE8' stroke-width='2'/%3E%3Cpath d='M11 22.5L16.2 16.5L20.5 19.5L25.5 12.5' stroke='%2317263D' stroke-width='2.2' stroke-linecap='round' stroke-linejoin='round'/%3E%3C/svg%3E">
<script>
(function () {
    var serverPrefs = <?= $fhUserPrefsJson ?>;
    var defaults = {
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
    var local = {};
    try { local = JSON.parse(localStorage.getItem('fh_ui_prefs') || '{}') || {}; } catch (e) {}
    var prefs = Object.assign({}, defaults, local, (serverPrefs && typeof serverPrefs === 'object') ? serverPrefs : {});
    if (serverPrefs && typeof serverPrefs === 'object' && Object.keys(serverPrefs).length) {
        try { localStorage.setItem('fh_ui_prefs', JSON.stringify(prefs)); } catch (e) {}
    }
    var resolvedTheme = prefs.theme;
    if (resolvedTheme === 'system') {
        resolvedTheme = window.matchMedia && window.matchMedia('(prefers-color-scheme: dark)').matches ? 'dark' : 'light';
    }
    var theme = resolvedTheme === 'dark' ? 'dark' : 'light';
    var wp = prefs.wallpaper || 'auto';
    if (wp === 'auto') {
        wp = theme === 'dark' ? 'midnight-landscape' : 'alpine-dawn';
    }
    var root = document.documentElement;
    root.setAttribute('data-theme', theme);
    root.setAttribute('data-theme-mode', prefs.theme || 'system');
    root.setAttribute('data-wallpaper', wp);
    root.setAttribute('data-wallpaper-mode', prefs.wallpaper || 'auto');
    root.setAttribute('data-accent', prefs.accent || 'blue');
    root.setAttribute('data-glass-opacity', prefs.glassOpacity || 'balanced');
    root.setAttribute('data-glass-blur', prefs.glassBlur || 'medium');
    root.setAttribute('data-bg-dim', prefs.bgDim || 'low');
    root.setAttribute('data-density', prefs.density || 'comfortable');
    root.setAttribute('data-sidebar-style', prefs.sidebarStyle || 'glass');
    root.setAttribute('data-motion', prefs.motion || 'full');
    root.setAttribute('data-ambient', prefs.ambient || 'on');
    root.setAttribute('data-reduced-transparency', prefs.reducedTransparency || 'off');
    root.setAttribute('data-privacy', prefs.privacyDefault || 'off');
    window.__FH_INITIAL_PREFS__ = prefs;
    window.__FH_ASSET_PREFIX__ = <?= json_encode($fhAssetPrefix) ?>;
})();
</script>
<link rel="stylesheet" href="<?= e($fhAssetPrefix) ?>assets/css/tokens.css?v=20">
<link rel="stylesheet" href="<?= e($fhAssetPrefix) ?>assets/css/components.css?v=20">
<?php foreach ($fhPageCss as $cssFile): ?>
<link rel="stylesheet" href="<?= e($fhAssetPrefix . $cssFile) ?>?v=20">
<?php endforeach; ?>

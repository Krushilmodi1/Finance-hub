<?php
/**
 * Shared App Overlays: Liquid Glass Command Palette, Appearance & Personalization Studio,
 * Watermarked Receipt Vault Modal & Accessible Toast Region
 * Finance Hub
 */

declare(strict_types=1);
$fhAssetPrefix = $fhAssetPrefix ?? '../';
?>
<!-- Global Command Palette (Ctrl+K / Cmd+K) -->
<div class="modal-overlay fh-overlay-top" id="fhCommandPalette" role="dialog" aria-modal="true" aria-label="Command palette">
    <div class="command-palette lg-elevated">
        <div class="command-search-row">
            <span class="command-search-icon"><?= fhIcon('search', 18) ?></span>
            <input type="text" id="fhCmdInput" class="command-input" placeholder="Search pages, expenses, branches, or actions..." autocomplete="off" aria-label="Command palette search">
            <kbd class="kbd-hint">ESC</kbd>
        </div>
        <div class="command-results" id="fhCmdResults" role="listbox"></div>
        <div class="command-footer">
            <span><kbd class="kbd-hint">↑↓</kbd> Navigate</span>
            <span><kbd class="kbd-hint">↵</kbd> Open</span>
            <span><kbd class="kbd-hint">Ctrl+K</kbd> Toggle</span>
        </div>
    </div>
</div>

<!-- Personalization & Appearance Studio Modal -->
<div class="modal-overlay" id="fhAppearanceModal" role="dialog" aria-modal="true" aria-labelledby="fhAppearanceTitle">
    <div class="modal lg-elevated appearance-modal" style="max-width:740px">
        <div class="modal-header">
            <div style="display:flex;align-items:center;gap:10px">
                <span class="badge badge-accent"><?= fhIcon('palette', 14) ?> Studio</span>
                <h2 id="fhAppearanceTitle">Appearance &amp; Personalization</h2>
            </div>
            <button type="button" class="modal-close" onclick="FHUI.closeModal('fhAppearanceModal')" aria-label="Close appearance settings">
                <?= fhIcon('close', 18) ?>
            </button>
        </div>
        <div class="modal-body">
            <!-- Interactive Live Workspace Preview -->
            <div class="appearance-live-preview lg-clear" id="fhLivePreview">
                <div class="preview-header-row">
                    <div>
                        <span class="preview-pill">Live Glass Preview</span>
                        <h4 style="margin-top:6px">Branch Monthly Allocation</h4>
                    </div>
                    <strong class="num" style="font-size:1.15rem">₹2,40,000.00</strong>
                </div>
                <div class="progress-bar" style="height:8px;margin:10px 0">
                    <div class="progress-fill" style="width:68%"></div>
                </div>
                <div class="preview-mini-bars" aria-hidden="true">
                    <span style="height:42%"></span>
                    <span style="height:68%"></span>
                    <span style="height:55%"></span>
                    <span style="height:86%"></span>
                    <span style="height:72%"></span>
                </div>
                <div style="display:flex;justify-content:space-between;align-items:center;gap:8px;flex-wrap:wrap;margin-top:10px">
                    <div style="display:flex;gap:6px;align-items:center">
                        <span class="badge badge-success">Approved</span>
                        <span class="badge badge-warning">Pending</span>
                    </div>
                    <button type="button" class="btn btn-primary btn-xs">Sample Action</button>
                </div>
            </div>

            <!-- Theme Mode -->
            <div class="appearance-group">
                <label class="form-label">Color Theme</label>
                <div class="segmented-control" role="radiogroup" aria-label="Color theme mode">
                    <button type="button" class="seg-btn" data-set-theme="light" onclick="FHTheme.setTheme('light')">
                        <?= fhIcon('sun', 15) ?> Light
                    </button>
                    <button type="button" class="seg-btn" data-set-theme="dark" onclick="FHTheme.setTheme('dark')">
                        <?= fhIcon('moon', 15) ?> Dark
                    </button>
                    <button type="button" class="seg-btn" data-set-theme="system" onclick="FHTheme.setTheme('system')">
                        <?= fhIcon('monitor', 15) ?> System
                    </button>
                </div>
            </div>

            <!-- Atmospheric Wallpapers -->
            <div class="appearance-group">
                <label class="form-label">Atmospheric Backdrop</label>
                <div class="wallpaper-grid" role="radiogroup" aria-label="Atmospheric wallpaper selection">
                    <button type="button" class="wallpaper-card" data-set-wallpaper="auto" onclick="FHTheme.setPref('wallpaper','auto')">
                        <span class="wallpaper-thumb wp-thumb-auto"></span>
                        <span>Adaptive Auto</span>
                    </button>
                    <button type="button" class="wallpaper-card" data-set-wallpaper="alpine-dawn" onclick="FHTheme.setPref('wallpaper','alpine-dawn')">
                        <span class="wallpaper-thumb" style="background-image:url('<?= e($fhAssetPrefix) ?>assets/wallpapers/alpine-dawn.jpg')"></span>
                        <span>Alpine Dawn</span>
                    </button>
                    <button type="button" class="wallpaper-card" data-set-wallpaper="arctic-mist" onclick="FHTheme.setPref('wallpaper','arctic-mist')">
                        <span class="wallpaper-thumb" style="background-image:url('<?= e($fhAssetPrefix) ?>assets/wallpapers/arctic-mist.jpg')"></span>
                        <span>Arctic Mist</span>
                    </button>
                    <button type="button" class="wallpaper-card" data-set-wallpaper="ocean-horizon" onclick="FHTheme.setPref('wallpaper','ocean-horizon')">
                        <span class="wallpaper-thumb" style="background-image:url('<?= e($fhAssetPrefix) ?>assets/wallpapers/ocean-horizon.jpg')"></span>
                        <span>Ocean Horizon</span>
                    </button>
                    <button type="button" class="wallpaper-card" data-set-wallpaper="midnight-landscape" onclick="FHTheme.setPref('wallpaper','midnight-landscape')">
                        <span class="wallpaper-thumb" style="background-image:url('<?= e($fhAssetPrefix) ?>assets/wallpapers/midnight-landscape.jpg')"></span>
                        <span>Midnight Peaks</span>
                    </button>
                    <button type="button" class="wallpaper-card" data-set-wallpaper="aurora-night" onclick="FHTheme.setPref('wallpaper','aurora-night')">
                        <span class="wallpaper-thumb" style="background-image:url('<?= e($fhAssetPrefix) ?>assets/wallpapers/aurora-night.jpg')"></span>
                        <span>Aurora Night</span>
                    </button>
                    <button type="button" class="wallpaper-card" data-set-wallpaper="abstract-atmosphere" onclick="FHTheme.setPref('wallpaper','abstract-atmosphere')">
                        <span class="wallpaper-thumb" style="background-image:url('<?= e($fhAssetPrefix) ?>assets/wallpapers/abstract-atmosphere.jpg')"></span>
                        <span>Abstract Silk</span>
                    </button>
                </div>
            </div>

            <!-- 6 Accent Personalization Presets -->
            <div class="appearance-group">
                <label class="form-label">Accent Palette (Semantic status colors stay preserved)</label>
                <div class="accent-grid" role="radiogroup" aria-label="Accent color theme">
                    <button type="button" class="accent-chip" data-set-accent="blue" onclick="FHTheme.setAccent('blue')">
                        <span class="accent-swatch" style="background:linear-gradient(135deg,#376DE8,#27B8CE)"></span>
                        <span>Ocean Blue</span>
                    </button>
                    <button type="button" class="accent-chip" data-set-accent="cyan" onclick="FHTheme.setAccent('cyan')">
                        <span class="accent-swatch" style="background:linear-gradient(135deg,#0891B2,#27B8CE)"></span>
                        <span>Glacier Cyan</span>
                    </button>
                    <button type="button" class="accent-chip" data-set-accent="emerald" onclick="FHTheme.setAccent('emerald')">
                        <span class="accent-swatch" style="background:linear-gradient(135deg,#13805B,#22B57D)"></span>
                        <span>Emerald</span>
                    </button>
                    <button type="button" class="accent-chip" data-set-accent="amethyst" onclick="FHTheme.setAccent('amethyst')">
                        <span class="accent-swatch" style="background:linear-gradient(135deg,#6B5AE0,#9A88FF)"></span>
                        <span>Amethyst</span>
                    </button>
                    <button type="button" class="accent-chip" data-set-accent="rose" onclick="FHTheme.setAccent('rose')">
                        <span class="accent-swatch" style="background:linear-gradient(135deg,#D6336C,#F06595)"></span>
                        <span>Rose</span>
                    </button>
                    <button type="button" class="accent-chip" data-set-accent="amber" onclick="FHTheme.setAccent('amber')">
                        <span class="accent-swatch" style="background:linear-gradient(135deg,#C46E12,#F59F00)"></span>
                        <span>Amber</span>
                    </button>
                </div>
            </div>

            <!-- Glass Optical Controls & Accessibility -->
            <div class="appearance-toggles-grid">
                <div class="appearance-group" style="margin-bottom:0">
                    <label class="form-label">Glass Transparency</label>
                    <div class="segmented-control">
                        <button type="button" class="seg-btn" data-set-opacity="clear" onclick="FHTheme.setPref('glassOpacity','clear')">Clear</button>
                        <button type="button" class="seg-btn" data-set-opacity="balanced" onclick="FHTheme.setPref('glassOpacity','balanced')">Balanced</button>
                        <button type="button" class="seg-btn" data-set-opacity="frosted" onclick="FHTheme.setPref('glassOpacity','frosted')">Frosted</button>
                    </div>
                </div>

                <div class="appearance-group" style="margin-bottom:0">
                    <label class="form-label">Optical Blur Intensity</label>
                    <div class="segmented-control">
                        <button type="button" class="seg-btn" data-set-blur="subtle" onclick="FHTheme.setPref('glassBlur','subtle')">Soft</button>
                        <button type="button" class="seg-btn" data-set-blur="medium" onclick="FHTheme.setPref('glassBlur','medium')">Medium</button>
                        <button type="button" class="seg-btn" data-set-blur="deep" onclick="FHTheme.setPref('glassBlur','deep')">Deep</button>
                    </div>
                </div>

                <div class="appearance-group" style="margin-bottom:0">
                    <label class="form-label">Backdrop Dimming</label>
                    <div class="segmented-control">
                        <button type="button" class="seg-btn" data-set-dim="low" onclick="FHTheme.setPref('bgDim','low')">Bright</button>
                        <button type="button" class="seg-btn" data-set-dim="medium" onclick="FHTheme.setPref('bgDim','medium')">Balanced</button>
                        <button type="button" class="seg-btn" data-set-dim="high" onclick="FHTheme.setPref('bgDim','high')">Dimmed</button>
                    </div>
                </div>

                <div class="appearance-group" style="margin-bottom:0">
                    <label class="form-label">Layout Density</label>
                    <div class="segmented-control">
                        <button type="button" class="seg-btn" data-set-density="comfortable" onclick="FHTheme.setPref('density','comfortable')">Comfortable</button>
                        <button type="button" class="seg-btn" data-set-density="compact" onclick="FHTheme.setPref('density','compact')">Compact</button>
                    </div>
                </div>

                <div class="appearance-group" style="margin-bottom:0">
                    <label class="form-label">Sidebar Material</label>
                    <div class="segmented-control">
                        <button type="button" class="seg-btn" data-set-sidebar="glass" onclick="FHTheme.setPref('sidebarStyle','glass')">Pure Glass</button>
                        <button type="button" class="seg-btn" data-set-sidebar="tinted" onclick="FHTheme.setPref('sidebarStyle','tinted')">Accent Tint</button>
                    </div>
                </div>

                <div class="appearance-group" style="margin-bottom:0">
                    <label class="form-label">Motion Intensity</label>
                    <div class="segmented-control">
                        <button type="button" class="seg-btn" data-set-motion="full" onclick="FHTheme.setPref('motion','full')">Fluid</button>
                        <button type="button" class="seg-btn" data-set-motion="reduced" onclick="FHTheme.setPref('motion','reduced')">Subtle</button>
                        <button type="button" class="seg-btn" data-set-motion="off" onclick="FHTheme.setPref('motion','off')">Off</button>
                    </div>
                </div>

                <div class="appearance-group" style="margin-bottom:0">
                    <label class="form-label">Reduced Transparency</label>
                    <div class="segmented-control">
                        <button type="button" class="seg-btn" data-set-reduced-transparency="off" onclick="FHTheme.setPref('reducedTransparency','off')">Standard Glass</button>
                        <button type="button" class="seg-btn" data-set-reduced-transparency="on" onclick="FHTheme.setPref('reducedTransparency','on')">High Opacity</button>
                    </div>
                </div>

                <div class="appearance-group" style="margin-bottom:0">
                    <label class="form-label">Ambient Lighting</label>
                    <div class="segmented-control">
                        <button type="button" class="seg-btn" data-set-ambient="on" onclick="FHTheme.setPref('ambient','on')">Enabled</button>
                        <button type="button" class="seg-btn" data-set-ambient="off" onclick="FHTheme.setPref('ambient','off')">Clean</button>
                    </div>
                </div>
            </div>
        </div>
        <div class="modal-footer" style="justify-content:space-between">
            <button type="button" class="btn btn-ghost btn-sm" onclick="FHTheme.restoreDefaults()">
                <?= fhIcon('refresh', 14) ?> Restore Defaults
            </button>
            <button type="button" class="btn btn-primary" onclick="FHUI.closeModal('fhAppearanceModal')">Done</button>
        </div>
    </div>
</div>

<!-- Authenticated Receipt Preview Modal (Supports Watermark Overlay) -->
<div class="modal-overlay" id="receiptModal" role="dialog" aria-modal="true" aria-labelledby="receiptModalTitle">
    <div class="modal lg-elevated" style="max-width:780px">
        <div class="modal-header">
            <h2 id="receiptModalTitle">Receipt Document</h2>
            <button type="button" class="modal-close" onclick="FHUI.closeModal('receiptModal')" aria-label="Close"><?= fhIcon('close', 18) ?></button>
        </div>
        <div class="modal-body sensitive-copy-guard" id="receiptModalBody" style="text-align:center;position:relative"></div>
        <div class="modal-footer">
            <a id="receiptDownloadLink" href="#" class="btn btn-primary" target="_blank"><?= fhIcon('download', 15) ?> Download File</a>
            <button type="button" class="btn btn-secondary" onclick="FHUI.closeModal('receiptModal')">Close</button>
        </div>
    </div>
</div>

<!-- Toast Region -->
<div class="toast-container" id="toastContainer" aria-live="polite" aria-atomic="true"></div>

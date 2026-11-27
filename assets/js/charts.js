/**
 * Finance Hub — Native Canvas & SVG Visualizations
 * Dynamically reads Liquid Glass theme & accent CSS tokens.
 */
(function (global) {
    function getPalette() {
        const cs = getComputedStyle(document.documentElement);
        return {
            primary:   cs.getPropertyValue('--fh-accent').trim() || '#376DE8',
            accent:    cs.getPropertyValue('--fh-accent-secondary').trim() || '#27B8CE',
            success:   cs.getPropertyValue('--status-success').trim() || '#158055',
            warning:   cs.getPropertyValue('--status-warning').trim() || '#B4690E',
            error:     cs.getPropertyValue('--status-error').trim() || '#C83A4B',
            text:      cs.getPropertyValue('--text-primary').trim() || '#17263D',
            muted:     cs.getPropertyValue('--text-secondary').trim() || '#43546B',
            grid:      cs.getPropertyValue('--border-color').trim() || 'rgba(23,38,61,0.12)',
            surface:   cs.getPropertyValue('--bg-surface-solid').trim() || '#F6F9FE'
        };
    }

    function isPrivacyMasked() {
        return document.documentElement.getAttribute('data-privacy') === 'on';
    }

    function fmtCompact(val, symbol) {
        if (isPrivacyMasked()) return symbol + '••••';
        const num = Number(val) || 0;
        if (num >= 10000000) return symbol + (num / 10000000).toFixed(1) + 'Cr';
        if (num >= 100000) return symbol + (num / 100000).toFixed(1) + 'L';
        if (num >= 1000) return symbol + (num / 1000).toFixed(1) + 'K';
        return symbol + num.toFixed(0);
    }

    function fmtExact(val, symbol) {
        if (isPrivacyMasked()) return symbol + '•••••';
        return symbol + (Number(val) || 0).toLocaleString('en-IN', {
            minimumFractionDigits: 2,
            maximumFractionDigits: 2
        });
    }

    function ensureTooltip(wrap) {
        let tip = wrap.querySelector('.chart-tooltip');
        if (!tip) {
            tip = document.createElement('div');
            tip.className = 'chart-tooltip';
            wrap.appendChild(tip);
        }
        return tip;
    }

    function bindTooltipEvents(canvas, parent, currencySymbol) {
        if (canvas._fhBound || !parent) return;
        canvas._fhBound = true;
        const tip = ensureTooltip(parent);

        const handlePoint = (clientX, clientY) => {
            const rect = canvas.getBoundingClientRect();
            const mx = clientX - rect.left;
            const my = clientY - rect.top;
            const zones = canvas._hitZones || [];
            let zone = null;

            if (canvas._hitMode === 'radial') {
                const cx = rect.width / 2;
                const cy = rect.height / 2;
                const dist = Math.hypot(mx - cx, my - cy);
                if (dist <= canvas._outerR && dist >= canvas._innerR) {
                    let ang = Math.atan2(my - cy, mx - cx);
                    if (ang < -Math.PI / 2) ang += Math.PI * 2;
                    zone = zones.find(z => ang >= z.a0 && ang <= z.a1);
                }
            } else {
                zone = zones.find(z => mx >= z.x1 && mx <= z.x2);
            }

            if (!zone) {
                tip.style.display = 'none';
                return;
            }

            tip.innerHTML = `<div style="font-weight:700;margin-bottom:4px;color:var(--fh-accent)">${zone.label}</div>` +
                zone.items.map(it =>
                    `<div style="display:flex;justify-content:space-between;gap:14px"><span>${it.name}:</span><strong class="num">${fmtExact(it.value, currencySymbol)}</strong></div>`
                ).join('');
            tip.style.display = 'block';
            tip.style.left = Math.min(rect.width - tip.offsetWidth - 8, Math.max(8, (zone.cx || mx) - tip.offsetWidth / 2)) + 'px';
            tip.style.top = '8px';
        };

        canvas.addEventListener('pointermove', (e) => handlePoint(e.clientX, e.clientY));
        canvas.addEventListener('pointerdown', (e) => handlePoint(e.clientX, e.clientY));
        canvas.addEventListener('pointerleave', () => { tip.style.display = 'none'; });
    }

    function drawAreaTrendChart(canvas, labels, seriesList, currencySymbol = '₹') {
        if (!canvas) return;
        const pal = getPalette();
        const parent = canvas.parentElement;
        const width = Math.max(280, parent ? parent.clientWidth : 600);
        const height = 260;
        const dpr = window.devicePixelRatio || 1;
        canvas.width = width * dpr;
        canvas.height = height * dpr;
        canvas.style.width = width + 'px';
        canvas.style.height = height + 'px';

        const ctx = canvas.getContext('2d');
        ctx.scale(dpr, dpr);

        let maxVal = 0;
        seriesList.forEach(s => s.values.forEach(v => { if (v > maxVal) maxVal = v; }));
        const hasData = labels.length > 0 && maxVal > 0;
        const niceMax = maxVal > 0 ? maxVal * 1.18 : 1000;

        const padTop = 20, padRight = 16, padBottom = 34, padLeft = 60;
        const plotW = width - padLeft - padRight;
        const plotH = height - padTop - padBottom;
        const stepX = labels.length > 1 ? plotW / (labels.length - 1) : plotW;

        const drawFrame = (progress) => {
            ctx.clearRect(0, 0, width, height);
            ctx.font = '11px Inter, sans-serif';
            ctx.textAlign = 'right';
            ctx.textBaseline = 'middle';

            for (let i = 0; i <= 4; i++) {
                const ratio = i / 4;
                const y = padTop + plotH - ratio * plotH;
                ctx.strokeStyle = pal.grid;
                ctx.lineWidth = 1;
                ctx.beginPath();
                ctx.moveTo(padLeft, y);
                ctx.lineTo(padLeft + plotW, y);
                ctx.stroke();

                ctx.fillStyle = pal.muted;
                ctx.fillText(fmtCompact(niceMax * ratio, currencySymbol), padLeft - 8, y);
            }

            if (!hasData) {
                ctx.fillStyle = pal.muted;
                ctx.textAlign = 'center';
                ctx.fillText('No expense records recorded for this period yet.', padLeft + plotW / 2, padTop + plotH / 2);
                return;
            }

            seriesList.forEach((s) => {
                const color = s.color === 'primary' ? pal.primary : (s.color === 'warning' ? pal.warning : pal.accent);
                const pts = s.values.map((v, idx) => ({
                    x: padLeft + idx * stepX,
                    y: padTop + plotH - (Math.max(0, Number(v) || 0) * progress / niceMax) * plotH
                }));
                if (!pts.length) return;

                ctx.save();
                ctx.beginPath();
                ctx.moveTo(pts[0].x, padTop + plotH);
                pts.forEach((p, idx) => {
                    if (idx === 0) ctx.lineTo(p.x, p.y);
                    else {
                        const prev = pts[idx - 1];
                        const cx = (prev.x + p.x) / 2;
                        ctx.bezierCurveTo(cx, prev.y, cx, p.y, p.x, p.y);
                    }
                });
                ctx.lineTo(pts[pts.length - 1].x, padTop + plotH);
                ctx.closePath();

                const grad = ctx.createLinearGradient(0, padTop, 0, padTop + plotH);
                grad.addColorStop(0, color + '44');
                grad.addColorStop(1, color + '03');
                ctx.fillStyle = grad;
                ctx.fill();
                ctx.restore();

                ctx.beginPath();
                pts.forEach((p, idx) => {
                    if (idx === 0) ctx.moveTo(p.x, p.y);
                    else {
                        const prev = pts[idx - 1];
                        const cx = (prev.x + p.x) / 2;
                        ctx.bezierCurveTo(cx, prev.y, cx, p.y, p.x, p.y);
                    }
                });
                ctx.strokeStyle = color;
                ctx.lineWidth = 2.4;
                ctx.stroke();

                pts.forEach((p, idx) => {
                    if ((Number(s.values[idx]) || 0) > 0) {
                        ctx.beginPath();
                        ctx.arc(p.x, p.y, 3.6, 0, Math.PI * 2);
                        ctx.fillStyle = pal.surface;
                        ctx.fill();
                        ctx.lineWidth = 2;
                        ctx.strokeStyle = color;
                        ctx.stroke();
                    }
                });
            });

            ctx.fillStyle = pal.muted;
            ctx.textAlign = 'center';
            ctx.textBaseline = 'top';
            labels.forEach((lbl, idx) => {
                if (width < 430 && idx % 2 === 1) return;
                ctx.fillText(lbl, padLeft + idx * stepX, padTop + plotH + 10);
            });
        };

        canvas._hitMode = 'band';
        canvas._hitZones = labels.map((lbl, idx) => {
            const cx = padLeft + idx * stepX;
            return {
                x1: idx === 0 ? padLeft : cx - stepX / 2,
                x2: idx === labels.length - 1 ? padLeft + plotW : cx + stepX / 2,
                cx,
                label: lbl,
                items: seriesList.map(s => ({ name: s.label, value: Number(s.values[idx]) || 0 }))
            };
        });
        bindTooltipEvents(canvas, parent, currencySymbol);

        const skipAnim = global.FHMotion && global.FHMotion.isSubtleMotion();
        if (skipAnim || !hasData) {
            drawFrame(1);
            return;
        }
        const t0 = performance.now();
        const anim = (now) => {
            const p = Math.min(1, (now - t0) / 420);
            drawFrame(1 - Math.pow(1 - p, 3));
            if (p < 1) requestAnimationFrame(anim);
        };
        requestAnimationFrame(anim);
    }

    function drawGroupedBarChart(canvas, labels, seriesList, currencySymbol = '₹') {
        if (!canvas) return;
        const pal = getPalette();
        const parent = canvas.parentElement;
        const width = Math.max(280, parent ? parent.clientWidth : 600);
        const height = 260;
        const dpr = window.devicePixelRatio || 1;
        canvas.width = width * dpr;
        canvas.height = height * dpr;
        canvas.style.width = width + 'px';
        canvas.style.height = height + 'px';

        const ctx = canvas.getContext('2d');
        ctx.scale(dpr, dpr);

        let maxVal = 0;
        seriesList.forEach(s => s.values.forEach(v => { if (v > maxVal) maxVal = v; }));
        const hasData = labels.length > 0 && maxVal > 0;
        const niceMax = maxVal > 0 ? maxVal * 1.15 : 1000;

        const padTop = 20, padRight = 14, padBottom = 38, padLeft = 60;
        const plotW = width - padLeft - padRight;
        const plotH = height - padTop - padBottom;
        const groupW = labels.length ? plotW / labels.length : plotW;
        const barGap = 5;
        const barW = Math.min(28, Math.max(8, (groupW * 0.65 - barGap * (seriesList.length - 1)) / seriesList.length));
        const totalGroupW = barW * seriesList.length + barGap * (seriesList.length - 1);

        const drawFrame = (progress) => {
            ctx.clearRect(0, 0, width, height);
            ctx.font = '11px Inter, sans-serif';
            ctx.textAlign = 'right';
            ctx.textBaseline = 'middle';

            for (let i = 0; i <= 4; i++) {
                const ratio = i / 4;
                const y = padTop + plotH - ratio * plotH;
                ctx.strokeStyle = pal.grid;
                ctx.lineWidth = 1;
                ctx.beginPath();
                ctx.moveTo(padLeft, y);
                ctx.lineTo(padLeft + plotW, y);
                ctx.stroke();

                ctx.fillStyle = pal.muted;
                ctx.fillText(fmtCompact(niceMax * ratio, currencySymbol), padLeft - 8, y);
            }

            if (!labels.length) {
                ctx.fillStyle = pal.muted;
                ctx.textAlign = 'center';
                ctx.fillText('No branch records available yet.', padLeft + plotW / 2, padTop + plotH / 2);
                return;
            }

            labels.forEach((lbl, idx) => {
                const gx = padLeft + idx * groupW;
                const sx = gx + (groupW - totalGroupW) / 2;
                seriesList.forEach((s, sIdx) => {
                    const color = s.color === 'primary' ? pal.primary : (s.color === 'accent' ? pal.accent : s.color);
                    const val = Math.max(0, Number(s.values[idx]) || 0) * progress;
                    const barH = (val / niceMax) * plotH;
                    const x = sx + sIdx * (barW + barGap);
                    const y = padTop + plotH - barH;
                    if (barH > 0) {
                        ctx.fillStyle = color;
                        const r = Math.min(5, barW / 2, barH);
                        ctx.beginPath();
                        ctx.moveTo(x, y + barH);
                        ctx.lineTo(x, y + r);
                        ctx.quadraticCurveTo(x, y, x + r, y);
                        ctx.lineTo(x + barW - r, y);
                        ctx.quadraticCurveTo(x + barW, y, x + barW, y + r);
                        ctx.lineTo(x + barW, y + barH);
                        ctx.closePath();
                        ctx.fill();
                    }
                });
                ctx.fillStyle = pal.muted;
                ctx.textAlign = 'center';
                ctx.textBaseline = 'top';
                const shortLbl = lbl.length > 12 ? lbl.slice(0, 11) + '…' : lbl;
                ctx.fillText(shortLbl, gx + groupW / 2, padTop + plotH + 10);
            });
        };

        canvas._hitMode = 'band';
        canvas._hitZones = labels.map((lbl, idx) => {
            const gx = padLeft + idx * groupW;
            return {
                x1: gx,
                x2: gx + groupW,
                cx: gx + groupW / 2,
                label: lbl,
                items: seriesList.map(s => ({ name: s.label, value: Number(s.values[idx]) || 0 }))
            };
        });
        bindTooltipEvents(canvas, parent, currencySymbol);

        const skipAnim = global.FHMotion && global.FHMotion.isSubtleMotion();
        if (skipAnim || !hasData) {
            drawFrame(1);
            return;
        }
        const t0 = performance.now();
        const anim = (now) => {
            const p = Math.min(1, (now - t0) / 420);
            drawFrame(1 - Math.pow(1 - p, 3));
            if (p < 1) requestAnimationFrame(anim);
        };
        requestAnimationFrame(anim);
    }

    function drawDonutChart(canvas, slices, currencySymbol = '₹') {
        if (!canvas) return;
        const pal = getPalette();
        const parent = canvas.parentElement;
        const width = Math.max(240, parent ? parent.clientWidth : 340);
        const height = 240;
        const dpr = window.devicePixelRatio || 1;
        canvas.width = width * dpr;
        canvas.height = height * dpr;
        canvas.style.width = width + 'px';
        canvas.style.height = height + 'px';

        const ctx = canvas.getContext('2d');
        ctx.scale(dpr, dpr);
        ctx.clearRect(0, 0, width, height);

        const valid = (slices || []).filter(s => Number(s.value) > 0);
        const total = valid.reduce((a, b) => a + Number(b.value), 0);
        const cx = width / 2, cy = height / 2;
        const outerR = Math.min(width, height) * 0.39;
        const innerR = outerR * 0.62;

        if (!total) {
            ctx.beginPath();
            ctx.arc(cx, cy, (outerR + innerR) / 2, 0, Math.PI * 2);
            ctx.lineWidth = outerR - innerR;
            ctx.strokeStyle = pal.grid;
            ctx.stroke();

            ctx.fillStyle = pal.muted;
            ctx.font = '12px Inter, sans-serif';
            ctx.textAlign = 'center';
            ctx.textBaseline = 'middle';
            ctx.fillText('No approved spend yet', cx, cy);
            canvas._hitZones = [];
            return;
        }

        let angle = -Math.PI / 2;
        const zones = [];
        valid.forEach(s => {
            const frac = Number(s.value) / total;
            const span = frac * Math.PI * 2;
            ctx.beginPath();
            ctx.arc(cx, cy, outerR, angle, angle + span);
            ctx.arc(cx, cy, innerR, angle + span, angle, true);
            ctx.closePath();
            ctx.fillStyle = s.color || pal.primary;
            ctx.fill();

            zones.push({
                a0: angle,
                a1: angle + span,
                cx,
                label: s.label,
                items: [{ name: 'Amount', value: Number(s.value) }]
            });
            angle += span;
        });

        ctx.fillStyle = pal.muted;
        ctx.font = '11px Inter, sans-serif';
        ctx.textAlign = 'center';
        ctx.fillText('Approved', cx, cy - 9);
        ctx.fillStyle = pal.text;
        ctx.font = '700 14px Plus Jakarta Sans, sans-serif';
        ctx.fillText(fmtCompact(total, currencySymbol), cx, cy + 10);

        canvas._hitMode = 'radial';
        canvas._outerR = outerR;
        canvas._innerR = innerR;
        canvas._hitZones = zones;
        bindTooltipEvents(canvas, parent, currencySymbol);
    }

    function renderRadialGauge(container, pct, label = 'Used') {
        if (!container) return;
        const clamped = Math.min(100, Math.max(0, Number(pct) || 0));
        const r = 44;
        const circ = 2 * Math.PI * r;
        const offset = circ - (clamped / 100) * circ;
        const strokeColor = Number(pct) > 100 ? 'var(--status-error)' : (Number(pct) >= 80 ? 'var(--status-warning)' : 'var(--fh-accent)');
        container.innerHTML = `
            <svg width="114" height="114" viewBox="0 0 114 114" role="img" aria-label="${label}: ${pct}%">
                <circle cx="57" cy="57" r="${r}" fill="none" stroke="var(--bg-subtle)" stroke-width="10"/>
                <circle cx="57" cy="57" r="${r}" fill="none" stroke="${strokeColor}" stroke-width="10"
                        stroke-linecap="round" stroke-dasharray="${circ}" stroke-dashoffset="${offset}"
                        transform="rotate(-90 57 57)" style="transition:stroke-dashoffset 440ms var(--ease-fluid)"/>
                <text x="57" y="55" text-anchor="middle" font-family="var(--font-heading)" font-size="16" font-weight="800" fill="var(--text-primary)">${pct}%</text>
                <text x="57" y="72" text-anchor="middle" font-family="var(--font-body)" font-size="9.5" fill="var(--text-secondary)">${label}</text>
            </svg>
        `;
    }

    function renderHeatmap(container, daysInMonth, dailyRows, currencySymbol = '₹') {
        if (!container) return;
        if (!dailyRows || dailyRows.length < 2) {
            container.innerHTML = `
                <div class="empty-state" style="padding:1.4rem">
                    ${global.FHUI ? global.FHUI.emptySvg('ledger') : ''}
                    <h3>Insufficient Daily Data</h3>
                    <p style="font-size:0.82rem">The daily spending heatmap populates once at least 2 days contain approved expenses in the selected month.</p>
                </div>
            `;
            return;
        }
        const map = {};
        let maxAmt = 0;
        dailyRows.forEach(r => {
            map[r.day] = r;
            if (r.amount > maxAmt) maxAmt = r.amount;
        });

        let html = '<div class="heatmap-grid">';
        for (let d = 1; d <= daysInMonth; d++) {
            const entry = map[d];
            const intensity = entry && maxAmt > 0 ? Math.max(0.2, entry.amount / maxAmt) : 0;
            const bg = intensity > 0
                ? `color-mix(in srgb, var(--fh-accent) ${Math.round(intensity * 78)}%, var(--bg-subtle))`
                : 'var(--bg-subtle)';
            const txtColor = intensity > 0.55 ? '#FFFFFF' : 'var(--text-secondary)';
            const title = entry ? `Day ${d}: ${fmtExact(entry.amount, currencySymbol)} (${entry.count} claims)` : `Day ${d}: No approved spend`;
            html += `<div class="heatmap-cell" style="background:${bg};color:${txtColor}" title="${title}">${d}</div>`;
        }
        html += '</div>';
        container.innerHTML = html;
    }

    global.FHCharts = {
        drawAreaTrendChart,
        drawGroupedBarChart,
        drawDonutChart,
        renderRadialGauge,
        renderHeatmap,
        fmtCompact,
        fmtExact
    };
})(window);

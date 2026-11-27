/**
 * Finance Hub — Fluid Motion, Glass Specular Tracking & Number Interpolation
 */
(function (global) {
    function isMotionDisabled() {
        const attr = document.documentElement.getAttribute('data-motion');
        if (attr === 'off') return true;
        return global.matchMedia && global.matchMedia('(prefers-reduced-motion: reduce)').matches;
    }

    function isSubtleMotion() {
        return document.documentElement.getAttribute('data-motion') === 'reduced' || isMotionDisabled();
    }

    function animateNumber(el, targetVal, formatter) {
        if (!el) return;
        const end = Number(targetVal) || 0;
        const fmt = typeof formatter === 'function' ? formatter : (v) => String(Math.round(v));

        if (isSubtleMotion()) {
            el.textContent = fmt(end);
            el.dataset.prevVal = String(end);
            return;
        }

        const start = Number(el.dataset.prevVal || 0);
        el.dataset.prevVal = String(end);
        if (Math.abs(end - start) < 0.01) {
            el.textContent = fmt(end);
            return;
        }

        const duration = 450;
        const t0 = performance.now();
        function step(now) {
            const p = Math.min(1, (now - t0) / duration);
            const eased = 1 - Math.pow(1 - p, 3);
            el.textContent = fmt(start + (end - start) * eased);
            if (p < 1) {
                requestAnimationFrame(step);
            } else {
                el.textContent = fmt(end);
            }
        }
        requestAnimationFrame(step);
    }

    function initPointerReflections() {
        if (isMotionDisabled() || (global.matchMedia && global.matchMedia('(pointer: coarse)').matches)) return;

        document.addEventListener('pointermove', (e) => {
            if (document.hidden) return;
            const glass = e.target.closest('.lg-interactive');
            if (glass) {
                const r = glass.getBoundingClientRect();
                glass.style.setProperty('--mx', (e.clientX - r.left) + 'px');
                glass.style.setProperty('--my', (e.clientY - r.top) + 'px');
            }
            const btn = e.target.closest('.btn');
            if (btn) {
                const r = btn.getBoundingClientRect();
                btn.style.setProperty('--px', (e.clientX - r.left) + 'px');
                btn.style.setProperty('--py', (e.clientY - r.top) + 'px');
            }
        }, { passive: true });
    }

    function initStageTilt() {
        const stage = document.querySelector('[data-tilt-stage]');
        if (!stage || isSubtleMotion()) return;
        if (global.matchMedia && global.matchMedia('(pointer: coarse)').matches) return;

        stage.addEventListener('pointermove', (e) => {
            if (document.hidden || global.innerWidth < 1024) return;
            const rect = stage.getBoundingClientRect();
            const nx = ((e.clientX - rect.left) / rect.width - 0.5) * 2;
            const ny = ((e.clientY - rect.top) / rect.height - 0.5) * 2;
            stage.style.setProperty('--tilt-y', (nx * 4).toFixed(2) + 'deg');
            stage.style.setProperty('--tilt-x', (-ny * 4).toFixed(2) + 'deg');
        });
        stage.addEventListener('pointerleave', () => {
            stage.style.setProperty('--tilt-y', '0deg');
            stage.style.setProperty('--tilt-x', '0deg');
        });
    }

    function initScrollReveal() {
        const els = document.querySelectorAll('.fh-reveal');
        if (!els.length || isMotionDisabled() || !('IntersectionObserver' in global)) return;

        els.forEach((el, idx) => {
            el.style.opacity = '0';
            el.style.transform = 'translateY(14px)';
            el.style.transition = `opacity 380ms var(--ease-fluid) ${Math.min(idx * 45, 220)}ms, transform 380ms var(--ease-fluid) ${Math.min(idx * 45, 220)}ms`;
        });

        const obs = new IntersectionObserver((entries) => {
            entries.forEach(entry => {
                if (entry.isIntersecting) {
                    entry.target.style.opacity = '1';
                    entry.target.style.transform = 'translateY(0)';
                    obs.unobserve(entry.target);
                }
            });
        }, { threshold: 0.08 });

        els.forEach(el => obs.observe(el));
    }

    document.addEventListener('DOMContentLoaded', () => {
        initPointerReflections();
        initStageTilt();
        initScrollReveal();
    });

    global.FHMotion = {
        animateNumber,
        isMotionDisabled,
        isSubtleMotion
    };
})(window);

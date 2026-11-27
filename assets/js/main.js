/**
 * Finance Hub — Landing Page Interactions, Showcase & Workflow Navigation
 */
document.addEventListener('DOMContentLoaded', () => {
    const headerWrap = document.getElementById('landingHeaderWrap');
    const mobileBtn = document.getElementById('mobileMenuBtn');
    const navMenu = document.getElementById('navMenu');

    // Scroll-elevated floating glass navbar
    if (headerWrap) {
        const onScroll = () => {
            headerWrap.classList.toggle('is-scrolled', window.scrollY > 24);
        };
        window.addEventListener('scroll', onScroll, { passive: true });
        onScroll();
    }

    if (mobileBtn && navMenu) {
        mobileBtn.addEventListener('click', () => {
            const open = !navMenu.classList.contains('active');
            navMenu.classList.toggle('active', open);
            mobileBtn.setAttribute('aria-expanded', open ? 'true' : 'false');
        });
        navMenu.querySelectorAll('a').forEach(link => {
            link.addEventListener('click', () => {
                navMenu.classList.remove('active');
                mobileBtn.setAttribute('aria-expanded', 'false');
            });
        });
    }

    // Hero Interactive Workspace Preview Bar Tooltips (Illustrative Public Data)
    const bars = document.querySelectorAll('.fh-mini-bar');
    const barReadout = document.getElementById('heroBarReadout');
    if (bars.length && barReadout) {
        bars.forEach(bar => {
            const updateReadout = () => {
                bars.forEach(b => b.classList.remove('active'));
                bar.classList.add('active');
                barReadout.textContent = `${bar.dataset.month}: ${bar.dataset.amount}`;
            };
            bar.addEventListener('pointerenter', updateReadout);
            bar.addEventListener('click', updateReadout);
            bar.addEventListener('focus', updateReadout);
        });
    }

    // 6-Step Interactive Workflow Explainer
    const wfSteps = document.querySelectorAll('.fh-workflow-step');
    const wfDetail = document.getElementById('workflowDetailText');
    if (wfSteps.length && wfDetail) {
        const wfMessages = {
            '1': 'Branch managers record vendor details, amounts, dates, and optional notes with draft saving or immediate submission.',
            '2': 'Attached images and PDFs are validated on the server and protected inside the encrypted document vault.',
            '3': 'Reviewers inspect branch claims alongside duplicate warnings, statistical anomaly indicators, and available budget.',
            '4': 'Authorized administrators approve or reject claims in one deliberate action—with mandatory feedback when rejected.',
            '5': 'Approved totals immediately recalculate branch remaining budgets, pacing alerts, and monthly comparisons.',
            '6': 'Filterable ledgers, category analytics, CSV spreadsheets, and print-ready executive packs stay synchronized.'
        };
        wfSteps.forEach(btn => {
            btn.addEventListener('click', () => {
                wfSteps.forEach(b => b.classList.remove('active'));
                btn.classList.add('active');
                wfDetail.textContent = wfMessages[btn.dataset.step] || '';
            });
        });
    }

    // Role Experience Switcher (Admin vs Branch Manager)
    const roleData = {
        admin: {
            badge: 'Administrator Experience',
            title: 'Total command over every branch budget',
            desc: 'Monitor regional spending side-by-side, catch duplicate invoices before payout, configure threshold alerts, and export verified executive packs.',
            bullets: [
                'Multi-branch allocation caps with automated 50/75/90/100% pacing insights',
                'Contextual side panel displaying receipts, audit trail, and duplicate checks',
                'Expiring manager invitation tokens and granular account access controls'
            ],
            cardLabel: 'Illustrative Organization Cap',
            cardVal: '₹8,50,000.00',
            cardStatus: '64.2% Utilized'
        },
        manager: {
            badge: 'Branch Manager Experience',
            title: 'Fast submission with zero guesswork',
            desc: 'See exact remaining branch allowance before purchasing, preview receipts before sending, and follow every decision step on a transparent timeline.',
            bullets: [
                'Clear available-budget hero meter plus instant projected impact while typing',
                'Save incomplete claims as drafts or resubmit corrected entries cleanly',
                'Mobile-first quick-submit sheet with drag-and-drop receipt vault upload'
            ],
            cardLabel: 'Illustrative Branch Allowance',
            cardVal: '₹1,20,000.00',
            cardStatus: '₹42,800 Remaining'
        }
    };

    const roleBtns = document.querySelectorAll('[data-role-tab]');
    const rolePanel = document.getElementById('roleShowcaseContent');
    const roleCard = document.getElementById('roleShowcaseCard');
    if (roleBtns.length && rolePanel && roleCard) {
        const setRole = (role) => {
            const d = roleData[role] || roleData.admin;
            roleBtns.forEach(b => b.classList.toggle('active', b.dataset.roleTab === role));
            rolePanel.innerHTML = `
                <span class="badge badge-accent" style="margin-bottom:10px">${d.badge}</span>
                <h3 style="font-size:1.45rem;margin-bottom:8px">${d.title}</h3>
                <p style="color:var(--text-secondary);margin-bottom:1rem">${d.desc}</p>
                <ul style="display:grid;gap:8px;list-style:none">
                    ${d.bullets.map(item => `<li style="display:flex;align-items:flex-start;gap:8px;font-size:0.9rem"><span style="color:var(--status-success);font-weight:700">&#10003;</span><span>${item}</span></li>`).join('')}
                </ul>
            `;
            roleCard.innerHTML = `
                <span class="badge badge-info" style="margin-bottom:10px">Illustrative Preview</span>
                <div style="font-size:0.82rem;color:var(--text-secondary)">${d.cardLabel}</div>
                <div class="num" style="font-size:1.75rem;font-weight:800;margin:6px 0">${d.cardVal}</div>
                <span class="badge badge-success">${d.cardStatus}</span>
            `;
        };
        roleBtns.forEach(btn => btn.addEventListener('click', () => setRole(btn.dataset.roleTab)));
        setRole('admin');
    }
});

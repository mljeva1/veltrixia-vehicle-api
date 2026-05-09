@extends('layouts.app')

@section('title', 'Pricing — Veltrixia')
@section('meta_description', 'Transparent, developer-friendly pricing. Start free, scale when ready. No hidden fees.')

@section('head')
<style>
    body { background-image:
        linear-gradient(rgba(255,255,255,0.015) 1px, transparent 1px),
        linear-gradient(90deg, rgba(255,255,255,0.015) 1px, transparent 1px);
        background-size: 40px 40px;
    }

    .pricing-hero {
        padding: 5rem 0 3rem;
        text-align: center;
        position: relative;
    }
    .pricing-hero::before {
        content:'';
        position:absolute; top:0; left:50%; transform:translateX(-50%);
        width:600px; height:300px;
        background: radial-gradient(ellipse, rgba(109,68,255,0.08) 0%, transparent 70%);
        pointer-events:none;
    }
    .pricing-tag {
        display:inline-flex; align-items:center; gap:.4rem;
        font-family:'JetBrains Mono',monospace; font-size:.68rem;
        color:rgba(109,68,255,0.9); letter-spacing:.12em; text-transform:uppercase;
        border:1px solid rgba(109,68,255,0.2); border-radius:3px;
        padding:.25rem .7rem; margin-bottom:1.25rem;
    }
    .pricing-title { font-size:clamp(2rem,5vw,3.5rem); font-weight:900; letter-spacing:-.04em; color:#fff; margin-bottom:.75rem; }
    .pricing-sub { font-size:1rem; color:var(--text-2); max-width:500px; margin:0 auto; }

    /* ── Plans grid ── */
    .plans-grid {
        display: grid;
        grid-template-columns: 1fr 1fr 1fr 1fr;
        gap: 1px;
        background: var(--border);
        border: 1px solid var(--border);
        max-width: 1100px;
        margin: 0 auto 5rem;
    }
    .plan-card {
        background: var(--bg);
        padding: 2rem;
        display: flex; flex-direction: column;
        position: relative;
        transition: background .2s;
    }
    .plan-card:hover { background: var(--bg-2); }
    .plan-card.featured {
        background: var(--bg-2);
        border-top: 2px solid #6d44ff;
    }
    .plan-featured-tag {
        position:absolute; top:-1px; left:50%; transform:translateX(-50%);
        background:linear-gradient(135deg,#6d44ff,#8b5cf6);
        color:#fff; font-size:.62rem; font-weight:700; letter-spacing:.1em;
        text-transform:uppercase; padding:.2rem .75rem; border-radius:0 0 6px 6px;
        white-space:nowrap;
    }
    .plan-name {
        font-family:'JetBrains Mono',monospace;
        font-size:.72rem; color:var(--text-3);
        text-transform:uppercase; letter-spacing:.1em;
        margin-bottom:.75rem;
    }
    .plan-price {
        font-size:2.4rem; font-weight:900; color:#fff;
        letter-spacing:-.04em; line-height:1;
        display:flex; align-items:baseline; gap:.2rem;
    }
    .plan-price sub { font-size:.9rem; font-weight:400; color:var(--text-2); margin-bottom:.2rem; }
    .plan-price-note { font-size:.75rem; color:var(--text-3); margin-top:.35rem; margin-bottom:1.5rem; }
    .plan-divider { height:1px; background:var(--border); margin:1rem 0; }
    .plan-features { list-style:none; display:flex; flex-direction:column; gap:.6rem; flex:1; }
    .plan-feature {
        display:flex; align-items:flex-start; gap:.55rem;
        font-size:.83rem; color:var(--text-2); line-height:1.4;
    }
    .plan-feature::before { content:'·'; color:var(--accent-2); flex-shrink:0; font-weight:700; font-size:1.1rem; line-height:1; }
    .plan-feature.dim::before { color:var(--text-3); }
    .plan-feature.dim { color:var(--text-3); }
    .plan-action { margin-top:1.75rem; }
    .plan-limit { font-family:'JetBrains Mono',monospace; font-size:1rem; font-weight:700; color:#fff; }

    /* ── FAQ ── */
    .faq-grid { display:grid; grid-template-columns:1fr 1fr; gap:1.5rem; max-width:900px; margin:0 auto; }
    .faq-item { padding:1.5rem; background:var(--bg-2); border:1px solid var(--border); }
    .faq-q { font-size:.9rem; font-weight:700; color:#fff; margin-bottom:.5rem; }
    .faq-a { font-size:.83rem; color:var(--text-2); line-height:1.65; }

    /* ── Compare table ── */
    .cmp-section { padding: 4rem 0 5rem; background:var(--bg-2); border-top:1px solid var(--border); border-bottom:1px solid var(--border); margin-bottom:5rem; }
    .cmp-table { width:100%; border-collapse:collapse; max-width:900px; margin:0 auto; }
    .cmp-table th {
        padding:.75rem 1rem; font-size:.75rem; font-weight:700; color:var(--text-2);
        text-transform:uppercase; letter-spacing:.06em; border-bottom:1px solid var(--border);
        text-align:left;
    }
    .cmp-table th:not(:first-child) { text-align:center; }
    .cmp-table th.featured-col { color:#a78bfa; }
    .cmp-table td { padding:.65rem 1rem; font-size:.85rem; color:var(--text); border-bottom:1px solid rgba(255,255,255,.04); }
    .cmp-table td:not(:first-child) { text-align:center; }
    .cmp-table tr:last-child td { border-bottom:none; }
    .cmp-check { color:#34d399; } .cmp-x { color:var(--text-3); } .cmp-dash { color:var(--text-3); }

    #checkout-alert { display:none; margin-bottom:1rem; }

    /* Loading skeleton for plan cards */
    .skeleton {
        background: linear-gradient(90deg, rgba(255,255,255,0.04) 25%, rgba(255,255,255,0.08) 50%, rgba(255,255,255,0.04) 75%);
        background-size: 400% 100%;
        animation: shimmer 1.4s ease infinite;
        border-radius: 4px;
        height: 14px;
        width: 100%;
    }
    @keyframes shimmer { 0%{background-position:100% 0} 100%{background-position:-100% 0} }

    /* Current plan button */
    .btn-current-plan {
        background: rgba(0,212,170,0.08) !important;
        border: 1px solid rgba(0,212,170,0.25) !important;
        color: #34d399 !important;
        cursor: default !important;
    }

    @media(max-width:900px){
        .plans-grid{grid-template-columns:1fr 1fr;}
        .faq-grid{grid-template-columns:1fr;}
    }
    @media(max-width:560px){
        .plans-grid{grid-template-columns:1fr;}
        .cmp-section{display:none;}
    }
</style>
@endsection

@section('navbar')
<nav class="navbar">
    <a href="{{ route('home') }}" class="navbar-logo">
        <span class="logo-mark">V/</span>
        Veltrixia
    </a>
    <ul class="navbar-nav">
        <li><a href="{{ route('home') }}">Home</a></li>
        <li><a href="/docs" target="_blank">Docs</a></li>
        <li><a href="{{ route('pricing') }}" class="active">Pricing</a></li>
    </ul>
    <div class="navbar-actions" id="navbar-actions-pricing">
        @auth
            <a href="{{ route('dashboard') }}" class="btn btn-ghost btn-sm">Dashboard</a>
            <a href="{{ route('dashboard') }}" class="btn btn-primary btn-sm">My Workspace →</a>
        @else
            <a href="{{ route('login.page') }}" class="btn btn-ghost btn-sm">Log in</a>
            <a href="{{ route('register.page') }}" class="btn btn-primary btn-sm">Get Started</a>
        @endauth
        <button class="menu-toggle" id="menu-toggle" aria-label="Toggle navigation">
            <span></span><span></span><span></span>
        </button>
    </div>
</nav>
<div id="mobile-menu" class="mobile-menu">
    <a href="{{ route('home') }}">Home</a>
    <a href="/docs" target="_blank">API Docs</a>
    <a href="{{ route('pricing') }}">Pricing</a>
    @auth
        <a href="{{ route('dashboard') }}" class="mobile-cta">Dashboard →</a>
    @else
        <a href="{{ route('register.page') }}" class="mobile-cta">Get Started Free</a>
    @endauth
</div>
@endsection

@section('content')

<section class="pricing-hero">
    <div class="container">
        <div class="pricing-tag">// pricing</div>
        <h1 class="pricing-title">Straightforward.<br>No surprises.</h1>
        <p class="pricing-sub">Start free. Pay only when you're ready to go live. Cancel anytime.</p>
    </div>
</section>

<section style="padding-bottom:1rem;">
    <div class="container">
        <div id="checkout-alert" class="alert"></div>
        <!-- Plan cards are rendered by JS after fetching /api/v1/plans -->
        <div class="plans-grid" id="plans-grid">
            <!-- Loading skeletons -->
            <div class="plan-card" id="plan-skel-1" style="gap:.75rem;">
                <div class="skeleton" style="width:40%;height:12px;"></div>
                <div class="skeleton" style="width:60%;height:36px;"></div>
                <div class="skeleton" style="width:50%;height:10px;"></div>
                <div class="skeleton" style="width:80%;height:12px;"></div>
                <div style="height:1px;background:var(--border);margin:.5rem 0;"></div>
                <div class="skeleton" style="height:10px;"></div>
                <div class="skeleton" style="width:85%;height:10px;"></div>
                <div class="skeleton" style="width:70%;height:10px;"></div>
                <div class="skeleton" style="margin-top:auto;height:34px;border-radius:4px;"></div>
            </div>
            <div class="plan-card" id="plan-skel-2" style="gap:.75rem;">
                <div class="skeleton" style="width:40%;height:12px;"></div>
                <div class="skeleton" style="width:60%;height:36px;"></div>
                <div class="skeleton" style="width:50%;height:10px;"></div>
                <div class="skeleton" style="width:80%;height:12px;"></div>
                <div style="height:1px;background:var(--border);margin:.5rem 0;"></div>
                <div class="skeleton" style="height:10px;"></div>
                <div class="skeleton" style="width:85%;height:10px;"></div>
                <div class="skeleton" style="width:70%;height:10px;"></div>
                <div class="skeleton" style="margin-top:auto;height:34px;border-radius:4px;"></div>
            </div>
            <div class="plan-card featured" id="plan-skel-3" style="gap:.75rem;">
                <div class="skeleton" style="width:40%;height:12px;"></div>
                <div class="skeleton" style="width:60%;height:36px;"></div>
                <div class="skeleton" style="width:50%;height:10px;"></div>
                <div class="skeleton" style="width:80%;height:12px;"></div>
                <div style="height:1px;background:var(--border);margin:.5rem 0;"></div>
                <div class="skeleton" style="height:10px;"></div>
                <div class="skeleton" style="width:85%;height:10px;"></div>
                <div class="skeleton" style="width:70%;height:10px;"></div>
                <div class="skeleton" style="margin-top:auto;height:34px;border-radius:4px;"></div>
            </div>
            <div class="plan-card" id="plan-skel-4" style="gap:.75rem;">
                <div class="skeleton" style="width:40%;height:12px;"></div>
                <div class="skeleton" style="width:60%;height:36px;"></div>
                <div class="skeleton" style="width:50%;height:10px;"></div>
                <div class="skeleton" style="width:80%;height:12px;"></div>
                <div style="height:1px;background:var(--border);margin:.5rem 0;"></div>
                <div class="skeleton" style="height:10px;"></div>
                <div class="skeleton" style="width:85%;height:10px;"></div>
                <div class="skeleton" style="width:70%;height:10px;"></div>
                <div class="skeleton" style="margin-top:auto;height:34px;border-radius:4px;"></div>
            </div>
        </div>
    </div>
</section>

<!-- Compare table -->
<div class="cmp-section">
    <div class="container">
        <div style="text-align:center;margin-bottom:2.5rem;">
            <div style="font-family:'JetBrains Mono',monospace;font-size:.68rem;color:var(--text-3);letter-spacing:.12em;text-transform:uppercase;margin-bottom:.5rem;">// compare</div>
            <h2 style="font-size:1.6rem;font-weight:800;color:#fff;">Full feature comparison</h2>
        </div>
        <table class="cmp-table">
            <thead>
                <tr>
                    <th>Feature</th>
                    <th>Free</th>
                    <th>Basic</th>
                    <th class="featured-col">Pro</th>
                    <th>Premium</th>
                </tr>
            </thead>
            <tbody>
                <tr><td>Price / month</td><td>$0</td><td>$29</td><td style="color:#a78bfa;font-weight:700;">$59</td><td>$99</td></tr>
                <tr><td>Vehicle req / month</td><td>500</td><td>10K</td><td style="color:#a78bfa;font-weight:700;">100K</td><td>250K</td></tr>
                <tr><td>VIN decode / month</td><td>50</td><td>1,000</td><td style="color:#a78bfa;font-weight:700;">10,000</td><td>30,000</td></tr>
                <tr><td>Req / minute</td><td>10</td><td>60</td><td style="color:#a78bfa;font-weight:700;">300</td><td>600</td></tr>
                <tr><td>API Keys</td><td>1</td><td>2</td><td style="color:#a78bfa;font-weight:700;">3</td><td>5</td></tr>
                <tr><td>Batch decode</td><td class="cmp-x">&times;</td><td class="cmp-x">&times;</td><td style="color:#a78bfa;">up to 50</td><td>up to 50</td></tr>
                <tr><td>Vehicle data access</td><td class="cmp-check">&check;</td><td class="cmp-check">&check;</td><td class="cmp-check" style="color:#a78bfa;">&check;</td><td class="cmp-check">&check;</td></tr>
                <tr><td>Full-text search (<code>?q=</code>)</td><td class="cmp-check">&check;</td><td class="cmp-check">&check;</td><td class="cmp-check" style="color:#a78bfa;">&check;</td><td class="cmp-check">&check;</td></tr>
                <tr><td>Usage dashboard</td><td class="cmp-check">&check;</td><td class="cmp-check">&check;</td><td class="cmp-check" style="color:#a78bfa;">&check;</td><td class="cmp-check">&check;</td></tr>
                <tr><td>Support</td><td>Community</td><td>Email</td><td style="color:#a78bfa;">Priority email</td><td>Priority</td></tr>
            </tbody>
        </table>
    </div>
</div>

<!-- FAQ -->
<section class="section-sm" style="padding-bottom:5rem;">
    <div class="container">
        <div style="text-align:center;margin-bottom:2.5rem;">
            <div style="font-family:'JetBrains Mono',monospace;font-size:.68rem;color:var(--text-3);letter-spacing:.12em;text-transform:uppercase;margin-bottom:.5rem;">// faq</div>
            <h2 style="font-size:1.6rem;font-weight:800;color:#fff;">Common questions</h2>
        </div>
        <div class="faq-grid">
            <div class="faq-item">
                <div class="faq-q">Do I need a credit card to start?</div>
                <div class="faq-a">No. The free tier requires only an email address. You add billing details when you choose a paid plan.</div>
            </div>
            <div class="faq-item">
                <div class="faq-q">Can I cancel at any time?</div>
                <div class="faq-a">Yes. Cancel from the billing portal and your plan stays active until the end of the paid period. No hidden cancellation fees.</div>
            </div>
            <div class="faq-item">
                <div class="faq-q">What happens if I exceed my request limit?</div>
                <div class="faq-a">Requests beyond your plan limit return a 429 response. Upgrade your plan instantly from the dashboard without losing service.</div>
            </div>
            <div class="faq-item">
                <div class="faq-q">How do I authenticate API requests?</div>
                <div class="faq-a">Pass your API key in the <code>X-API-Key</code> header. Generate keys from your dashboard — the number of active keys available depends on your plan (1 on Free and Basic, 3 on Pro, 5 on Premium).</div>
            </div>
            <div class="faq-item">
                <div class="faq-q">Which plans include batch VIN decode?</div>
                <div class="faq-a">Batch VIN decode (<code>POST /api/v1/vin/decode/batch</code>, up to 50 VINs per request) is available on Pro and Premium plans only. Free and Basic plans decode one VIN per request via <code>POST /api/v1/vin/decode</code>. Each VIN in a batch counts individually against your monthly VIN quota.</div>
            </div>
            <div class="faq-item">
                <div class="faq-q">Can I upgrade or downgrade mid-cycle?</div>
                <div class="faq-a">Yes. Upgrades take effect immediately — your new quota and rate limits apply from the moment the plan switches, and Stripe prorates any charge. Downgrades apply at the end of your current billing period. You can manage all of this from the billing portal in your dashboard.</div>
            </div>
        </div>
    </div>
</section>

<!-- Bottom CTA -->
<section style="padding:4rem 0;background:var(--bg-2);border-top:1px solid var(--border);text-align:center;">
    <div class="container">
        <div style="font-family:'JetBrains Mono',monospace;font-size:.68rem;color:var(--text-3);letter-spacing:.12em;text-transform:uppercase;margin-bottom:.75rem;">// get started</div>
        <h2 style="font-size:clamp(1.6rem,3vw,2.4rem);font-weight:900;letter-spacing:-.03em;color:#fff;margin-bottom:.75rem;">Start free. Scale when you need to.</h2>
        <p style="font-size:.9rem;color:var(--text-2);margin-bottom:2rem;max-width:420px;margin-left:auto;margin-right:auto;">No credit card required. Your free account is permanent — upgrade only when your volume demands it.</p>
        <div style="display:flex;gap:1rem;justify-content:center;flex-wrap:wrap;">
            @auth
                <a href="{{ route('dashboard') }}" class="btn btn-primary">Go to Dashboard &rarr;</a>
            @else
                <a href="{{ route('register.page') }}" class="btn btn-primary">Create Free Account</a>
            @endauth
            <a href="/docs" target="_blank" class="btn btn-outline">View API Docs</a>
        </div>
    </div>
</section>

@endsection

@section('footer')
<footer class="footer">
    <div>
        <span style="font-family:'JetBrains Mono',monospace;color:var(--text-2);">Veltrixia</span>
        <span style="margin-left:1rem;">© {{ date('Y') }} All rights reserved.</span>
    </div>
    <div class="footer-links">
        <a href="{{ route('pricing') }}">Pricing</a>
        <a href="/docs" target="_blank">API Docs</a>
        <a href="{{ route('terms') }}">Terms</a>
        <a href="{{ route('privacy') }}">Privacy</a>
        <a href="{{ route('login.page') }}">Login</a>
        <a href="{{ route('register.page') }}">Register</a>
    </div>
</footer>
@endsection

@section('scripts')
<script>
// ── Dynamic navbar auth check ──────────────────────────────────────────────
(async function () {
    const wrap = document.getElementById('navbar-actions-pricing');
    if (!wrap) return;
    const firstBtn = wrap.querySelector('.btn-ghost');
    if (!firstBtn || firstBtn.textContent.trim() !== 'Log in') return;
    try {
        const res = await fetch('/api/v1/user', {
            headers: { 'Accept': 'application/json' },
            credentials: 'same-origin',
        });
        if (res.ok) {
            wrap.innerHTML =
                '<a href="/dashboard" class="btn btn-ghost btn-sm">Dashboard</a>' +
                '<a href="/dashboard" class="btn btn-primary btn-sm">My Workspace \u2192</a>';
        }
    } catch (_) {}
})();

const CSRF        = document.querySelector('meta[name="csrf-token"]').content;
const alertEl     = document.getElementById('checkout-alert');

function showAlert(msg, type = 'error') {
    alertEl.className = `alert alert-${type}`;
    alertEl.textContent = msg;
    alertEl.style.display = 'flex';
    alertEl.scrollIntoView({ behavior: 'smooth', block: 'center' });
}

// Handle ?checkout=cancelled redirect
const params = new URLSearchParams(window.location.search);
if (params.get('checkout') === 'cancelled') {
    showAlert('Checkout was cancelled. No charges made.', 'info');
}

// ── Helpers ────────────────────────────────────────────────────────────────
function fmtPrice(cents) {
    if (cents === 0) return '$0';
    return '$' + Math.floor(cents / 100);
}
function fmtK(n) {
    if (!n) return '0';
    if (n >= 1000000) return (n / 1000000).toFixed(n % 1000000 === 0 ? 0 : 1) + 'M';
    if (n >= 1000)    return (n / 1000).toFixed(n % 1000 === 0 ? 0 : 1) + 'K';
    return n.toLocaleString();
}

// ── Plan card rendering ────────────────────────────────────────────────────
function buildFeatures(plan) {
    const items = [
        '55K+ vehicles — make, model, generation, specs',
        `${fmtK(plan.vin_per_period)} VIN decode / mo`,
        `${plan.max_api_keys} API key${plan.max_api_keys !== 1 ? 's' : ''}`,
    ];
    if (plan.batch_decode_limit > 0) {
        items.push(`Batch decode up to ${plan.batch_decode_limit}`);
    } else {
        items.push('<dim>No batch decode</dim>');
    }
    items.push(`${plan.req_per_min.toLocaleString()} req / min`);
    if (['pro', 'biz'].includes(plan.code)) {
        items.push('Priority email support');
    } else if (plan.code === 'basic') {
        items.push('Email support');
    }
    return items;
}

function renderPlanCard(plan, currentPlanCode, isLoggedIn) {
    const isFree     = plan.price_cents === 0;
    const isFeatured = plan.code === 'pro';
    const isCurrent  = plan.code === currentPlanCode;

    // Action button
    let btnHtml;
    if (isCurrent) {
        btnHtml = `<button class="btn btn-secondary btn-sm" style="width:100%;justify-content:center;opacity:.7;cursor:default;" disabled>
                       &#10003; Current Plan
                   </button>`;
    } else if (isFree) {
        if (isLoggedIn) {
            btnHtml = `<button class="btn btn-secondary btn-sm" style="width:100%;justify-content:center;"
                           onclick="handleFreePlan()">Get Started Free</button>`;
        } else {
            btnHtml = `<a href="/register" class="btn btn-secondary btn-sm" style="width:100%;justify-content:center;text-decoration:none;">Get Started Free</a>`;
        }
    } else {
        const btnClass = isFeatured ? 'btn-primary' : 'btn-outline';
        btnHtml = `<button class="btn ${btnClass} btn-sm" style="width:100%;justify-content:center;"
                       onclick="checkout('${plan.code}')">Subscribe</button>`;
    }

    const features = buildFeatures(plan);
    const featureListHtml = features.map(f => {
        if (f.startsWith('<dim>')) {
            return `<li class="plan-feature dim">${f.replace('<dim>','').replace('</dim>','')}</li>`;
        }
        return `<li class="plan-feature">${f}</li>`;
    }).join('');

    const priceNote = isFree ? 'No credit card required' : 'Billed monthly';
    const reqPeriodLabel = `${fmtK(plan.req_per_period)} <span style="font-size:.8rem;font-weight:400;color:var(--text-3);">vehicle req / mo</span>`;

    return `
        <div class="plan-card${isFeatured ? ' featured' : ''}">
            ${isFeatured ? '<div class="plan-featured-tag">Most Popular</div>' : ''}
            <div class="plan-name">${plan.name}</div>
            <div class="plan-price">${isFree ? '' : '$'}<span>${isFree ? '$0' : Math.floor(plan.price_cents/100)}</span><sub>/mo</sub></div>
            <div class="plan-price-note">${priceNote}</div>
            <div class="plan-limit">${reqPeriodLabel}</div>
            <div class="plan-divider"></div>
            <ul class="plan-features">${featureListHtml}</ul>
            <div class="plan-action">${btnHtml}</div>
        </div>`;
}

// ── Compare table sync ─────────────────────────────────────────────────────
// Overwrites the hard-coded values in the feature-comparison table with live
// data from the plans API so the two sources can never drift apart.
function syncCompareTable(plans) {
    const colMap = { free: 1, basic: 2, pro: 3, biz: 4 };
    const rows = document.querySelectorAll('.cmp-table tbody tr');
    if (!rows.length) return;

    plans.forEach(plan => {
        const col = colMap[plan.code];
        if (!col) return;
        const isProCol = col === 3; // featured column gets highlight style

        const set = (rowIdx, text) => {
            const td = rows[rowIdx]?.querySelectorAll('td')[col];
            if (!td || text == null) return;
            td.textContent = text;
            if (isProCol) { td.style.color = '#a78bfa'; td.style.fontWeight = '700'; }
        };

        set(0, fmtPrice(plan.price_cents));
        set(1, fmtK(plan.req_per_period));
        set(2, fmtK(plan.vin_per_period));
        set(3, plan.req_per_min.toLocaleString());
        set(4, plan.max_api_keys.toString());

        // Batch decode row: show limit or leave the × symbol
        if (plan.batch_decode_limit > 0) {
            const td = rows[5]?.querySelectorAll('td')[col];
            if (td) {
                td.textContent = `up to ${plan.batch_decode_limit}`;
                td.className = '';
                if (isProCol) { td.style.color = '#a78bfa'; td.style.fontWeight = ''; }
            }
        }
    });
}


(async function loadPlans() {
    const grid = document.getElementById('plans-grid');

    // 1. Fetch plans from API
    let plans = [];
    try {
        const res = await fetch('/api/v1/plans', { headers: { 'Accept': 'application/json' } });
        if (res.ok) plans = await res.json();
    } catch (_) {}

    if (!plans.length) {
        grid.innerHTML = '<div style="grid-column:1/-1;text-align:center;padding:3rem;color:var(--text-2);">Could not load plans. Please refresh the page.</div>';
        return;
    }

    // 2. Check auth + current subscription (optional — fails gracefully)
    let currentPlanCode = null;
    let isLoggedIn = false;
    try {
        const uRes = await fetch('/api/v1/user', {
            headers: { 'Accept': 'application/json' },
            credentials: 'same-origin',
        });
        if (uRes.ok) {
            isLoggedIn = true;
            // Fetch subscription to know current plan
            const sRes = await fetch('/api/v1/user/subscription', {
                headers: { 'Accept': 'application/json' },
                credentials: 'same-origin',
            });
            if (sRes.ok) {
                const sData = await sRes.json();
                if (sData.subscription?.status === 'active' || sData.subscription?.status === 'trialing') {
                    currentPlanCode = sData.subscription?.plan_code ?? null;
                }
            }
        }
    } catch (_) {}

    // 3. Render cards + sync compare table
    grid.innerHTML = plans.map(p => renderPlanCard(p, currentPlanCode, isLoggedIn)).join('');
    syncCompareTable(plans);
})();

// ── Free plan activation ───────────────────────────────────────────────────
async function handleFreePlan() {
    alertEl.style.display = 'none';
    const res = await fetch('/api/v1/subscription/activate-free', {
        method: 'POST',
        headers: { 'Accept': 'application/json', 'Content-Type': 'application/json', 'X-CSRF-TOKEN': CSRF },
        credentials: 'same-origin',
    });
    const json = await res.json().catch(() => ({}));
    if (res.ok || res.status === 201) {
        showAlert(`${json.message || 'Free plan activated!'} Redirecting to dashboard…`, 'success');
        setTimeout(() => window.location.href = '/dashboard', 2000);
    } else {
        showAlert(json.message || 'Could not activate free plan. Please try again.');
    }
}

// ── Paid checkout ─────────────────────────────────────────────────────────
async function checkout(planCode) {
    alertEl.style.display = 'none';

    // Check if logged in
    let userRes;
    try { userRes = await fetch('/api/v1/user', { headers: { 'Accept': 'application/json', 'X-CSRF-TOKEN': CSRF }, credentials: 'same-origin' }); }
    catch { showAlert('Network error.'); return; }
    if (userRes.status === 401) {
        window.location.href = '/register?plan=' + planCode;
        return;
    }

    const res = await fetch('/api/v1/checkout/session', {
        method: 'POST',
        headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': CSRF },
        credentials: 'same-origin',
        body: JSON.stringify({ plan_code: planCode }),
    });
    const json = await res.json().catch(() => ({}));

    if (res.ok && json.checkout_url) {
        window.location.href = json.checkout_url;
        return;
    }

    // Already has active subscription → attempt in-place upgrade
    if (res.status === 422 && json.message && json.message.includes('already have an active subscription')) {
        await upgradeFlow(planCode);
        return;
    }

    showAlert(json.message || 'Could not start checkout. Please try again.');
}

async function upgradeFlow(planCode) {
    const btns = document.querySelectorAll('button[onclick^="checkout"]');
    btns.forEach(b => { b.disabled = true; });
    showAlert('Switching your plan\u2026', 'info');

    const res = await fetch('/api/v1/checkout/upgrade', {
        method: 'POST',
        headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': CSRF },
        credentials: 'same-origin',
        body: JSON.stringify({ plan_code: planCode }),
    });
    const json = await res.json().catch(() => ({}));

    btns.forEach(b => { b.disabled = false; });

    if (res.ok && json.upgraded) {
        showAlert(json.message || `Switched to ${json.plan} plan!`, 'success');
        setTimeout(() => window.location.href = '/dashboard', 2000);
    } else if (json.needs_checkout) {
        // Free-plan users must go through the standard checkout flow
        await checkout(planCode);
    } else {
        showAlert(json.message || 'Could not change plan. Please use the billing portal from your dashboard.');
    }
}
</script>
@endsection

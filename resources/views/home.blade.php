@extends('layouts.app')

@section('title', 'Veltrixia — Raw Vehicle Data. Zero Friction.')
@section('meta_description', 'Industrial-grade vehicle data API. Make, model, generation, engine specs. VIN decode with confidence scoring. Full-text search. Built for engineers who ship.')

@section('head')
<style>
    /* ── Home-specific overrides ── */
    :root {
        --amber:   #f59e0b;
        --amber-2: #fbbf24;
        --cyan:    #22d3ee;
        --red:     #ef4444;
    }

    /* Grid background */
    body { background-image:
        linear-gradient(rgba(255,255,255,0.02) 1px, transparent 1px),
        linear-gradient(90deg, rgba(255,255,255,0.02) 1px, transparent 1px);
        background-size: 40px 40px;
    }

    /* ── Terminal cursor blink ── */
    @@keyframes blink { 0%,100%{opacity:1} 50%{opacity:0} }
    .cursor { display:inline-block; width:10px; height:1.1em; background:var(--amber); vertical-align:text-bottom; animation:blink 1s step-end infinite; margin-left:2px; }

    /* ── Hero ── */
    .hero {
        min-height: calc(100vh - 64px);
        display: flex;
        align-items: center;
        position: relative;
        overflow: hidden;
        padding: 6rem 0 4rem;
    }
    .hero::before {
        content:'';
        position:absolute; inset:0;
        background: radial-gradient(ellipse 80% 60% at 60% 50%, rgba(245,158,11,0.07) 0%, transparent 70%);
        pointer-events:none;
    }
    .hero-tag {
        display:inline-flex; align-items:center; gap:0.5rem;
        background: rgba(245,158,11,0.08);
        border: 1px solid rgba(245,158,11,0.25);
        border-radius: 4px;
        padding: 0.3rem 0.8rem;
        font-family: 'JetBrains Mono', monospace;
        font-size: 0.72rem;
        color: var(--amber);
        letter-spacing: 0.1em;
        text-transform: uppercase;
        margin-bottom: 1.5rem;
    }
    .hero-tag::before { content:'▶'; font-size:0.6rem; }
    .hero-title {
        font-size: clamp(2.8rem, 6vw, 5.5rem);
        font-weight: 900;
        line-height: 1.0;
        letter-spacing: -0.04em;
        margin-bottom: 1.5rem;
    }
    .hero-title .line-1 { color: #fff; display:block; }
    .hero-title .line-2 {
        display: block;
        color: transparent;
        -webkit-text-stroke: 2px var(--amber);
    }
    .hero-title .line-3 { color: var(--cyan); display:block; font-size:0.6em; letter-spacing:-0.02em; font-weight:400; font-family:'JetBrains Mono',monospace; margin-top:0.5rem; }
    .hero-desc {
        font-size: 1.05rem;
        color: var(--text-2);
        max-width: 520px;
        margin-bottom: 2.5rem;
        line-height: 1.75;
    }
    .hero-actions { display:flex; gap:1rem; flex-wrap:wrap; align-items:center; }
    .hero-actions .sep { color: var(--text-3); font-size:0.85rem; }

    /* Terminal card */
    .terminal-window {
        background: #050a0e;
        border: 1px solid rgba(245,158,11,0.2);
        border-radius: 8px;
        overflow: hidden;
        font-family: 'JetBrains Mono', monospace;
        font-size: 0.78rem;
        flex-shrink: 0;
        width: 480px;
    }
    .terminal-titlebar {
        background: rgba(245,158,11,0.08);
        border-bottom: 1px solid rgba(245,158,11,0.15);
        padding: 0.6rem 1rem;
        display:flex; align-items:center; gap:0.5rem;
    }
    .t-dot { width:10px;height:10px;border-radius:50%; }
    .t-dot-r{background:#ef4444;} .t-dot-y{background:#f59e0b;} .t-dot-g{background:#22c55e;}
    .terminal-titlebar .t-title { margin-left:auto; color:rgba(255,255,255,0.3); font-size:0.7rem; }
    .terminal-body { padding:1.25rem 1.25rem 1.5rem; line-height:2; }
    .t-line { display:flex; gap:0.5rem; }
    .t-prompt { color:var(--amber); }
    .t-cmd { color:#fff; }
    .t-out { color: var(--cyan); padding-left:1rem; font-size:0.75rem; }
    .t-comment { color: rgba(255,255,255,0.25); padding-left:1rem; font-size:0.75rem; }
    .t-key { color:var(--amber-2); }
    .t-val { color:#86efac; }
    .t-num { color:#f9a8d4; }

    /* ── Stat strip ── */
    .stat-strip {
        border-top: 1px solid var(--border);
        border-bottom: 1px solid var(--border);
        background: var(--bg-2);
        padding: 1.5rem 0;
        overflow: hidden;
    }
    .stat-strip-inner { display:flex; gap:0; }
    .stat-item {
        flex:1; padding:0 2.5rem;
        border-right: 1px solid var(--border);
        display:flex; flex-direction:column; gap:0.2rem;
    }
    .stat-item:last-child { border-right:none; }
    .stat-num {
        font-family:'JetBrains Mono',monospace;
        font-size:2rem;
        font-weight:700;
        color:#fff;
        line-height:1;
    }
    .stat-num span { color:var(--amber); }
    .stat-label { font-size:0.78rem; color:var(--text-3); text-transform:uppercase; letter-spacing:0.08em; }
    /* placeholder while stats load */
    .stat-loading { color:var(--text-3); opacity:0.4; letter-spacing:0.1em; font-size:1.5rem; }

    /* ── Features grid ── */
    .feat-grid {
        display:grid;
        grid-template-columns: repeat(3,1fr);
        gap:1px;
        background: var(--border);
        border: 1px solid var(--border);
    }
    .feat-card {
        background: var(--bg);
        padding: 2rem;
        position:relative;
        transition: background 0.2s;
    }
    .feat-card:hover { background: var(--bg-2); }
    .feat-icon {
        width:40px; height:40px;
        font-family:'JetBrains Mono',monospace;
        font-size:1.1rem;
        background:rgba(245,158,11,0.1);
        border:1px solid rgba(245,158,11,0.2);
        display:flex; align-items:center; justify-content:center;
        color:var(--amber);
        margin-bottom:1rem;
    }
    .feat-title { font-size:1rem; font-weight:700; color:#fff; margin-bottom:0.5rem; }
    .feat-desc { font-size:0.85rem; color:var(--text-2); line-height:1.65; }
    .feat-tag {
        position:absolute; top:1rem; right:1rem;
        font-family:'JetBrains Mono',monospace;
        font-size:0.63rem;
        color:var(--text-3);
        text-transform:uppercase; letter-spacing:0.06em;
    }

    /* ── Trust / Accuracy block ── */
    .trust-section {
        padding: 5rem 0;
        border-top: 1px solid var(--border);
    }
    .trust-grid {
        display:grid;
        grid-template-columns: repeat(2, 1fr);
        gap: 1px;
        background: var(--border);
        border: 1px solid var(--border);
        margin-top: 2.5rem;
    }
    .trust-card {
        background: var(--bg);
        padding: 2rem;
        display: flex;
        gap: 1.25rem;
        transition: background 0.2s;
    }
    .trust-card:hover { background: var(--bg-2); }
    .trust-icon {
        width: 38px;
        height: 38px;
        flex-shrink: 0;
        background: rgba(34,211,238,0.08);
        border: 1px solid rgba(34,211,238,0.2);
        display: flex;
        align-items: center;
        justify-content: center;
        font-size: 1rem;
        color: var(--cyan);
    }
    .trust-title { font-size:0.95rem; font-weight:700; color:#fff; margin-bottom:0.4rem; }
    .trust-body { font-size:0.83rem; color:var(--text-2); line-height:1.65; }

    /* ── CTA ── */
    .cta-section {
        background: var(--bg-2);
        border-top: 1px solid var(--border);
        border-bottom: 1px solid var(--border);
        padding: 6rem 0;
        position: relative;
        overflow: hidden;
    }
    .cta-section::after {
        content:'';
        position:absolute; top:-40%; right:-10%;
        width:600px; height:600px;
        background: radial-gradient(circle, rgba(34,211,238,0.06) 0%, transparent 60%);
        pointer-events:none;
    }
    .cta-title { font-size: clamp(2rem,4vw,3.2rem); font-weight:900; letter-spacing:-0.03em; color:#fff; margin-bottom:1rem; }
    .cta-sub { font-size:1.05rem; color:var(--text-2); margin-bottom:2.5rem; }

    /* ── Endpoint list ── */
    .ep-list { list-style:none; display:flex; flex-direction:column; gap:0.5rem; }
    .ep-item {
        display:flex; align-items:center; gap:0.75rem;
        padding:0.6rem 1rem;
        background: var(--bg-3);
        border:1px solid var(--border);
        font-family:'JetBrains Mono',monospace;
        font-size:0.8rem;
        transition: border-color 0.2s;
    }
    .ep-item:hover { border-color:rgba(245,158,11,0.3); }
    .ep-method {
        font-weight:700; font-size:0.65rem; padding:0.2rem 0.5rem;
        border-radius:2px;
        flex-shrink:0;
    }
    .ep-get { background:rgba(34,211,238,0.12); color:var(--cyan); }
    .ep-post { background:rgba(245,158,11,0.12); color:var(--amber); }
    .ep-path { color:var(--text-2); }
    .ep-path strong { color:#fff; }
    .ep-note { margin-left:auto; color:var(--text-3); font-size:0.7rem; }

    /* ── FAQ accordion ── */
    .faq-section { padding: 5rem 0; border-top: 1px solid var(--border); }
    .faq-cat-label {
        font-family: 'JetBrains Mono', monospace;
        font-size: 0.68rem;
        color: var(--amber);
        text-transform: uppercase;
        letter-spacing: 0.12em;
        padding: 1.25rem 1.5rem 0.5rem;
        border-top: 1px solid var(--border);
        display: block;
    }
    .faq-cat-label:first-child { border-top: none; }
    .faq-list {
        border: 1px solid var(--border);
        overflow: hidden;
    }
    .faq-item { border-bottom: 1px solid var(--border); }
    .faq-item:last-child { border-bottom: none; }
    .faq-question {
        width: 100%;
        background: transparent;
        border: none;
        color: #fff;
        font-size: 0.93rem;
        font-weight: 600;
        text-align: left;
        padding: 1.1rem 1.5rem;
        cursor: pointer;
        display: flex;
        justify-content: space-between;
        align-items: center;
        gap: 1rem;
        line-height: 1.4;
        transition: background 0.15s;
    }
    .faq-question:hover { background: var(--bg-2); }
    .faq-question[aria-expanded="true"] { background: var(--bg-2); color: var(--amber); }
    .faq-indicator {
        flex-shrink: 0;
        font-family: 'JetBrains Mono', monospace;
        font-size: 1rem;
        color: var(--amber);
        line-height: 1;
        transition: transform 0.2s;
    }
    .faq-question[aria-expanded="true"] .faq-indicator { transform: rotate(45deg); }
    .faq-answer {
        display: none;
        padding: 0 1.5rem 1.25rem;
        font-size: 0.875rem;
        color: var(--text-2);
        line-height: 1.75;
        border-top: 1px solid var(--border);
        background: var(--bg-2);
    }
    .faq-answer.open { display: block; }
    .faq-answer code {
        font-family: 'JetBrains Mono', monospace;
        font-size: 0.8rem;
        background: rgba(245,158,11,0.08);
        border: 1px solid rgba(245,158,11,0.15);
        padding: 0.1em 0.4em;
        color: var(--amber-2);
    }
    .faq-answer ul {
        margin: 0.5rem 0 0.5rem 1.25rem;
        display: flex;
        flex-direction: column;
        gap: 0.25rem;
    }

    /* responsive */
    @media(max-width:900px){
        .hero-layout{flex-direction:column!important;}
        .terminal-window{width:100%;max-width:480px;}
        .feat-grid{grid-template-columns:1fr 1fr;}
        .trust-grid{grid-template-columns:1fr;}
        .stat-strip-inner{flex-wrap:wrap;}
        .stat-item{flex:0 0 50%;border-right:none;border-bottom:1px solid var(--border);}
    }
    @media(max-width:600px){
        .feat-grid{grid-template-columns:1fr;}
        .stat-item{flex:0 0 100%;}
    }

    /* ── Free VIN Check section ─────────────────────────────────────────── */
    @@keyframes spin { to { transform: rotate(360deg); } }
    .vin-check-form { max-width:680px; }
    .vin-check-row {
        display:flex; gap:0.5rem; align-items:stretch; flex-wrap:wrap;
    }
    .vin-check-input {
        flex:1; min-width:200px;
        background: var(--bg-3);
        border: 1px solid var(--border-2);
        color: #fff;
        font-family:'JetBrains Mono',monospace;
        font-size:0.88rem;
        padding:0.65rem 1rem;
        outline:none;
        letter-spacing:0.06em;
        text-transform:uppercase;
        transition:border-color 0.15s;
    }
    .vin-check-input::placeholder { color:var(--text-3); text-transform:none; letter-spacing:0; }
    .vin-check-input:focus { border-color:rgba(245,158,11,0.5); }
    .vin-check-select {
        background:var(--bg-3);
        border:1px solid var(--border-2);
        color:var(--text-2);
        font-family:'JetBrains Mono',monospace;
        font-size:0.78rem;
        padding:0.65rem 0.75rem;
        outline:none;
        cursor:pointer;
        transition:border-color 0.15s;
    }
    .vin-check-select:focus { border-color:rgba(245,158,11,0.5); }
    .vin-check-error {
        margin-top:0.6rem;
        font-size:0.82rem;
        color:var(--red);
        font-family:'JetBrains Mono',monospace;
    }
    /* Result card */
    .vin-result-card {
        border:1px solid rgba(245,158,11,0.2);
        background:var(--bg);
        overflow:hidden;
    }
    .vin-result-header {
        background:rgba(245,158,11,0.06);
        border-bottom:1px solid rgba(245,158,11,0.15);
        padding:0.65rem 1rem;
        display:flex; align-items:center; gap:0.6rem;
        font-family:'JetBrains Mono',monospace; font-size:0.72rem;
    }
    .vin-result-body { padding:1.25rem; }
    .vin-result-row {
        display:flex; gap:2rem; flex-wrap:wrap; margin-bottom:1rem;
    }
    .vin-result-field { display:flex; flex-direction:column; gap:0.15rem; }
    .vin-result-label {
        font-family:'JetBrains Mono',monospace;
        font-size:0.65rem;
        color:var(--text-3);
        text-transform:uppercase;
        letter-spacing:0.08em;
    }
    .vin-result-value {
        font-size:0.92rem;
        font-weight:600;
        color:#fff;
    }
    .vin-result-value.mono { font-family:'JetBrains Mono',monospace; font-size:0.85rem; }
    /* Confidence badge */
    .vin-badge {
        display:inline-block;
        font-family:'JetBrains Mono',monospace;
        font-size:0.65rem;
        font-weight:700;
        text-transform:uppercase;
        letter-spacing:0.08em;
        padding:0.2rem 0.55rem;
        border-radius:2px;
    }
    .vin-badge-exact    { background:rgba(34,197,94,0.12);  color:#4ade80; border:1px solid rgba(34,197,94,0.25); }
    .vin-badge-high     { background:rgba(34,211,238,0.1);  color:var(--cyan); border:1px solid rgba(34,211,238,0.25); }
    .vin-badge-medium   { background:rgba(245,158,11,0.1);  color:var(--amber); border:1px solid rgba(245,158,11,0.2); }
    .vin-badge-low      { background:rgba(239,68,68,0.08);  color:#f87171; border:1px solid rgba(239,68,68,0.15); }
    .vin-badge-none     { background:rgba(255,255,255,0.04); color:var(--text-3); border:1px solid var(--border); }
    /* Candidates list */
    .vin-candidates { margin-top:0.75rem; border-top:1px solid var(--border); padding-top:0.75rem; }
    .vin-cand-item {
        display:flex; align-items:center; gap:0.75rem;
        padding:0.4rem 0;
        font-size:0.82rem; color:var(--text-2);
        border-bottom:1px solid var(--border);
    }
    .vin-cand-item:last-child { border-bottom:none; }
    .vin-cand-num { font-family:'JetBrains Mono',monospace; font-size:0.68rem; color:var(--text-3); min-width:1.2rem; }
    /* Limitation note */
    .vin-limitation {
        margin-top:0.75rem;
        font-size:0.78rem;
        color:var(--text-3);
        line-height:1.6;
        border-top:1px solid var(--border);
        padding-top:0.75rem;
    }
    /* CTA strip below result */
    .vin-cta-strip {
        margin-top:1rem;
        padding:1rem;
        background:rgba(109,68,255,0.06);
        border:1px solid rgba(109,68,255,0.15);
        font-size:0.82rem;
        color:var(--text-2);
        display:flex; align-items:center; gap:1rem; flex-wrap:wrap;
    }
    .vin-cta-strip strong { color:#fff; }
    .vin-unresolved {
        padding:1.25rem;
        font-family:'JetBrains Mono',monospace;
        font-size:0.82rem;
        color:var(--text-3);
    }
    @media(max-width:600px){
        .vin-check-row { flex-direction:column; }
        .vin-check-select { width:100%; }
        .vin-result-row { gap:1rem; }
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
        <li><a href="#features">Features</a></li>
        <li><a href="#faq">FAQ</a></li>
        <li><a href="{{ route('pricing') }}">Pricing</a></li>
        <li><a href="/docs" target="_blank">API Docs</a></li>
    </ul>
    <div class="navbar-actions" id="navbar-actions-home">
        @auth
            <a href="{{ route('dashboard') }}" class="btn btn-ghost btn-sm">Dashboard</a>
            <a href="{{ route('dashboard') }}" class="btn btn-primary btn-sm">My Workspace →</a>
        @else
            <a href="{{ route('login.page') }}" class="btn btn-ghost btn-sm">Log in</a>
            <a href="{{ route('register.page') }}" class="btn btn-primary btn-sm">Get API Key</a>
        @endauth
        <button class="menu-toggle" id="menu-toggle" aria-label="Toggle navigation">
            <span></span><span></span><span></span>
        </button>
    </div>
</nav>
<div id="mobile-menu" class="mobile-menu">
    <a href="#features">Features</a>
    <a href="#faq">FAQ</a>
    <a href="{{ route('pricing') }}">Pricing</a>
    <a href="/docs" target="_blank">API Docs</a>
    @auth
        <a href="{{ route('dashboard') }}" class="mobile-cta">Dashboard →</a>
    @else
        <a href="{{ route('register.page') }}" class="mobile-cta">Get API Key</a>
    @endauth
</div>
@endsection

@section('content')
@php $apiBase = rtrim(env('APP_API_URL', config('app.url')), '/'); @endphp

<!-- ── HERO ─────────────────────────────────────────────────────────────── -->
<section class="hero">
    <div class="container">
        <div class="hero-layout" style="display:flex;align-items:center;gap:4rem;flex-wrap:wrap;">
            <div style="flex:1;min-width:300px;">
                <div class="hero-tag">REST · JSON · OpenAPI 3.1</div>
                <h1 class="hero-title">
                    <span class="line-1">VEHICLE</span>
                    <span class="line-2">DATA.</span>
                    <span class="line-3">// engineered for developers</span>
                </h1>
                <p class="hero-desc">
                    Make · Model · Generation · Specs.<br>
                    VIN decode with confidence scoring.<br>
                    Start free — no credit card required.
                </p>
                <div class="hero-actions">
                    <a href="{{ route('register.page') }}" class="btn btn-primary btn-lg">
                        <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><path d="M13 2L3 14h9l-1 8 10-12h-9l1-8z"/></svg>
                        Start for Free
                    </a>
                    <a href="/docs" target="_blank" class="btn btn-outline btn-lg">Explore API →</a>
                </div>
            </div>
            <div class="terminal-window" style="flex-shrink:0;">
                <div class="terminal-titlebar">
                    <span class="t-dot t-dot-r"></span>
                    <span class="t-dot t-dot-y"></span>
                    <span class="t-dot t-dot-g"></span>
                    <span class="t-title">vehicle-api ~ bash</span>
                </div>
                <div class="terminal-body">
                    <div class="t-line"><span class="t-prompt">$</span><span class="t-cmd"> curl -H "X-API-Key: <span style="color:var(--amber)">vk_live_…</span>" \</span></div>
                    <div class="t-line" style="padding-left:1.2rem;"><span class="t-cmd" style="color:var(--text-2)">  /api/v1/vehicles?make=toyota&model=corolla</span></div>
                    <div style="height:0.5rem;"></div>
                    <div class="t-out">{</div>
                    <div class="t-out">&nbsp;&nbsp;<span class="t-key">"id"</span>: <span class="t-num">4821</span>,</div>
                    <div class="t-out">&nbsp;&nbsp;<span class="t-key">"make"</span>: <span class="t-val">"Toyota"</span>,</div>
                    <div class="t-out">&nbsp;&nbsp;<span class="t-key">"model"</span>: <span class="t-val">"Corolla"</span>,</div>
                    <div class="t-out">&nbsp;&nbsp;<span class="t-key">"generation"</span>: <span class="t-val">"E180"</span>,</div>
                    <div class="t-out">&nbsp;&nbsp;<span class="t-key">"year_from"</span>: <span class="t-num">2012</span>,</div>
                    <div class="t-out">&nbsp;&nbsp;<span class="t-key">"fuel_type"</span>: <span class="t-val">"PETROL"</span>,</div>
                    <div class="t-out">&nbsp;&nbsp;<span class="t-key">"power_hp"</span>: <span class="t-num">132</span></div>
                    <div class="t-out">}</div>
                    <div style="height:0.3rem;"></div>
                    <div class="t-comment"># 200 OK · structured JSON · REST</div>
                    <div class="t-line"><span class="t-prompt">$</span><span class="cursor"></span></div>
                </div>
            </div>
        </div>
    </div>
</section>

<!-- ── STATS ─────────────────────────────────────────────────────────────── -->
{{-- Numbers populated by JS from GET /api/v1/vehicles/stats (live, cached 24h) --}}
<div class="stat-strip">
    <div class="container">
        <div class="stat-strip-inner">
            <div class="stat-item">
                <div class="stat-num" id="stat-vehicles"><span class="stat-loading">···</span></div>
                <div class="stat-label">Vehicles catalogued</div>
            </div>
            <div class="stat-item">
                <div class="stat-num" id="stat-brands"><span class="stat-loading">···</span></div>
                <div class="stat-label">Makes covered</div>
            </div>
            <div class="stat-item">
                <div class="stat-num" id="stat-years"><span class="stat-loading">···</span></div>
                <div class="stat-label">Year coverage</div>
            </div>
        </div>
    </div>
</div>

<!-- ── HOW IT WORKS ─────────────────────────────────────────────────────── -->
<section style="padding:4rem 0;border-top:1px solid var(--border);background:var(--bg-2);">
    <div class="container">
        <div style="font-family:'JetBrains Mono',monospace;font-size:0.72rem;color:var(--amber);letter-spacing:0.12em;text-transform:uppercase;margin-bottom:0.75rem;">// how it works</div>
        <h2 style="font-size:clamp(1.5rem,2.5vw,2rem);font-weight:900;letter-spacing:-0.03em;color:#fff;margin-bottom:2.5rem;">Up and running in three steps</h2>
        <div style="display:grid;grid-template-columns:repeat(3,1fr);gap:1px;background:var(--border);border:1px solid var(--border);">

            <div style="background:var(--bg);padding:2rem;position:relative;">
                <div style="font-family:'JetBrains Mono',monospace;font-size:2.5rem;font-weight:900;color:rgba(245,158,11,0.12);line-height:1;margin-bottom:0.75rem;user-select:none;">01</div>
                <div style="font-size:1rem;font-weight:700;color:#fff;margin-bottom:0.5rem;">Authenticate</div>
                <div style="font-size:0.84rem;color:var(--text-2);line-height:1.65;">Register for a free account and generate an API key from your dashboard. Add it to every request as <code style="font-family:'JetBrains Mono',monospace;font-size:0.78rem;background:rgba(245,158,11,0.08);border:1px solid rgba(245,158,11,0.15);padding:0.1em 0.4em;color:var(--amber-2);">X-API-Key: vk_live_…</code> — no OAuth, no token exchange.</div>
            </div>

            <div style="background:var(--bg);padding:2rem;position:relative;border-left:1px solid var(--border);">
                <div style="font-family:'JetBrains Mono',monospace;font-size:2.5rem;font-weight:900;color:rgba(245,158,11,0.12);line-height:1;margin-bottom:0.75rem;user-select:none;">02</div>
                <div style="font-size:1rem;font-weight:700;color:#fff;margin-bottom:0.5rem;">Query or decode</div>
                <div style="font-size:0.84rem;color:var(--text-2);line-height:1.65;">Search 55K+ vehicles with 16 query filters — make, model, generation, fuel type, power range, and more. Or POST a VIN to get structured make, model, year, and confidence scoring in a single response.</div>
            </div>

            <div style="background:var(--bg);padding:2rem;position:relative;border-left:1px solid var(--border);">
                <div style="font-family:'JetBrains Mono',monospace;font-size:2.5rem;font-weight:900;color:rgba(245,158,11,0.12);line-height:1;margin-bottom:0.75rem;user-select:none;">03</div>
                <div style="font-size:1rem;font-weight:700;color:#fff;margin-bottom:0.5rem;">Integrate structured JSON</div>
                <div style="font-size:0.84rem;color:var(--text-2);line-height:1.65;">Every response is typed, documented, and consistent — no undocumented fields, no HTML to parse, no scraped fallbacks. Specs are stored in named columns, not free text. Import into your system exactly as received.</div>
            </div>

        </div>
    </div>
</section>

<!-- ── FEATURES ──────────────────────────────────────────────────────────── -->
<section class="section" id="features">
    <div class="container">
        <div style="margin-bottom:3rem;">
            <div style="font-family:'JetBrains Mono',monospace;font-size:0.72rem;color:var(--amber);letter-spacing:0.12em;text-transform:uppercase;margin-bottom:0.75rem;">// capabilities</div>
            <h2 style="font-size:clamp(1.8rem,3vw,2.6rem);font-weight:900;letter-spacing:-0.03em;color:#fff;">Everything you need.<br><span style="color:var(--text-2);font-weight:400;font-size:0.8em;">Nothing you don't.</span></h2>
        </div>

        <div class="feat-grid">
            <div class="feat-card">
                <span class="feat-tag">01</span>
                <div class="feat-icon">⚙</div>
                <div class="feat-title">Make / Model / Generation</div>
                <div class="feat-desc">Filter vehicles by <code>make</code> and <code>model</code> individually, or use <code>q</code> for full-text search across make, model, generation and engine fields at once.</div>
            </div>
            <div class="feat-card">
                <span class="feat-tag">02</span>
                <div class="feat-icon">⬡</div>
                <div class="feat-title">Engine & Detailed Specs</div>
                <div class="feat-desc">Every vehicle record includes engine code, displacement, production period, and a full <code>specs</code> object with structured dimensions, performance, fuel consumption, and suspension.</div>
            </div>
            <div class="feat-card">
                <span class="feat-tag">03</span>
                <div class="feat-icon">#</div>
                <div class="feat-title">Full-text Search</div>
                <div class="feat-desc">The <code>?q=</code> parameter searches across all key fields simultaneously. Find every Corolla variant, every 1.6 engine, every E180 generation with a single query.</div>
            </div>
            <div class="feat-card">
                <span class="feat-tag">04</span>
                <div class="feat-icon">⚡</div>
                <div class="feat-title">VIN Decode + Confidence</div>
                <div class="feat-desc">POST a VIN to get structured make/model/year data with a numeric <code>confidence</code> score and a <code>status</code> field (<code>high_confidence</code>, <code>candidates</code>, or <code>unresolved</code>). Ambiguous VINs return ranked candidates rather than a wrong answer.</div>
            </div>
            <div class="feat-card">
                <span class="feat-tag">05</span>
                <div class="feat-icon">⬛</div>
                <div class="feat-title">OpenAPI 3.1 Docs</div>
                <div class="feat-desc">Every endpoint ships with a machine-readable OpenAPI spec. Import into Postman, Insomnia, or generate client SDKs automatically.</div>
            </div>
            <div class="feat-card">
                <span class="feat-tag">06</span>
                <div class="feat-icon">⬤</div>
                <div class="feat-title">Usage Dashboard</div>
                <div class="feat-desc">Real-time request counters, per-key analytics, plan limits and billing status — all visible in your developer dashboard.</div>
            </div>
        </div>
    </div>
</section>

<!-- ── TRUST / ACCURACY ───────────────────────────────────────────────────── -->
<section class="trust-section">
    <div class="container">
        <div style="margin-bottom:0;">
            <div style="font-family:'JetBrains Mono',monospace;font-size:0.72rem;color:var(--cyan);letter-spacing:0.12em;text-transform:uppercase;margin-bottom:0.75rem;">// data quality</div>
            <h2 style="font-size:clamp(1.6rem,2.8vw,2.2rem);font-weight:900;letter-spacing:-0.03em;color:#fff;">Honest about what we know.<br><span style="color:var(--text-2);font-weight:400;font-size:0.8em;">And what we don't.</span></h2>
        </div>
        <div class="trust-grid">
            <div class="trust-card">
                <div class="trust-icon">⬡</div>
                <div>
                    <div class="trust-title">Structured data, not scraped HTML</div>
                    <div class="trust-body">Every vehicle record is imported from normalized catalogs and stored in typed columns — engine displacement as an integer, fuel type as an enum, specs in dedicated fields. No regex parsing at query time.</div>
                </div>
            </div>
            <div class="trust-card">
                <div class="trust-icon">◎</div>
                <div>
                    <div class="trust-title">VIN confidence scoring is intentional</div>
                    <div class="trust-body">VIN decode results always include a numeric <code>confidence</code> score (0.0–1.0) and a <code>meta.status</code> field. Status <code>high_confidence</code> means the best candidate scored clearly above the runner-up. Status <code>candidates</code> means multiple plausible matches exist. Status <code>unresolved</code> means no catalog match was found. When we're uncertain, we tell you.</div>
                </div>
            </div>
            <div class="trust-card">
                <div class="trust-icon">≡</div>
                <div>
                    <div class="trust-title">Candidates instead of a single wrong answer</div>
                    <div class="trust-body">Many VINs — especially older vehicles and non-North-American models — lack a standardized VDS encoding. When no exact rule covers the pattern, the API returns ranked candidate matches so your app can make an informed decision.</div>
                </div>
            </div>
            <div class="trust-card">
                <div class="trust-icon">!</div>
                <div>
                    <div class="trust-title">Documented limitations</div>
                    <div class="trust-body">European regulations permit masking the last 6 VIN digits in service records. Masked VINs are decoded from WMI + VDS only and returned with lower confidence. Older vehicles may have incomplete spec data. Every record shows the fields it has, not fabricated defaults.</div>
                </div>
            </div>
        </div>
    </div>
</section>

<!-- ── ENDPOINTS ─────────────────────────────────────────────────────────── -->
<section class="section-sm" style="padding-bottom:5rem;border-top:1px solid var(--border);">
    <div class="container-md">
        <div style="font-family:'JetBrains Mono',monospace;font-size:0.72rem;color:var(--cyan);letter-spacing:0.12em;text-transform:uppercase;margin-bottom:1rem;">// endpoints snapshot</div>
        <h3 style="font-size:1.5rem;font-weight:800;color:#fff;margin-bottom:1.5rem;">What can you query?</h3>
        <ul class="ep-list">
            <li class="ep-item"><span class="ep-method ep-get">GET</span><span class="ep-path">/api/v1/<strong>vehicles</strong></span><span class="ep-note">list + 16 filters</span></li>
            <li class="ep-item"><span class="ep-method ep-get">GET</span><span class="ep-path">/api/v1/<strong>vehicles/{id}</strong></span><span class="ep-note">full record + specs</span></li>
            <li class="ep-item"><span class="ep-method ep-post">POST</span><span class="ep-path">/api/v1/<strong>vin/decode</strong></span><span class="ep-note">VIN → make/model + confidence</span></li>
            <li class="ep-item"><span class="ep-method ep-post">POST</span><span class="ep-path">/api/v1/<strong>vin/decode/batch</strong></span><span class="ep-note">batch VIN decode</span></li>
            <li class="ep-item"><span class="ep-method ep-get">GET</span><span class="ep-path">/api/v1/<strong>brands</strong></span><span class="ep-note">brand catalogue · public</span></li>
            <li class="ep-item"><span class="ep-method ep-get">GET</span><span class="ep-path">/api/v1/<strong>plans</strong></span><span class="ep-note">plan catalogue · public</span></li>
            <li class="ep-item"><span class="ep-method ep-get">GET</span><span class="ep-path">/api/v1/<strong>usage</strong></span><span class="ep-note">request usage &amp; history</span></li>
        </ul>
        <div style="margin-top:1.25rem;text-align:center;">
            <a href="/docs" target="_blank" class="btn btn-outline btn-sm">Full reference in Swagger →</a>
        </div>
    </div>
</section>

<!-- ── CODE EXAMPLES ─────────────────────────────────────────────────────── -->
<section style="padding:5rem 0;border-top:1px solid var(--border);">
    <div class="container">
        <div style="font-family:'JetBrains Mono',monospace;font-size:0.72rem;color:var(--cyan);letter-spacing:0.12em;text-transform:uppercase;margin-bottom:0.75rem;">// make your first request</div>
        <h2 style="font-size:clamp(1.5rem,2.5vw,2rem);font-weight:900;letter-spacing:-0.03em;color:#fff;margin-bottom:2.5rem;">Two endpoints. One header.</h2>

        <div style="display:grid;grid-template-columns:1fr 1fr;gap:1.5rem;" class="code-grid">

            {{-- Vehicle Search --}}
            <div style="border:1px solid var(--border);overflow:hidden;">
                <div style="background:rgba(34,211,238,0.06);border-bottom:1px solid var(--border);padding:0.65rem 1rem;display:flex;align-items:center;gap:0.6rem;">
                    <span style="font-size:0.63rem;font-weight:700;padding:0.2rem 0.5rem;background:rgba(34,211,238,0.12);color:var(--cyan);font-family:'JetBrains Mono',monospace;">GET</span>
                    <span style="font-family:'JetBrains Mono',monospace;font-size:0.78rem;color:var(--text-2);">/api/v1/vehicles</span>
                    <span style="margin-left:auto;font-size:0.68rem;color:var(--text-3);">vehicle search</span>
                </div>
                <pre style="margin:0;padding:1.25rem;background:var(--bg-3);font-family:'JetBrains Mono',monospace;font-size:0.75rem;line-height:1.7;overflow-x:auto;color:var(--text-2);"><span style="color:var(--text-3)"># Request</span>
curl <span style="color:var(--amber)">"{{ $apiBase }}/api/v1/vehicles"</span> \
  -H <span style="color:var(--amber)">"X-API-Key: vk_live_..."</span> \
  -G \
  -d <span style="color:var(--amber)">"make=bmw"</span> \
  -d <span style="color:var(--amber)">"fuel_type=diesel"</span> \
  -d <span style="color:var(--amber)">"power_hp_min=200"</span> \
  -d <span style="color:var(--amber)">"year_from=2018"</span>

<span style="color:var(--text-3)"># 200 OK</span>
{
  <span style="color:var(--amber-2)">"data"</span>: [{
    <span style="color:var(--amber-2)">"id"</span>: <span style="color:#f9a8d4">12042</span>,
    <span style="color:var(--amber-2)">"make"</span>:  <span style="color:#86efac">"BMW"</span>,
    <span style="color:var(--amber-2)">"model"</span>: <span style="color:#86efac">"5 Series"</span>,
    <span style="color:var(--amber-2)">"generation"</span>: <span style="color:#86efac">"G30 (2017–2023)"</span>,
    <span style="color:var(--amber-2)">"variant"</span>: <span style="color:#86efac">"520d"</span>,
    <span style="color:var(--amber-2)">"fuel_type"</span>: <span style="color:#86efac">"DIESEL"</span>,
    <span style="color:var(--amber-2)">"power_hp"</span>: <span style="color:#f9a8d4">190</span>,
    <span style="color:var(--amber-2)">"specs"</span>: { <span style="color:var(--text-3)">…</span> }
  }],
  <span style="color:var(--amber-2)">"meta"</span>: {
    <span style="color:var(--amber-2)">"total"</span>: <span style="color:#f9a8d4">128</span>,
    <span style="color:var(--amber-2)">"per_page"</span>: <span style="color:#f9a8d4">20</span>,
    <span style="color:var(--amber-2)">"current_page"</span>: <span style="color:#f9a8d4">1</span>
  }
}</pre>
            </div>

            {{-- VIN Decode --}}
            <div style="border:1px solid var(--border);overflow:hidden;">
                <div style="background:rgba(245,158,11,0.06);border-bottom:1px solid var(--border);padding:0.65rem 1rem;display:flex;align-items:center;gap:0.6rem;">
                    <span style="font-size:0.63rem;font-weight:700;padding:0.2rem 0.5rem;background:rgba(245,158,11,0.12);color:var(--amber);font-family:'JetBrains Mono',monospace;">POST</span>
                    <span style="font-family:'JetBrains Mono',monospace;font-size:0.78rem;color:var(--text-2);">/api/v1/vin/decode</span>
                    <span style="margin-left:auto;font-size:0.68rem;color:var(--text-3);">VIN lookup</span>
                </div>
                <pre style="margin:0;padding:1.25rem;background:var(--bg-3);font-family:'JetBrains Mono',monospace;font-size:0.75rem;line-height:1.7;overflow-x:auto;color:var(--text-2);"><span style="color:var(--text-3)"># Request</span>
curl <span style="color:var(--amber)">"{{ $apiBase }}/api/v1/vin/decode"</span> \
  -X POST \
  -H <span style="color:var(--amber)">"X-API-Key: vk_live_..."</span> \
  -H <span style="color:var(--amber)">"Content-Type: application/json"</span> \
  -d <span style="color:var(--amber)">'{"vin": "WBA5A5C5XED123456"}'</span>

<span style="color:var(--text-3)"># 200 OK</span>
{
  <span style="color:var(--amber-2)">"data"</span>: {
    <span style="color:var(--amber-2)">"vin"</span>: <span style="color:#86efac">"WBA5A5C5XED123456"</span>,
    <span style="color:var(--amber-2)">"wmi"</span>: <span style="color:#86efac">"WBA"</span>,
    <span style="color:var(--amber-2)">"make"</span>: <span style="color:#86efac">"BMW"</span>,
    <span style="color:var(--amber-2)">"model"</span>: <span style="color:#86efac">"3 Series"</span>,
    <span style="color:var(--amber-2)">"model_year"</span>: <span style="color:#f9a8d4">2014</span>,
    <span style="color:var(--amber-2)">"best_match"</span>: { <span style="color:var(--amber-2)">"model"</span>: <span style="color:#86efac">"3 Series"</span>, <span style="color:var(--amber-2)">"confidence"</span>: <span style="color:#f9a8d4">0.79</span> },
    <span style="color:var(--amber-2)">"meta"</span>: { <span style="color:var(--amber-2)">"status"</span>: <span style="color:#86efac">"high_confidence"</span> }
  }
}</pre>
            </div>

        </div>
        <p style="margin-top:1.25rem;font-size:0.8rem;color:var(--text-3);text-align:center;">
            VIN shown is illustrative. Response includes numeric <code style="font-family:'JetBrains Mono',monospace;font-size:0.75rem;">confidence</code> score (0.0–1.0) and <code style="font-family:'JetBrains Mono',monospace;font-size:0.75rem;">meta.status</code>: <code style="font-family:'JetBrains Mono',monospace;font-size:0.75rem;">high_confidence</code> · <code style="font-family:'JetBrains Mono',monospace;font-size:0.75rem;">candidates</code> · <code style="font-family:'JetBrains Mono',monospace;font-size:0.75rem;">unresolved</code> — reported in every VIN decode response.
            <a href="/docs" target="_blank" style="color:var(--amber);margin-left:0.5rem;">Full schema in Swagger →</a>
        </p>
    </div>
</section>

<style>
    @@media(max-width:768px){
        .code-grid { grid-template-columns: 1fr !important; }
    }
</style>

<!-- ── FREE VIN CHECK ────────────────────────────────────────────────────── -->
<section id="vin-check" style="padding:5rem 0;border-top:1px solid var(--border);background:var(--bg-2);">
    <div class="container-md">
        <div style="font-family:'JetBrains Mono',monospace;font-size:0.72rem;color:var(--amber);letter-spacing:0.12em;text-transform:uppercase;margin-bottom:0.75rem;">// free vin check</div>
        <h2 style="font-size:clamp(1.5rem,2.5vw,2rem);font-weight:900;letter-spacing:-0.03em;color:#fff;margin-bottom:0.5rem;">Try a free VIN decode — right now</h2>
        <p style="font-size:0.875rem;color:var(--text-2);margin-bottom:2rem;max-width:560px;line-height:1.7;">Enter any 17-character VIN to preview the Veltrixia catalog — make, model, generation, year, and match confidence. No account needed to try; <a href="/register" style="color:var(--amber);text-decoration:underline;">create a free account</a> for engine variant, drivetrain, specs, and 50 decodes/month.</p>

        <div class="vin-check-form">
            <div class="vin-check-row">
                <input type="text" id="vin-input" class="vin-check-input"
                    placeholder="e.g. WVWZZZ6RZCY537178"
                    maxlength="25"
                    autocomplete="off"
                    autocapitalize="characters"
                    spellcheck="false"
                    onkeydown="if(event.key==='Enter')runVinCheck()">
                <select id="vin-region" class="vin-check-select" title="Region hint">
                    <option value="GLOBAL">GLOBAL</option>
                    <option value="EU">EU</option>
                    <option value="NA">NA</option>
                    <option value="APAC">APAC</option>
                    <option value="LATAM">LATAM</option>
                    <option value="MEA">MEA</option>
                </select>
                <button id="vin-check-btn" class="btn btn-primary" onclick="runVinCheck()" type="button">
                    <span id="vin-btn-text">Check VIN</span>
                    <span id="vin-btn-spinner" style="display:none;width:14px;height:14px;border:2px solid rgba(255,255,255,0.3);border-top-color:#fff;border-radius:50%;animation:spin 0.7s linear infinite;"></span>
                </button>
            </div>
            <div id="vin-error" class="vin-check-error" style="display:none;"></div>
            <div id="vin-error-cta" style="display:none;"></div>
        </div>

        <div id="vin-result" style="display:none;margin-top:1.75rem;max-width:680px;"></div>

        <p style="margin-top:1.5rem;font-size:0.75rem;color:var(--text-3);line-height:1.6;">
            Public demo · Results use confidence scoring and candidate matching. Masked European VINs may produce partial or candidate results.
            Not sourced from manufacturer databases.
        </p>
    </div>
</section>

<!-- ── FAQ ───────────────────────────────────────────────────────────────── -->
<section class="faq-section" id="faq">
    <div class="container-md">
        <div style="margin-bottom:2rem;">
            <div style="font-family:'JetBrains Mono',monospace;font-size:0.72rem;color:var(--amber);letter-spacing:0.12em;text-transform:uppercase;margin-bottom:0.75rem;">// faq</div>
            <h2 style="font-size:clamp(1.6rem,2.8vw,2.2rem);font-weight:900;letter-spacing:-0.03em;color:#fff;">Common questions</h2>
        </div>

        <div class="faq-list">

            {{-- ── Authentication & Keys ─────────────────────────────────── --}}
            <div class="faq-cat-label" style="border-top:none;">Authentication &amp; API Keys</div>

            <div class="faq-item">
                <button class="faq-question" aria-expanded="false">
                    How do I authenticate with the API?
                    <span class="faq-indicator">+</span>
                </button>
                <div class="faq-answer">
                    Include your API key in either the <code>Authorization: Bearer {key}</code> header or the <code>X-API-Key: {key}</code> header. Both are accepted on all protected endpoints. If neither is provided, the API returns <code>401 missing_api_key</code>.<br><br>
                    <strong>Example:</strong><br>
                    <code>curl -H "X-API-Key: vk_live_…" {{ $apiBase }}/api/v1/vehicles</code>
                </div>
            </div>

            <div class="faq-item">
                <button class="faq-question" aria-expanded="false">
                    Where do I get my API key?
                    <span class="faq-indicator">+</span>
                </button>
                <div class="faq-answer">
                    Log in to your dashboard, go to <strong>API Keys</strong>, and click <strong>Create Key</strong>. Your key is shown exactly once — copy it immediately. Keys cannot be retrieved after creation; if lost, revoke it and generate a new one.<br><br>
                    You can hold multiple active keys simultaneously (limit depends on your plan). Useful for separating test and production traffic, or rotating without downtime.
                </div>
            </div>

            <div class="faq-item">
                <button class="faq-question" aria-expanded="false">
                    What happens if my key is revoked?
                    <span class="faq-indicator">+</span>
                </button>
                <div class="faq-answer">
                    Revoked keys return <code>401 invalid_api_key</code> immediately. Revocation propagates in real time — there is no grace period. Generate and deploy a replacement key before revoking the old one to avoid downtime.
                </div>
            </div>

            {{-- ── Vehicle Search ────────────────────────────────────────── --}}
            <div class="faq-cat-label">Vehicle Search</div>

            <div class="faq-item">
                <button class="faq-question" aria-expanded="false">
                    What query filters are available on <code>GET /api/v1/vehicles</code>?
                    <span class="faq-indicator">+</span>
                </button>
                <div class="faq-answer">
                    16 filter dimensions, all composable via AND logic:
                    <ul>
                        <li><code>q</code> — full-text search across make, model, generation, variant, engine, keywords</li>
                        <li><code>make</code>, <code>model</code>, <code>generation</code> — make/model/generation match (accepts slug or plain name)</li>
                        <li><code>body_type</code> — <code>suv</code>, <code>sedan</code>, <code>hatchback</code>, <code>wagon</code>, <code>coupe</code>, <code>convertible</code>, <code>van</code>, <code>pickup</code></li>
                        <li><code>fuel_type</code> — <code>petrol</code>, <code>diesel</code>, <code>hybrid</code> (expands to all 3 hybrid sub-types), <code>full_hybrid</code>, <code>mild_hybrid</code>, <code>plug_in_hybrid</code>, <code>cng</code>, <code>lpg</code>, <code>flex_fuel</code></li>
                        <li><code>drivetrain</code> — <code>fwd</code>, <code>rwd</code>, <code>awd</code>, <code>4x4</code></li>
                        <li><code>transmission_type</code> — <code>auto</code>, <code>manual</code>, <code>cvt</code>, <code>dct</code>, <code>reduction_gear</code></li>
                        <li><code>year</code> — vehicles whose production range includes this exact year</li>
                        <li><code>year_from</code>, <code>year_to</code> — narrow to a specific production period</li>
                        <li><code>power_hp_min</code> / <code>power_hp_max</code> — horsepower range</li>
                        <li><code>displacement_cc_min</code> / <code>displacement_cc_max</code> — engine displacement range</li>
                        <li><code>market_region</code> — e.g. <code>EU</code>, <code>NA</code>, <code>JP</code></li>
                    </ul>
                    Add <code>sort</code> and <code>per_page</code> for ordering and pagination. See <a href="/docs" target="_blank" style="color:var(--amber);">/docs</a> for the full reference.
                </div>
            </div>

            <div class="faq-item">
                <button class="faq-question" aria-expanded="false">
                    How does the <code>?q=</code> full-text search work?
                    <span class="faq-indicator">+</span>
                </button>
                <div class="faq-answer">
                    <code>q</code> searches a pre-built index covering make, model, generation, variant, engine code, and keywords in a single query. Whitespace-separated tokens are matched independently with AND logic — all tokens must match. Tokens shorter than 2 characters are ignored.<br><br>
                    Use specific terms for precise results: <code>q=toyota+corolla+e180</code> narrows to a single generation. <code>q=1.6+tdi</code> matches all 1.6 TDI variants across makes. You can combine <code>q</code> with any other filter; for example <code>q=corolla&fuel_type=hybrid</code>.
                </div>
            </div>

            <div class="faq-item">
                <button class="faq-question" aria-expanded="false">
                    What does a vehicle record contain?
                    <span class="faq-indicator">+</span>
                </button>
                <div class="faq-answer">
                    Every record includes:
                    <ul>
                        <li><strong>Identity</strong> — make, model, generation, variant (name + URL slug), market region, production years</li>
                        <li><strong>Drivetrain</strong> — fuel type, body type, drivetrain, transmission type, engine displacement, power (hp/kW), torque</li>
                        <li><strong>Specs</strong> — curb weight, dimensions (length, width, height, wheelbase), top speed, 0–100 acceleration, fuel consumption, CO₂ emissions, electric range, battery capacity, front/rear suspension, towing capacity</li>
                        <li><strong>Text</strong> — LLM-generated summaries: short summary, market summary, powertrain summary, use-case tags</li>
                    </ul>
                    Fields unavailable for a given vehicle are returned as <code>null</code>, never as fabricated defaults.
                </div>
            </div>

            {{-- ── VIN Decode ────────────────────────────────────────────── --}}
            <div class="faq-cat-label">VIN Decode</div>

            <div class="faq-item">
                <button class="faq-question" aria-expanded="false">
                    How does VIN decode work?
                    <span class="faq-indicator">+</span>
                </button>
                <div class="faq-answer">
                    VIN decoding runs a multi-stage pipeline:
                    <ul>
                        <li><strong>WMI lookup</strong> — the first 3 characters identify the manufacturer</li>
                        <li><strong>VDS matching</strong> — characters 4–9 are compared against known pattern rules for that manufacturer</li>
                        <li><strong>Model year decode</strong> — position 10 maps to a calendar year via the standard encoding table</li>
                        <li><strong>Check digit validation</strong> — position 9 is verified against the weighted checksum algorithm (North American VINs)</li>
                    </ul>
                    When the heuristic scores a clear winner — WMI identified and the best candidate's score clearly separated from the runner-up — the API returns <code>status: "high_confidence"</code>. When multiple plausible matches exist without a clear winner, the API returns <code>status: "candidates"</code> with a ranked list. When no match can be found, it returns <code>status: "unresolved"</code>. Pattern rules are built from observed production data — they are not sourced from manufacturer databases and should not be treated as factory-guaranteed specifications.
                </div>
            </div>

            <div class="faq-item">
                <button class="faq-question" aria-expanded="false">
                    What do the confidence levels mean?
                    <span class="faq-indicator">+</span>
                </button>
                <div class="faq-answer">
                    Every VIN decode response includes a numeric <code>confidence</code> score (0.0–1.0) on each candidate and a <code>meta.status</code> field:
                    <ul>
                        <li><code>high_confidence</code> — the top-ranked candidate scored ≥ 0.65, or ≥ 0.60 with a clear gap above the runner-up; make is reliably correct and the model match is strong</li>
                        <li><code>candidates</code> — the WMI was identified but multiple models score similarly; a ranked list is returned so your app can present options or ask the user to confirm</li>
                        <li><code>unresolved</code> — the WMI could not be matched or no catalog rows scored above the minimum threshold; make may still be present in the <code>decoded</code> field</li>
                    </ul>
                    Make accuracy is strong across all status levels. Model and generation accuracy is highest for <code>high_confidence</code> results. See <a href="/docs/vin-accuracy" style="color:var(--amber);">VIN accuracy notes</a> for known limitations.
                </div>
            </div>

            <div class="faq-item">
                <button class="faq-question" aria-expanded="false">
                    Why do I get candidates instead of a single definitive result?
                    <span class="faq-indicator">+</span>
                </button>
                <div class="faq-answer">
                    Many VINs — especially older vehicles and non-North-American models — were encoded before a universal VDS standard was mandated. The VDS portion encodes trim, engine, and body without a single global lookup table.<br><br>
                    When no exact production rule covers the VDS pattern, the API returns the most plausible candidates ranked by confidence score rather than returning a confidently wrong answer. Your application can choose to present the top candidate, ask the user to confirm, or display all candidates — the data supports any of those UX decisions.
                </div>
            </div>

            <div class="faq-item">
                <button class="faq-question" aria-expanded="false">
                    Why do some European VINs return partial or lower-confidence results?
                    <span class="faq-indicator">+</span>
                </button>
                <div class="faq-answer">
                    EU regulations permit masking the last 6 digits of a VIN in service records and type-approval documents (GDPR + Regulation 2018/858). A masked VIN with <code>*</code> in positions 12–17 is structurally valid but the serial number and check digit cannot be verified.<br><br>
                    The API decodes what it can from the WMI and VDS and returns <code>candidates</code> status with ranked matches. Unmasked full VINs from any region are decoded with the same pipeline and can yield <code>high_confidence</code> status when the VDS pattern scores clearly above other candidates.
                </div>
            </div>

            <div class="faq-item">
                <button class="faq-question" aria-expanded="false">
                    What's the difference between <code>/vin/decode</code> and <code>/vin/decode/batch</code>?
                    <span class="faq-indicator">+</span>
                </button>
                <div class="faq-answer">
                    <code>POST /api/v1/vin/decode</code> accepts a single VIN per request.<br>
                    <code>POST /api/v1/vin/decode/batch</code> accepts an array of VINs in one HTTP call — the maximum batch size depends on your plan tier.<br><br>
                    <strong>Quota counting:</strong> each VIN in a batch counts as one unit against your VIN-decode quota, not one per batch request. A batch of 10 VINs costs 10 VIN quota units. Batch decode is available on Pro and Premium plans.
                </div>
            </div>

            {{-- ── Rate Limits & Usage ───────────────────────────────────── --}}
            <div class="faq-cat-label">Rate Limits &amp; Usage</div>

            <div class="faq-item">
                <button class="faq-question" aria-expanded="false">
                    How are rate limits enforced?
                    <span class="faq-indicator">+</span>
                </button>
                <div class="faq-answer">
                    Limits operate on two independent layers:
                    <ul>
                        <li><strong>Per-minute limit</strong> — maximum requests per 60-second window. Exceeding this returns <code>429 rate_limit_exceeded</code> with <code>"limit_type": "minute"</code>.</li>
                        <li><strong>Period limit</strong> — total requests within your billing period. Exceeding this returns <code>429 plan_limit_exceeded</code> with <code>"limit_type": "period"</code>.</li>
                    </ul>
                    Both limits apply to vehicle requests and VIN requests independently. VIN quota is tracked and reported separately from vehicle quota.
                </div>
            </div>

            <div class="faq-item">
                <button class="faq-question" aria-expanded="false">
                    What rate-limit headers does the API return?
                    <span class="faq-indicator">+</span>
                </button>
                <div class="faq-answer">
                    Vehicle endpoint responses:
                    <ul>
                        <li><code>X-RateLimit-Limit</code> — total requests allowed in your period</li>
                        <li><code>X-RateLimit-Remaining</code> — requests remaining in the current period</li>
                        <li><code>X-RateLimit-Reset</code> — Unix timestamp when the period resets</li>
                        <li><code>X-RateLimit-Window: period</code></li>
                    </ul>
                    VIN decode responses use <code>X-RateLimit-VIN-Limit</code>, <code>X-RateLimit-VIN-Remaining</code>, <code>X-RateLimit-VIN-Reset</code> equivalents so both quotas are visible independently.
                </div>
            </div>

            <div class="faq-item">
                <button class="faq-question" aria-expanded="false">
                    When does my usage quota reset?
                    <span class="faq-indicator">+</span>
                </button>
                <div class="faq-answer">
                    Depends on your plan type:
                    <ul>
                        <li><strong>Billing-cycle plans</strong> — quota resets on the anniversary of your subscription date each month (e.g. the 5th if you subscribed on the 5th).</li>
                        <li><strong>Calendar-month plans</strong> — quota resets on the 1st of each calendar month regardless of subscription date.</li>
                    </ul>
                    The <code>X-RateLimit-Reset</code> header in every response gives the exact Unix timestamp of your next reset. Your dashboard also shows the reset date in a human-readable format.<br><br>
                    You'll receive an email notification when you reach 80% of your period quota.
                </div>
            </div>

            {{-- ── Billing ───────────────────────────────────────────────── --}}
            <div class="faq-cat-label">Billing &amp; Plans</div>

            <div class="faq-item">
                <button class="faq-question" aria-expanded="false">
                    What happens when I hit my plan limit?
                    <span class="faq-indicator">+</span>
                </button>
                <div class="faq-answer">
                    Requests beyond your period limit return <code>429 Period limit exceeded</code> with <code>X-RateLimit-Remaining: 0</code>. Requests that began before the limit was reached are still served. Your service does not go down — only new requests beyond the cap are rejected.<br><br>
                    You can upgrade your plan at any time from the dashboard. The new quota takes effect immediately upon upgrade.
                </div>
            </div>

            <div class="faq-item">
                <button class="faq-question" aria-expanded="false">
                    How do I upgrade my plan?
                    <span class="faq-indicator">+</span>
                </button>
                <div class="faq-answer">
                    Go to your dashboard → <strong>Billing</strong> → <strong>Upgrade Plan</strong>. Upgrades are processed via Stripe. The higher quota takes effect immediately once payment is confirmed — you do not need to wait for the next billing cycle. Your usage counter carries over and resets on your normal renewal date.
                </div>
            </div>

            {{-- ── Error Responses ───────────────────────────────────────── --}}
            <div class="faq-cat-label">Error Responses</div>

            <div class="faq-item">
                <button class="faq-question" aria-expanded="false">
                    What format do error responses use?
                    <span class="faq-indicator">+</span>
                </button>
                <div class="faq-answer">
                    All error responses are JSON with at minimum: <code>{ "message": "…", "error": "error_code" }</code>. Validation errors include an <code>errors</code> object keyed by field name.<br><br>
                    Common HTTP status codes:
                    <ul>
                        <li><code>400</code> — bad request</li>
                        <li><code>401</code> — missing or invalid API key</li>
                        <li><code>402</code> — no active subscription</li>
                        <li><code>404</code> — vehicle or resource not found</li>
                        <li><code>422</code> — validation error (field-level details in <code>errors</code>)</li>
                        <li><code>429</code> — rate limit exceeded (per-minute or period)</li>
                        <li><code>500</code> — internal server error (rare; report via support if persistent)</li>
                    </ul>
                </div>
            </div>

        </div>{{-- end .faq-list --}}
    </div>
</section>

<!-- ── CTA ───────────────────────────────────────────────────────────────── -->
<section class="cta-section">
    <div class="container" style="text-align:center;position:relative;z-index:1;">
        <div style="font-family:'JetBrains Mono',monospace;font-size:0.72rem;color:var(--cyan);letter-spacing:0.12em;text-transform:uppercase;margin-bottom:1rem;">// get started</div>
        <h2 class="cta-title">Ship faster.<br>Query smarter.</h2>
        <p class="cta-sub">Free tier requires no credit card. Upgrade when you're ready.</p>
        <div style="display:flex;gap:1rem;justify-content:center;flex-wrap:wrap;">
            <a href="{{ route('register.page') }}" class="btn btn-primary btn-lg">Create Free Account</a>
            <a href="{{ route('pricing') }}" class="btn btn-secondary btn-lg">View Pricing</a>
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
        <a href="#faq">FAQ</a>
        <a href="{{ route('terms') }}">Terms</a>
        <a href="{{ route('privacy') }}">Privacy</a>
        <a href="{{ route('login.page') }}">Login</a>
        <a href="{{ route('register.page') }}">Register</a>
    </div>
</footer>
@endsection

@section('scripts')
<script>
// ── Dynamic navbar auth check ─────────────────────────────────────────────
// Server-side auth() renders the correct buttons when the session cookie is
// present. This JS fallback handles the edge case where the cookie arrives
// after Blade has already rendered (e.g. first load after JS-driven login).
(async function () {
    const wrap = document.getElementById('navbar-actions-home');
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
    } catch (_) { /* network error — leave as-is */ }
})();

// ── Live stats from GET /api/v1/vehicles/stats (cached 24h server-side) ──
// Sources:
//   total_vehicles       → catalog_vehicle COUNT(*)
//   total_brands         → catalog_vehicle COUNT(DISTINCT make_name)
//   year_min / year_max  → MIN(year_from) / MAX(COALESCE(year_to, year_from))
(async function loadPublicStats() {
    try {
        const res = await fetch('/api/v1/vehicles/stats', {
            headers: { 'Accept': 'application/json' },
        });
        if (!res.ok) return;
        const s = await res.json();

        // Vehicles: floor to nearest 1 000, display as "XXK+"
        const vCount = parseInt(s.total_vehicles, 10) || 0;
        if (vCount > 0) {
            const vk = Math.floor(vCount / 1000);
            document.getElementById('stat-vehicles').innerHTML =
                vk + '<span>K+</span>';
        }

        // Brands: show exact count with "+" suffix
        const bCount = parseInt(s.total_brands, 10) || 0;
        if (bCount > 0) {
            document.getElementById('stat-brands').innerHTML =
                bCount + '<span>+</span>';
        }

        // Year range: show as "YYYY–YYYY"
        if (s.year_min && s.year_max) {
            document.getElementById('stat-years').innerHTML =
                s.year_min + '<span>–' + s.year_max + '</span>';
        }
    } catch (_) { /* network error — placeholders remain */ }
})();

// ── FAQ accordion ─────────────────────────────────────────────────────────
document.querySelectorAll('.faq-question').forEach(function (btn) {
    btn.addEventListener('click', function () {
        const answer  = btn.nextElementSibling;
        const isOpen  = btn.getAttribute('aria-expanded') === 'true';

        // Close all other open items first
        document.querySelectorAll('.faq-question[aria-expanded="true"]').forEach(function (other) {
            if (other !== btn) {
                other.setAttribute('aria-expanded', 'false');
                other.nextElementSibling.classList.remove('open');
            }
        });

        // Toggle this item
        btn.setAttribute('aria-expanded', isOpen ? 'false' : 'true');
        answer.classList.toggle('open', !isOpen);
    });
});

// ── Public free VIN check ──────────────────────────────────────────────────
async function runVinCheck() {
    const input    = document.getElementById('vin-input');
    const region   = document.getElementById('vin-region');
    const btn      = document.getElementById('vin-check-btn');
    const btnText  = document.getElementById('vin-btn-text');
    const spinner  = document.getElementById('vin-btn-spinner');
    const errorEl  = document.getElementById('vin-error');
    const resultEl = document.getElementById('vin-result');

    const vin = (input.value || '').replace(/[\s\-_]/g, '').toUpperCase();

    // Client-side pre-check
    errorEl.style.display = 'none';
    document.getElementById('vin-error-cta').style.display = 'none';
    if (!vin) { showVinError('Enter a VIN to check.'); return; }
    if (vin.length !== 17) { showVinError('VIN must be 17 characters (you entered ' + vin.length + ').'); return; }

    // Loading state
    btn.disabled    = true;
    btnText.style.display  = 'none';
    spinner.style.display  = 'inline-block';
    resultEl.style.display = 'none';

    try {
        const res = await fetch('/api/public/vin-check', {
            method:  'POST',
            headers: { 'Content-Type': 'application/json', 'Accept': 'application/json' },
            body:    JSON.stringify({ vin, region: region.value }),
        });

        const json = await res.json();

        if (res.status === 429) {
            renderVinRateLimit(resultEl, json);
        } else if (res.status === 422) {
            showVinError(json.message || 'Invalid VIN format.');
        } else if (!res.ok) {
            showVinError('An error occurred. Please try again in a moment.');
        } else {
            renderVinResult(resultEl, json.data);
        }
    } catch (_) {
        showVinError('Network error. Check your connection and try again.');
    } finally {
        btn.disabled           = false;
        btnText.style.display  = 'inline';
        spinner.style.display  = 'none';
    }
}

function showVinError(msg) {
    const el = document.getElementById('vin-error');
    el.textContent    = '✕  ' + msg;
    el.style.display  = 'block';
    const ctaEl = document.getElementById('vin-error-cta');
    ctaEl.innerHTML   = ctaHtml();
    ctaEl.style.display = 'block';
    document.getElementById('vin-result').style.display = 'none';
}

function vinBadgeHtml(status) {
    const map = {
        exact:           ['exact',           'vin-badge-exact'],
        high_confidence: ['high confidence', 'vin-badge-high'],
        candidates:      ['candidates',      'vin-badge-medium'],
        unresolved:      ['unresolved',      'vin-badge-none'],
    };
    const [label, cls] = map[status] || ['unknown', 'vin-badge-none'];
    return '<span class="vin-badge ' + cls + '">' + label + '</span>';
}

function ctaHtml() {
    @auth
    const registerUrl = '/dashboard';
    const registerLabel = 'Go to Dashboard';
    @else
    const registerUrl = '/register';
    const registerLabel = 'Create free account';
    @endauth
    return '<div class="vin-cta-strip">' +
        '<span><strong>Preview only.</strong> The full API includes engine variant, drivetrain, transmission type, full specs (weight, dimensions, 0–100 km/h), batch decode, and 50 free VIN decodes/month — no credit card needed.</span>' +
        '<div style="display:flex;gap:0.6rem;flex-shrink:0;">' +
        '<a href="' + registerUrl + '" class="btn btn-primary btn-sm">' + registerLabel + '</a>' +
        '<a href="/docs" target="_blank" class="btn btn-outline btn-sm">API Docs</a>' +
        '</div></div>';
}

function renderVinResult(el, data) {
    if (!data) { el.style.display = 'none'; return; }

    const status    = data.meta?.status || 'unresolved';
    const decoded   = data.decoded  || {};
    const best      = data.best_match;
    const cands     = data.candidates || [];
    const meta      = data.meta || {};

    let html = '<div class="vin-result-card">';

    // Header
    html += '<div class="vin-result-header">';
    html += '<span class="ep-method ep-post" style="font-size:0.63rem;">VIN</span>';
    html += '<span style="font-family:\'JetBrains Mono\',monospace;font-size:0.8rem;color:#fff;letter-spacing:0.05em;">' + escHtml(data.input?.vin || '') + '</span>';
    html += vinBadgeHtml(status);
    if (meta.checksum_valid === true)  html += '<span style="margin-left:auto;font-size:0.68rem;color:#4ade80;">✓ checksum</span>';
    if (meta.checksum_valid === false) html += '<span style="margin-left:auto;font-size:0.68rem;color:var(--text-3);">checksum n/a</span>';
    html += '</div>';

    html += '<div class="vin-result-body">';

    if (best || status === 'high_confidence' || status === 'exact') {
        // WMI decoded basics row
        html += '<div class="vin-result-row">';
        if (decoded.wmi)  html += field('WMI',  '<span class="mono">' + escHtml(decoded.wmi) + '</span>');
        if (decoded.make) html += field('Make', escHtml(decoded.make));
        if (decoded.year) html += field('Year', String(decoded.year));
        html += '</div>';

        if (best) {
            // Best match details
            html += '<div class="vin-result-row" style="padding-top:0.75rem;border-top:1px solid var(--border);">';
            if (best.model)      html += field('Model',      escHtml(best.model));
            if (best.generation) html += field('Generation', escHtml(best.generation));
            html += '</div>';
            html += '<div class="vin-result-row">';
            if (best.fuel_type)  html += field('Fuel',       escHtml(best.fuel_type));
            if (best.body_type)  html += field('Body',       escHtml(best.body_type));
            const yr = best.year_from ? (best.year_from + (best.year_to ? '–' + best.year_to : '+')) : null;
            if (yr) html += field('Produced', yr);
            html += '</div>';
        }
    } else if (status === 'unresolved' && !best && cands.length === 0) {
        html += '<div class="vin-unresolved">';
        if (decoded.wmi)  html += '<div>WMI: <span style="color:var(--amber)">' + escHtml(decoded.wmi) + '</span></div>';
        if (decoded.make) html += '<div>Make: ' + escHtml(decoded.make) + '</div>';
        html += '<div style="margin-top:0.5rem;color:var(--red)">No catalog match found for this VIN pattern.</div>';
        html += '</div>';
    } else {
        // Candidates only (no strong best_match)
        html += '<div class="vin-result-row">';
        if (decoded.wmi)  html += field('WMI',  '<span class="mono">' + escHtml(decoded.wmi) + '</span>');
        if (decoded.make) html += field('Make', escHtml(decoded.make));
        if (decoded.year) html += field('Year', String(decoded.year));
        html += '</div>';
    }

    // Candidates list
    if (cands.length > 0) {
        const showCands = best ? cands.slice(0, 3) : cands;
        if (showCands.length > 0) {
            html += '<div class="vin-candidates">';
            html += '<div style="font-family:\'JetBrains Mono\',monospace;font-size:0.68rem;color:var(--text-3);text-transform:uppercase;letter-spacing:0.08em;margin-bottom:0.4rem;">' +
                (best ? 'Other candidates' : 'Top candidates') + '</div>';
            showCands.forEach(function (c, i) {
                const pct = c.confidence != null ? Math.round(c.confidence * 100) + '%' : '';
                html += '<div class="vin-cand-item">';
                html += '<span class="vin-cand-num">' + (i + 1) + '</span>';
                html += '<span style="flex:1;">' +
                    escHtml([c.make, c.model, c.generation].filter(Boolean).join(' · ')) +
                    '</span>';
                if (pct) html += '<span style="font-family:\'JetBrains Mono\',monospace;font-size:0.7rem;color:var(--amber);">' + pct + '</span>';
                html += '</div>';
            });
            html += '</div>';
        }
    }

    // Limitation note
    if (meta.limitation_note) {
        html += '<div class="vin-limitation">⚠ ' + escHtml(meta.limitation_note) + '</div>';
    }

    html += '</div>'; // .vin-result-body
    html += '</div>'; // .vin-result-card

    // Conversion CTA
    html += ctaHtml();

    el.innerHTML       = html;
    el.style.display   = 'block';
    el.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
}

function renderVinRateLimit(el, json) {
    el.innerHTML =
        '<div class="vin-result-card">' +
        '<div class="vin-result-body">' +
        '<div style="font-family:\'JetBrains Mono\',monospace;font-size:0.82rem;color:var(--red);">429 — Rate limit reached</div>' +
        '<p style="font-size:0.83rem;color:var(--text-2);margin:0.5rem 0 0.75rem;">The public demo allows <strong style="color:#fff;">5 VIN checks per hour</strong> and <strong style="color:#fff;">10 per day</strong> per visitor. ' +
        (json.hint || 'Create a free account for higher limits.') + '</p>' +
        ctaHtml() +
        '</div></div>';
    el.style.display = 'block';
}

function field(label, valueHtml) {
    return '<div class="vin-result-field">' +
        '<span class="vin-result-label">' + label + '</span>' +
        '<span class="vin-result-value">' + valueHtml + '</span>' +
        '</div>';
}

function escHtml(s) {
    if (s == null) return '';
    return String(s).replace(/&/g,'&amp;').replace(/</g,'&lt;').replace(/>/g,'&gt;').replace(/"/g,'&quot;');
}
</script>
@endsection

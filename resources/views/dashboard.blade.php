@extends('layouts.app')

@section('title', 'Dashboard | Veltrixia')

@section('head')
<style>
    .dash-layout {
        display: grid;
        grid-template-columns: 220px 1fr;
        min-height: calc(100vh - 64px);
    }

    /*  Sidebar  */
    .sidebar {
        background: #0a0f1a;
        border-right: 1px solid var(--border);
        padding: 1.5rem 0;
        display: flex; flex-direction: column;
        position: sticky; top: 64px; height: calc(100vh - 64px); overflow-y: auto;
    }
    .sidebar-label {
        font-family:'JetBrains Mono',monospace;
        font-size:0.6rem; color: var(--text-3);
        letter-spacing:.12em; text-transform:uppercase;
        padding: 0 0.75rem; margin: 1rem 0 0.35rem;
    }
    .sidebar-item {
        display: flex; align-items: center; gap: 0.6rem;
        padding: 0.5rem 0.75rem; margin: 0 0.5rem;
        border-radius: 6px; cursor: pointer;
        font-size: 0.83rem; font-weight: 500; color: var(--text-2);
        transition: all 0.15s; text-decoration: none;
        border: 1px solid transparent;
    }
    .sidebar-item:hover { background: rgba(255,255,255,0.04); color: var(--text); }
    .sidebar-item.active { background: rgba(109,68,255,0.12); color: #a78bfa; border-color: rgba(109,68,255,0.2); }
    .sidebar-item .si-icon { width:16px; text-align:center; flex-shrink:0; font-size:0.9rem; }
    .sidebar-spacer { flex:1; }
    .sidebar-user {
        padding: 1rem;
        border-top: 1px solid var(--border);
        margin-top: 1rem;
    }
    .sidebar-user-name { font-size:0.83rem; font-weight:600; color:var(--text); }
    .sidebar-user-email { font-size:0.72rem; color:var(--text-3); margin-top:0.15rem; word-break:break-all; }
    .sidebar-logout {
        display:block; margin-top:0.75rem;
        font-size:0.78rem; color:var(--text-3);
        cursor:pointer; background:none; border:none;
        font-family:inherit; text-align:left; padding:0;
        transition: color .2s;
    }
    .sidebar-logout:hover { color: var(--accent-3); }

    /*  Main  */
    .dash-main { padding: 2.5rem; overflow-y: auto; }
    .dash-header { margin-bottom: 2rem; }
    .dash-title { font-size:1.5rem; font-weight:800; color:#fff; letter-spacing:-0.03em; }
    .dash-sub { font-size:0.85rem; color:var(--text-2); margin-top:0.25rem; }

    /*  Stats row  */
    .stats-row { display:grid; grid-template-columns:repeat(3,1fr); gap:1rem; margin-bottom:2rem; }
    .stat-card {
        background: var(--bg-2); border:1px solid var(--border);
        padding:1.25rem 1.5rem; position:relative; overflow:hidden;
    }
    .stat-card::after {
        content:''; position:absolute; top:0; left:0; right:0; height:2px;
        background: linear-gradient(90deg, var(--accent), var(--accent-2));
    }
    .stat-card-label { font-size:0.72rem; color:var(--text-3); text-transform:uppercase; letter-spacing:.08em; margin-bottom:.5rem; font-family:'JetBrains Mono',monospace; }
    .stat-card-value { font-size:1.8rem; font-weight:800; color:#fff; font-family:'JetBrains Mono',monospace; line-height:1; }
    .stat-card-hint { font-size:0.72rem; color:var(--text-3); margin-top:.35rem; }

    /*  Section  */
    .dash-section { margin-bottom: 2.5rem; }
    .dash-section-head {
        display:flex; align-items:flex-start; justify-content:space-between;
        margin-bottom: 1rem; gap:1rem;
    }
    .dash-section-title { font-size:1rem; font-weight:700; color:#fff; }
    .dash-section-sub { font-size:0.78rem; color:var(--text-3); margin-top:0.1rem; }

    /*  Keys table  */
    .keys-table { width:100%; border-collapse:collapse; }
    .keys-table th {
        text-align:left; padding:0.6rem 0.75rem;
        font-size:0.72rem; font-weight:600; color:var(--text-3);
        text-transform:uppercase; letter-spacing:.07em;
        border-bottom: 1px solid var(--border);
        white-space:nowrap;
    }
    .keys-table td {
        padding:0.75rem; border-bottom:1px solid var(--border);
        font-size:0.84rem; color:var(--text); vertical-align:middle;
    }
    .keys-table tr:last-child td { border-bottom:none; }
    .keys-table tr:hover td { background:rgba(255,255,255,0.02); }
    .key-prefix {
        font-family:'JetBrains Mono',monospace;
        font-size:0.8rem; color:var(--accent-2);
        background:rgba(0,212,170,0.07); padding:.2rem .5rem; border-radius:4px;
    }
    .key-row-revoked td { opacity:0.4; }
    .key-row-revoked .key-prefix { text-decoration:line-through; }

    /*  Usage bar  */
    .usage-bar-wrap { height:6px; background:var(--bg-3); border-radius:3px; overflow:hidden; margin-top:.5rem; }
    .usage-bar { height:100%; border-radius:3px; transition:width .5s ease; background:linear-gradient(90deg,var(--accent),var(--accent-2)); }
    .usage-bar.warn { background:linear-gradient(90deg,#f59e0b,#ef4444); }

    /*  Quick start  */
    .qs-block {
        background:var(--bg-3); border:1px solid var(--border);
        border-left:3px solid var(--accent-2);
        padding:1rem 1.25rem;
        margin-bottom:.75rem;
    }
    .qs-label { font-size:.7rem; color:var(--text-3); text-transform:uppercase; letter-spacing:.1em; margin-bottom:.5rem; font-family:'JetBrains Mono',monospace; }
    .qs-code {
        font-family:'JetBrains Mono',monospace;
        font-size:.78rem; color:#a5f3fc;
        line-height:1.7; word-break:break-all;
    }
    .qs-code .kw { color:var(--amber); }
    .qs-code .str { color:#86efac; }
    .qs-code .url { color:#c4b5fd; }

    /*  Subscription card  */
    .sub-card {
        background:var(--bg-2); border:1px solid var(--border);
        padding:1.5rem;
    }
    .sub-card-header { display:flex; align-items:center; justify-content:space-between; flex-wrap:wrap; gap:.75rem; margin-bottom:1.25rem; }
    .sub-plan-name { font-size:1.2rem; font-weight:800; color:#fff; }
    .sub-meta { display:grid; grid-template-columns:repeat(3,1fr); gap:1rem; margin-top:1rem; }
    .sub-meta-item { display:flex; flex-direction:column; gap:.2rem; }
    .sub-meta-label { font-size:.7rem; color:var(--text-3); text-transform:uppercase; letter-spacing:.08em; font-family:'JetBrains Mono',monospace; }
    .sub-meta-value { font-size:.88rem; color:var(--text); font-family:'JetBrains Mono',monospace; }

    /*  Modals  */
    .modal-overlay {
        position:fixed; inset:0; background:rgba(0,0,0,0.7); z-index:500;
        display:none; align-items:center; justify-content:center;
        backdrop-filter:blur(4px);
    }
    .modal-overlay.open { display:flex; }
    .modal-box {
        background:var(--bg-2); border:1px solid var(--border-2);
        border-radius:var(--radius-lg); padding:2rem;
        width:100%; max-width:440px;
        box-shadow:var(--shadow); position:relative;
    }
    .modal-title { font-size:1.1rem; font-weight:700; color:#fff; margin-bottom:.35rem; }
    .modal-sub { font-size:.83rem; color:var(--text-2); margin-bottom:1.5rem; }
    .modal-close { position:absolute; top:1rem; right:1rem; background:none; border:none; color:var(--text-3); cursor:pointer; font-size:1.2rem; line-height:1; }
    .modal-close:hover { color:var(--text); }

    /*  Key reveal  */
    .key-reveal {
        background: var(--bg-3);
        border: 1px solid rgba(0,212,170,0.2);
        border-radius: var(--radius);
        padding: 1rem; margin-bottom:1rem;
    }
    .key-reveal-label { font-size:.72rem; color:var(--text-3); text-transform:uppercase; letter-spacing:.08em; margin-bottom:.35rem; }
    .key-reveal-value { font-family:'JetBrains Mono',monospace; font-size:0.8rem; color:var(--accent-2); word-break:break-all; }
    .key-reveal-warn { font-size:.75rem; color:var(--accent-3); margin-top:.5rem; }

    /*  Plan badge  */
    .plan-badge {
        display:inline-flex; align-items:center; gap:.35rem;
        padding:.25rem .7rem; border-radius:4px;
        font-family:'JetBrains Mono',monospace;
        font-size:.72rem; font-weight:700; text-transform:uppercase; letter-spacing:.06em;
        background:rgba(109,68,255,0.12); color:#a78bfa; border:1px solid rgba(109,68,255,0.2);
    }
    .plan-badge.active   { background:rgba(0,212,170,0.1); color:#34d399; border-color:rgba(0,212,170,0.2); }
    .plan-badge.trialing { background:rgba(34,211,238,0.1); color:#22d3ee; border-color:rgba(34,211,238,0.2); }
    .plan-badge.past_due { background:rgba(245,158,11,0.1); color:#f59e0b; border-color:rgba(245,158,11,0.2); }
    .plan-badge.canceled { background:rgba(255,107,107,0.1); color:#f87171; border-color:rgba(255,107,107,0.2); }

    /*  Empty / loading  */
    .empty-state { text-align:center; padding:3rem 1rem; color:var(--text-3); font-size:.85rem; }
    .empty-state-icon { font-size:2rem; margin-bottom:.5rem; }
    @keyframes shimmer { 0%{background-position:-400px 0} 100%{background-position:400px 0} }
    .skeleton {
        background: linear-gradient(90deg, var(--bg-2) 25%, var(--bg-3) 50%, var(--bg-2) 75%);
        background-size: 800px 100%; animation: shimmer 1.4s infinite;
        border-radius:4px; height:14px; display:block;
    }

    /*  Cancel warning banner  */
    .cancel-banner {
        background:rgba(245,158,11,0.08);
        border:1px solid rgba(245,158,11,0.2);
        border-left:3px solid #f59e0b;
        padding:.75rem 1rem;
        font-size:.83rem; color:#fbbf24;
        display:flex; align-items:center; gap:.6rem;
        margin-bottom:1.5rem;
    }

    @media(max-width:768px){
        .dash-layout{grid-template-columns:1fr;}
        .sidebar{display:none;}
        .stats-row{grid-template-columns:1fr 1fr;}
        .dash-main{padding:1.5rem 1rem;}
        .sub-meta{grid-template-columns:1fr 1fr;}
    }
    @media(max-width:480px){
        .stats-row{grid-template-columns:1fr;}
        .sub-meta{grid-template-columns:1fr;}
        .profile-row{grid-template-columns:1fr;}
    }

    /* ── Account / Profile section ──────────────────────────────────────── */
    .profile-row { display:grid; grid-template-columns:1fr 1fr; gap:1rem; }
    .profile-msg { font-size:.82rem; margin-top:.25rem; }
    .profile-msg.ok  { color:#34d399; }
    .profile-msg.err { color:#f87171; }
    .profile-save-row { display:flex; align-items:center; gap:1rem; margin-top:.25rem; }
    /* ── Settings Drawer ──────────────────────────────────────────────── */
    .settings-overlay {
        position:fixed; inset:0; z-index:500;
        background:rgba(0,0,0,0.6); backdrop-filter:blur(4px);
        opacity:0; pointer-events:none; transition:opacity .25s;
    }
    .settings-overlay.open { opacity:1; pointer-events:all; }
    .settings-drawer {
        position:absolute; top:0; right:0; bottom:0;
        width:460px; max-width:100vw;
        background:#0d1320; border-left:1px solid var(--border);
        display:flex; flex-direction:column;
        transform:translateX(100%); transition:transform .3s cubic-bezier(.22,1,.36,1);
        box-shadow:-8px 0 40px rgba(0,0,0,.5);
    }
    .settings-overlay.open .settings-drawer { transform:translateX(0); }
    .settings-drawer-header {
        display:flex; align-items:center; justify-content:space-between;
        padding:1.25rem 1.5rem;
        border-bottom:1px solid var(--border);
        flex-shrink:0;
    }
    .settings-drawer-title { font-size:1rem; font-weight:700; color:#fff; }
    .settings-drawer-close {
        width:30px; height:30px; border-radius:6px; border:none; cursor:pointer;
        background:rgba(255,255,255,.06); color:var(--text-2); font-size:1.1rem;
        display:flex; align-items:center; justify-content:center;
        transition:background .15s, color .15s;
    }
    .settings-drawer-close:hover { background:rgba(255,107,107,.15); color:#f87171; }
    .settings-tabs {
        display:flex; gap:0; padding:0 1.5rem;
        border-bottom:1px solid var(--border); flex-shrink:0;
    }
    .settings-tab {
        padding:.7rem 1rem .65rem;
        font-size:.83rem; font-weight:600; color:var(--text-3);
        background:none; border:none; cursor:pointer;
        border-bottom:2px solid transparent; margin-bottom:-1px;
        font-family:inherit; transition:color .15s, border-color .15s;
    }
    .settings-tab:hover { color:var(--text-2); }
    .settings-tab.active { color:#a78bfa; border-bottom-color:#6d44ff; }
    .settings-body { flex:1; overflow-y:auto; padding:1.5rem; }
    .settings-panel { display:none; }
    .settings-panel.active { display:block; }
    .settings-block-title { font-size:.78rem; font-weight:700; color:var(--text-2); text-transform:uppercase; letter-spacing:.07em; margin-bottom:1.25rem; }
    .settings-save-row { display:flex; align-items:center; gap:1rem; margin-top:1rem; }
    .settings-msg { font-size:.82rem; }
    .settings-msg.ok  { color:#34d399; }
    .settings-msg.err { color:#f87171; }
    /* ── Email verification banner ──────────────────────────────────────── */
    .verify-banner {
        display:none;
        align-items:center; gap:.75rem; flex-wrap:wrap;
        background:rgba(245,158,11,0.07);
        border:1px solid rgba(245,158,11,0.2);
        border-left:3px solid #f59e0b;
        color:#fbbf24;
        padding:.75rem 1rem;
        font-size:.83rem;
        margin-bottom:1.5rem;
    }
    .verify-banner-text { flex:1; line-height:1.5; }
    @media(max-width:600px){
        .settings-drawer { width:100vw; }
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
        <li><a href="/docs" target="_blank">API Docs</a></li>
        <li><a href="{{ route('pricing') }}">Pricing</a></li>
    </ul>
    <div class="navbar-actions">
        <span id="nav-user" style="font-size:.82rem;color:var(--text-3);"></span>
        <button onclick="logout()" class="btn btn-ghost btn-sm">Sign out</button>
    </div>
</nav>
@endsection

@section('content')
{{-- Hidden form for session-safe logout. The JS logout() submits this
     instead of calling a non-existent API endpoint via fetch(). --}}
<form id="logout-form" method="POST" action="/logout" style="display:none;">
    @csrf
</form>

<div class="dash-layout">

    <!-- Sidebar -->
    <aside class="sidebar">
        <div class="sidebar-label">Workspace</div>
        <a class="sidebar-item active" href="#overview">
            <span class="si-icon">&#9672;</span> Overview
        </a>
        <a class="sidebar-item" href="#keys">
            <span class="si-icon">&#9919;</span> API Keys
        </a>
        <a class="sidebar-item" href="#usage">
            <span class="si-icon">&#9673;</span> Usage
        </a>
        <a class="sidebar-item" href="#quickstart">
            <span class="si-icon">&#9654;</span> Quick Start
        </a>

        <div class="sidebar-label">Account</div>
        <a class="sidebar-item" href="#" onclick="openSettingsModal(); return false;">
            <span class="si-icon">&#9881;</span> Account Settings
        </a>
        <a class="sidebar-item" href="#" onclick="openBillingPortal(); return false;">
            <span class="si-icon">$</span> Billing Portal
        </a>
        <a class="sidebar-item" href="{{ route('pricing') }}">
            <span class="si-icon">&#8679;</span> Upgrade Plan
        </a>

        <div class="sidebar-spacer"></div>
        <div class="sidebar-user">
            <div class="sidebar-user-name" id="sidebar-name"></div>
            <div class="sidebar-user-email" id="sidebar-email"></div>
            <button class="sidebar-logout" onclick="logout()">Sign out </button>
        </div>
    </aside>

    <!-- Main -->
    <main class="dash-main">
        <!-- Checkout success banner -->
        <div id="checkout-banner" style="display:none;" class="cancel-banner">
            <span id="checkout-banner-icon">&#10003;</span>
            <span id="checkout-banner-msg">Payment confirmed! Activating your subscription&hellip;</span>
            <span id="checkout-spinner" class="spinner" style="margin-left:.5rem;display:none;"></span>
        </div>
        <!-- Cancel warning banner -->
        <div id="cancel-banner" style="display:none;" class="cancel-banner">
             Your subscription is set to cancel at the end of the current billing period.
            <a href="#" onclick="openBillingPortal(); return false;" style="color:#f59e0b;text-decoration:underline;margin-left:auto;white-space:nowrap;">Manage </a>
        </div>

        <!-- Email verification banner -->
        <div id="verify-banner" class="verify-banner">
            <span style="font-size:1.1rem;">&#9888;</span>
            <span class="verify-banner-text"><strong>Please verify your email address</strong> — required to create API keys. Check your inbox for a verification link, or request a new one.</span>
            <button id="resend-btn" class="btn btn-secondary btn-sm" onclick="resendVerification()">
                <span id="resend-text">Resend Email</span>
                <span id="resend-spinner" class="spinner" style="display:none;"></span>
            </button>
        </div>

        <!-- Header -->
        <div class="dash-header" id="overview">
            <div class="dash-title">Dashboard</div>
            <div class="dash-sub" id="dash-greeting">Loading workspace</div>
        </div>

        <!-- Stats row -->
        <div class="stats-row">
            <div class="stat-card">
                <div class="stat-card-label">Active Keys</div>
                <div class="stat-card-value" id="stat-keys"></div>
                <div class="stat-card-hint" id="stat-keys-hint">loading&hellip;</div>
            </div>
            <div class="stat-card">
                <div class="stat-card-label">Requests Used</div>
                <div class="stat-card-value" id="stat-usage"></div>
                <div class="stat-card-hint" id="stat-usage-hint">current period</div>
            </div>
            <div class="stat-card">
                <div class="stat-card-label">Current Plan</div>
                <div class="stat-card-value" id="stat-plan" style="font-size:1.1rem;margin-top:.2rem;"></div>
                <div class="stat-card-hint" id="stat-plan-hint"></div>
            </div>
        </div>

        <!-- Subscription -->
        <div class="dash-section" id="sub-section" style="display:none;">
            <div class="dash-section-head">
                <div>
                    <div class="dash-section-title">Subscription</div>
                    <div class="dash-section-sub">Your current billing plan</div>
                </div>
                <button class="btn btn-secondary btn-sm" onclick="openBillingPortal()">Manage Billing</button>
            </div>
            <div class="sub-card" id="sub-card"></div>
        </div>

        <!-- No subscription CTA -->
        <div class="dash-section" id="no-sub-section" style="display:none;">
            <div class="card card-lg" style="text-align:center;border-color:rgba(109,68,255,0.2);">
                <div style="font-size:2rem;margin-bottom:.75rem;">&#128272;</div>
                <div style="font-size:1rem;font-weight:700;color:#fff;margin-bottom:.5rem;">Activate a plan to start querying</div>
                <div style="font-size:.85rem;color:var(--text-2);margin-bottom:1.5rem;">The <strong style="color:#fff;">Free</strong> plan gives you 500 vehicle requests and 50 VIN decodes per month &mdash; no credit card required. Need more? <strong style="color:#fff;">Basic</strong> starts at $29/mo for 10K requests, batch VIN decode, and email support.</div>
                <div style="display:flex;gap:.75rem;justify-content:center;flex-wrap:wrap;">
                    <button class="btn btn-secondary" id="activate-free-btn" onclick="activateFreeFromDashboard()">
                        <span id="free-btn-text">&#10003; Activate Free Plan</span>
                        <span id="free-btn-spinner" class="spinner" style="display:none;"></span>
                    </button>
                    <a href="{{ route('pricing') }}" class="btn btn-primary">View Paid Plans &rarr;</a>
                </div>
                <div id="free-plan-msg" style="display:none;margin-top:1rem;"></div>
            </div>
        </div>

        <!-- Usage section -->
        <div class="dash-section" id="usage">
            <div class="dash-section-head">
                <div>
                    <div class="dash-section-title">Request Usage</div>
                    <div class="dash-section-sub">Current billing period</div>
                </div>
            </div>
            <div class="card card-lg">
                <div id="usage-content">
                    <div style="display:flex;align-items:center;justify-content:space-between;margin-bottom:.75rem;flex-wrap:wrap;gap:.5rem;">
                        <span style="font-size:.88rem;color:var(--text-2);">
                            <span id="usage-used" style="color:#fff;font-weight:700;font-family:'JetBrains Mono',monospace;"></span>
                            <span style="color:var(--text-3);"> / </span>
                            <span id="usage-limit" style="font-family:'JetBrains Mono',monospace;"></span>
                            <span style="color:var(--text-3);"> requests</span>
                        </span>
                        <span id="usage-pct" style="font-family:'JetBrains Mono',monospace;font-size:.82rem;color:var(--accent-2);"></span>
                    </div>
                    <div class="usage-bar-wrap">
                        <div class="usage-bar" id="usage-bar" style="width:0%;"></div>
                    </div>
                    <div style="display:flex;justify-content:space-between;margin-top:.5rem;flex-wrap:wrap;gap:.25rem;">
                        <span id="usage-period-start" style="font-size:.72rem;color:var(--text-3);font-family:'JetBrains Mono',monospace;"></span>
                        <span id="usage-period-end" style="font-size:.72rem;color:var(--text-3);font-family:'JetBrains Mono',monospace;"></span>
                    </div>
                    <div id="usage-remaining" style="margin-top:.75rem;font-size:.8rem;color:var(--text-3);"></div>
                    <div id="free-upgrade-nudge" style="display:none;"></div>
                </div>
                <div id="usage-empty" style="display:none;" class="empty-state">
                    <div class="empty-state-icon"></div>
                    No active subscription. <a href="{{ route('pricing') }}" style="color:var(--accent);text-decoration:none;">View plans </a>
                </div>
            </div>
        </div>

        <!-- API Keys section -->
        <div class="dash-section" id="keys">
            <div class="dash-section-head">
                <div>
                    <div class="dash-section-title">API Keys</div>
                    <div class="dash-section-sub">Pass as <code>X-API-Key</code> header or <code>Bearer</code> token</div>
                </div>
                <button class="btn btn-primary btn-sm" id="create-key-trigger" onclick="openCreateModal()">
                    + New Key
                </button>
            </div>
            <div class="card" style="padding:0;overflow:hidden;">
                <div id="keys-loading" style="padding:1.5rem;display:flex;flex-direction:column;gap:.6rem;">
                    <div class="skeleton" style="width:80%;"></div>
                    <div class="skeleton" style="width:60%;"></div>
                    <div class="skeleton" style="width:70%;"></div>
                </div>
                <div id="keys-empty" style="display:none;" class="empty-state">
                    <div class="empty-state-icon"></div>
                    No API keys yet.<br>
                    <button id="empty-create-btn" onclick="openCreateModal()" class="btn btn-primary btn-sm" style="margin-top:.75rem;">Create your first key</button>
                </div>
                <table class="keys-table" id="keys-table" style="display:none;">
                    <thead>
                        <tr>
                            <th>Name</th>
                            <th>Key prefix</th>
                            <th>Last used</th>
                            <th>Created</th>
                            <th>Status</th>
                            <th></th>
                        </tr>
                    </thead>
                    <tbody id="keys-tbody"></tbody>
                </table>
            </div>
        </div>

        <!-- Quick Start section -->
        <div class="dash-section" id="quickstart">
            <div class="dash-section-head">
                <div>
                    <div class="dash-section-title">Quick Start</div>
                    <div class="dash-section-sub">Make your first API request</div>
                </div>
            </div>
            <div class="card card-lg" style="display:flex;flex-direction:column;gap:1rem;">

                <div class="qs-block">
                    <div class="qs-label">1  Authenticate  pass your key in the header</div>
                    <div class="qs-code"><span class="kw">curl</span> -H <span class="str">"X-API-Key: vk_live_YOUR_KEY"</span> \<br>&nbsp;&nbsp;&nbsp;&nbsp; <span class="url">{{ config('app.url') }}/api/v1/vehicles</span></div>
                </div>

                <div class="qs-block">
                    <div class="qs-label">2  Filter by make or model</div>
                    <div class="qs-code"><span class="kw">curl</span> -H <span class="str">"X-API-Key: vk_live_YOUR_KEY"</span> \<br>&nbsp;&nbsp;&nbsp;&nbsp; <span class="url">/api/v1/vehicles?make=Toyota&amp;model=Corolla</span></div>
                </div>

                <div class="qs-block">
                    <div class="qs-label">3  Full-text search across all fields</div>
                    <div class="qs-code"><span class="kw">curl</span> -H <span class="str">"X-API-Key: vk_live_YOUR_KEY"</span> \<br>&nbsp;&nbsp;&nbsp;&nbsp; <span class="url">/api/v1/vehicles?q=1.6+petrol&amp;per_page=10</span></div>
                </div>

                <div class="qs-block">
                    <div class="qs-label">4  Get a single vehicle with full specs</div>
                    <div class="qs-code"><span class="kw">curl</span> -H <span class="str">"X-API-Key: vk_live_YOUR_KEY"</span> \<br>&nbsp;&nbsp;&nbsp;&nbsp; <span class="url">/api/v1/vehicles/4821</span></div>
                </div>

                <div style="display:flex;gap:.75rem;flex-wrap:wrap;">
                    <a href="/docs" target="_blank" class="btn btn-outline btn-sm">Open Swagger Docs </a>
                </div>
            </div>
        </div>

    </main>
</div>

<!-- Settings Drawer -->
<div class="settings-overlay" id="settings-modal" onclick="handleSettingsOverlayClick(event)">
    <div class="settings-drawer">
        <div class="settings-drawer-header">
            <div class="settings-drawer-title">&#9881; Account Settings</div>
            <button class="settings-drawer-close" onclick="closeSettingsModal()" title="Close">&#10005;</button>
        </div>
        <div class="settings-tabs">
            <button class="settings-tab active" id="tab-btn-profile" onclick="switchSettingsTab('profile')">Profile</button>
            <button class="settings-tab" id="tab-btn-password" onclick="switchSettingsTab('password')">Password</button>
        </div>
        <div class="settings-body">

            <!-- Profile tab -->
            <div class="settings-panel active" id="tab-profile">
                <div class="settings-block-title">Profile Information</div>

                <!-- Email verification status -->
                <div id="drawer-verify-notice" style="display:none;margin-bottom:1.25rem;">
                    <div class="alert alert-info" style="gap:.6rem;">
                        <span>&#9888;</span>
                        <span style="flex:1;">
                            Email not verified.
                            <button id="drawer-resend-btn" onclick="resendVerification()" style="background:none;border:none;color:#a78bfa;cursor:pointer;font-size:inherit;font-family:inherit;text-decoration:underline;padding:0;margin-left:.25rem;">Resend link</button>
                        </span>
                    </div>
                </div>

                <div id="profile-msg" class="settings-msg" style="display:none;margin-bottom:.75rem;"></div>

                <div class="form-group" style="margin-bottom:1rem;">
                    <label class="form-label" for="profile-name">Full name</label>
                    <input class="form-input" type="text" id="profile-name" placeholder="Your name" autocomplete="name">
                </div>
                <div class="form-group" style="margin-bottom:.5rem;">
                    <label class="form-label" for="profile-email">Email address</label>
                    <input class="form-input" type="email" id="profile-email" placeholder="you@example.com" autocomplete="email">
                </div>
                <div style="font-size:.75rem;color:var(--text-3);margin-bottom:1.25rem;">Changing your email will require re-verification.</div>
                <div class="settings-save-row">
                    <button class="btn btn-primary btn-sm" onclick="saveProfile()">
                        <span id="profile-btn-text">Save Changes</span>
                        <span id="profile-spinner" class="spinner" style="display:none;"></span>
                    </button>
                </div>
            </div>

            <!-- Password tab -->
            <div class="settings-panel" id="tab-password">
                <div class="settings-block-title">Change Password</div>
                <div id="password-msg" class="settings-msg" style="display:none;margin-bottom:.75rem;"></div>

                <div class="form-group" style="margin-bottom:1rem;">
                    <label class="form-label" for="current-password">Current password</label>
                    <input class="form-input" type="password" id="current-password" placeholder="Enter your current password" autocomplete="current-password">
                </div>
                <div class="form-group" style="margin-bottom:1rem;">
                    <label class="form-label" for="new-password">New password</label>
                    <input class="form-input" type="password" id="new-password" placeholder="Min 8 characters" autocomplete="new-password">
                </div>
                <div class="form-group" style="margin-bottom:.5rem;">
                    <label class="form-label" for="confirm-password">Confirm new password</label>
                    <input class="form-input" type="password" id="confirm-password" placeholder="Repeat new password" autocomplete="new-password">
                </div>
                <div style="font-size:.75rem;color:var(--text-3);margin-bottom:1.25rem;">Forgot your password? <a href="/forgot-password" style="color:var(--accent);text-decoration:none;">Reset via email &rarr;</a></div>
                <div class="settings-save-row">
                    <button class="btn btn-secondary btn-sm" onclick="changePassword()">
                        <span id="pwd-btn-text">Update Password</span>
                        <span id="pwd-spinner" class="spinner" style="display:none;"></span>
                    </button>
                </div>
            </div>

        </div>
    </div>
</div>

<!-- Create Key Modal -->
<div class="modal-overlay" id="create-modal">
    <div class="modal-box">
        <button class="modal-close" onclick="closeCreateModal()"></button>
        <div class="modal-title">New API Key</div>
        <div class="modal-sub">Give your key a label to identify it later. The key value is shown only once.</div>

        <div id="new-key-reveal" style="display:none;" class="key-reveal">
            <div class="key-reveal-label">Your new API key  copy it now</div>
            <div class="key-reveal-value" id="new-key-value"></div>
            <div class="key-reveal-warn"> This key will not be shown again after you close this dialog.</div>
        </div>

        <div id="create-form-wrap">
            <div id="create-alert" class="alert alert-error" style="display:none;margin-bottom:1rem;"></div>
            <div class="form-group" style="margin-bottom:1.25rem;">
                <label class="form-label" for="key-name">Key Label <span style="color:var(--text-3);font-weight:400;">(optional)</span></label>
                <input class="form-input" type="text" id="key-name" placeholder="e.g. Production server" maxlength="80" autocomplete="off">
            </div>
            <div style="display:flex;gap:.75rem;justify-content:flex-end;">
                <button class="btn btn-secondary" onclick="closeCreateModal()">Cancel</button>
                <button class="btn btn-primary" id="create-key-btn" onclick="createKey()">
                    <span id="ck-text">Create Key</span>
                    <span id="ck-spinner" class="spinner" style="display:none;"></span>
                </button>
            </div>
        </div>

        <div id="close-after-copy" style="display:none;">
            <div style="display:flex;gap:.5rem;justify-content:flex-end;flex-wrap:wrap;">
                <button class="btn btn-secondary btn-sm" id="copy-btn" onclick="copyKey()"> Copy key</button>
                <button class="btn btn-primary btn-sm" onclick="closeCreateModal()">Done  I've copied it</button>
            </div>
        </div>
    </div>
</div>

@endsection

@section('scripts')
<script>
const CSRF = document.querySelector('meta[name="csrf-token"]').content;
let keysData = [];
let newKeyPlain = '';
let userEmailVerified = false;

async function api(url, opts = {}) {
    return fetch(url, {
        ...opts,
        headers: { 'Content-Type':'application/json', 'Accept':'application/json', 'X-CSRF-TOKEN':CSRF, ...(opts.headers||{}) },
        credentials: 'same-origin',
    });
}

async function loadUser() {
    const res = await api('/api/v1/user');
    if (res.status === 401) { window.location.href = '/login'; return; }
    const u = await res.json();
    document.getElementById('sidebar-name').textContent = u.name;
    document.getElementById('sidebar-email').textContent = u.email;
    document.getElementById('nav-user').textContent = u.name;
    const hour = new Date().getHours();
    const greet = hour < 12 ? 'Good morning' : hour < 18 ? 'Good afternoon' : 'Good evening';
    document.getElementById('dash-greeting').textContent = `${greet}, ${u.name.split(' ')[0]} \u2014 here's your workspace.`;
    loadProfile(u.name, u.email, u.email_verified_at);
    // Show/hide email verification banner
    const verifyBanner = document.getElementById('verify-banner');
    userEmailVerified = !!u.email_verified_at;
    if (!u.email_verified_at) {
        verifyBanner.style.display = 'flex';
    } else {
        verifyBanner.style.display = 'none';
    }
    return u;
}

// ── Settings Drawer ───────────────────────────────────────────────────────

function openSettingsModal() {
    document.getElementById('settings-modal').classList.add('open');
    document.body.style.overflow = 'hidden';
    // Reset to profile tab
    switchSettingsTab('profile');
}
function closeSettingsModal() {
    document.getElementById('settings-modal').classList.remove('open');
    document.body.style.overflow = '';
}
function handleSettingsOverlayClick(e) {
    if (e.target === document.getElementById('settings-modal')) closeSettingsModal();
}
function switchSettingsTab(tab) {
    ['profile', 'password'].forEach(t => {
        document.getElementById('tab-' + t).classList.toggle('active', t === tab);
        document.getElementById('tab-btn-' + t).classList.toggle('active', t === tab);
    });
}
document.addEventListener('keydown', e => {
    if (e.key === 'Escape' && document.getElementById('settings-modal').classList.contains('open')) closeSettingsModal();
});

async function loadKeys() {
    const res = await api('/api/v1/keys');
    keysData = res.ok ? await res.json() : [];
    document.getElementById('keys-loading').style.display = 'none';
    const active = keysData.filter(k => !k.revoked_at);
    document.getElementById('stat-keys').textContent = active.length;
    const trigger = document.getElementById('create-key-trigger');
    if (active.length >= 5) {
        trigger.disabled = true;
        trigger.title = 'Maximum of 5 active keys reached';
    }
    renderKeys();
}

function renderKeys() {
    const tbody = document.getElementById('keys-tbody');
    tbody.innerHTML = '';
    if (!keysData.length) {
        document.getElementById('keys-empty').style.display = 'block';
        document.getElementById('keys-table').style.display = 'none';
        return;
    }
    document.getElementById('keys-empty').style.display = 'none';
    document.getElementById('keys-table').style.display = 'table';
    keysData.forEach(k => {
        const revoked = !!k.revoked_at;
        const tr = document.createElement('tr');
        if (revoked) tr.className = 'key-row-revoked';
        tr.innerHTML = `
            <td>${esc(k.name || 'Unnamed key')}</td>
            <td><span class="key-prefix">${esc(k.prefix)}</span></td>
            <td style="color:var(--text-3);font-size:.78rem;font-family:'JetBrains Mono',monospace;">${k.last_used_at ? timeAgo(k.last_used_at) : 'Never'}</td>
            <td style="color:var(--text-3);font-size:.78rem;font-family:'JetBrains Mono',monospace;">${fmtDate(k.created_at)}</td>
            <td>${revoked
                ? '<span class="badge badge-red badge-dot">Revoked</span>'
                : '<span class="badge badge-green badge-dot">Active</span>'}</td>
            <td style="text-align:right;">${!revoked
                ? `<button class="btn btn-danger btn-sm" onclick="revokeKey(${k.id}, this)">Revoke</button>`
                : ''}</td>`;
        tbody.appendChild(tr);
    });
}

async function revokeKey(id, btn) {
    if (!confirm('Revoke this API key? Requests using it will immediately fail.')) return;
    btn.disabled = true; btn.textContent = '...';
    const res = await api(`/api/v1/keys/${id}`, { method: 'DELETE' });
    if (res.ok) { await loadKeys(); }
    else { btn.disabled = false; btn.textContent = 'Revoke'; alert('Failed to revoke key.'); }
}

async function loadUsage() {
    const res = await api('/api/v1/usage');
    if (!res.ok) {
        document.getElementById('usage-content').style.display = 'none';
        document.getElementById('usage-empty').style.display = 'block';
        document.getElementById('stat-plan').textContent = '\u2014';
        document.getElementById('stat-plan-hint').textContent = 'No plan selected';
        document.getElementById('stat-usage').textContent = '0';
        document.getElementById('no-sub-section').style.display = 'block';
        // Disable + New Key button — keys are useless without a plan
        const createBtn = document.getElementById('create-key-trigger');
        if (createBtn) {
            createBtn.disabled = true;
            createBtn.title = 'Activate a plan first before creating API keys';
        }
        // Redirect the in-body empty-state button to pricing instead of opening the create modal
        const emptyCreateBtn = document.getElementById('empty-create-btn');
        if (emptyCreateBtn) {
            emptyCreateBtn.textContent = 'Activate a plan \u2192';
            emptyCreateBtn.className = 'btn btn-secondary btn-sm';
            emptyCreateBtn.setAttribute('style', 'margin-top:.75rem;');
            emptyCreateBtn.onclick = function () { window.location.href = '{{ route("pricing") }}'; };
        }
        document.getElementById('stat-keys-hint').textContent = 'activate a plan first';
        return false; // signal: no active subscription found
    }
    const d = await res.json();
    const used = d.requests_used ?? 0;
    const isUnlim = d.requests_limit === 'unlimited';
    const limit = isUnlim ? null : Number(d.requests_limit);
    const pct = limit ? Math.min(100, Math.round(used / limit * 100)) : 0;
    const pctLabel = (pct === 0 && used > 0) ? '<1%' : `${pct}%`;

    document.getElementById('stat-usage').textContent = fmtNum(used);
    document.getElementById('stat-usage-hint').textContent = limit ? `of ${fmtNum(limit)} limit (${pctLabel})` : 'unlimited';

    const status = d.sub_status ?? 'active';
    document.getElementById('stat-plan').innerHTML =
        `<span class="plan-badge ${esc(status)}">${esc(d.plan)}</span>`;
    const planHintEl = document.getElementById('stat-plan-hint');
    if (d.plan && d.plan.toLowerCase() === 'free') {
        planHintEl.innerHTML = 'active &middot; <a href="/pricing" style="color:var(--accent-2);text-decoration:none;font-weight:600;">Upgrade &rarr;</a>';
    } else {
        planHintEl.textContent = status.replace(/_/g,' ');
    }

    document.getElementById('usage-used').textContent = fmtNum(used);
    document.getElementById('usage-limit').textContent = isUnlim ? '\u221e' : fmtNum(limit);
    document.getElementById('usage-pct').textContent = isUnlim ? '' : pctLabel;
    const bar = document.getElementById('usage-bar');
    bar.style.width = (limit ? pct : 15) + '%';
    if (pct > 80) bar.classList.add('warn');

    if (d.period_start) document.getElementById('usage-period-start').textContent = 'Start: ' + fmtDate(d.period_start);
    if (d.period_end)   document.getElementById('usage-period-end').textContent   = 'End: '   + fmtDate(d.period_end);

    const remaining = d.requests_remaining;
    if (remaining !== 'unlimited') {
        document.getElementById('usage-remaining').textContent =
            `${fmtNum(remaining)} request${remaining === 1 ? '' : 's'} remaining this period.`;
    }

    // Upgrade nudge for free-plan users
    const nudge = document.getElementById('free-upgrade-nudge');
    if (nudge) {
        if (d.plan && d.plan.toLowerCase() === 'free') {
            nudge.innerHTML = `<span style="font-size:.85rem;color:var(--text-2);"><strong style="color:#fff;">Free plan</strong> — 500 requests & 50 VIN decodes/month. Need more?</span>`
                + `<a href="/pricing" style="display:inline-block;padding:.4rem .9rem;background:var(--accent);color:#fff;text-decoration:none;border-radius:6px;font-size:.82rem;font-weight:600;white-space:nowrap;">Upgrade &rarr;</a>`;
            nudge.style.cssText = 'display:flex;align-items:center;justify-content:space-between;gap:.75rem;flex-wrap:wrap;margin-top:1rem;padding:.85rem 1rem;background:rgba(109,68,255,0.08);border:1px solid rgba(109,68,255,0.2);border-radius:8px;';
        } else {
            nudge.style.display = 'none';
        }
    }

    document.getElementById('sub-section').style.display = 'block';

    document.getElementById('sub-card').innerHTML = `
        <div class="sub-card-header">
            <div class="sub-plan-name">${esc(d.plan)} Plan</div>
            <span class="badge ${statusBadgeClass(status)} badge-dot">${esc(status.replace(/_/g,' '))}</span>
        </div>
        <div class="sub-meta">
            <div class="sub-meta-item">
                <div class="sub-meta-label">Period start</div>
                <div class="sub-meta-value">${d.period_start ? fmtDate(d.period_start) : '\u2014'}</div>
            </div>
            <div class="sub-meta-item">
                <div class="sub-meta-label">Period end</div>
                <div class="sub-meta-value">${d.period_end ? fmtDate(d.period_end) : '\u2014'}</div>
            </div>
            <div class="sub-meta-item">
                <div class="sub-meta-label">Requests remaining</div>
                <div class="sub-meta-value">${isUnlim ? '\u221e' : fmtNum(remaining)}</div>
            </div>
        </div>`;

    if (d.cancel_at_period_end) {
        document.getElementById('cancel-banner').style.display = 'flex';
    }
    return true; // signal: subscription found and rendered
}

/**
 * If no local subscription found, attempt to pull the current active
 * subscription from Stripe and sync it to our DB. This recovers sessions
 * where the checkout completed on Stripe but the success_url redirect
 * failed to return the user to our app (e.g. when success_url was a
 * relative path). Runs at most once per dashboard page load.
 */
async function tryStripeSync() {
    try {
        const res = await api('/api/v1/billing/sync', { method: 'POST' });
        if (!res.ok) return false;
        const data = await res.json();
        return data.synced === true;
    } catch (_) { return false; }
}

function statusBadgeClass(status) {
    if (status === 'active')   return 'badge-green';
    if (status === 'trialing') return 'badge-purple';
    if (status === 'past_due') return 'badge-gray';
    return 'badge-red';
}

function openCreateModal() {
    if (!userEmailVerified) {
        const banner = document.getElementById('verify-banner');
        banner.style.display = 'flex';
        banner.scrollIntoView({ behavior: 'smooth', block: 'center' });
        banner.style.outline = '2px solid rgba(109,68,255,0.7)';
        setTimeout(() => { banner.style.outline = ''; }, 2000);
        return;
    }
    document.getElementById('create-form-wrap').style.display = 'block';
    document.getElementById('close-after-copy').style.display = 'none';
    document.getElementById('new-key-reveal').style.display = 'none';
    document.getElementById('create-alert').style.display = 'none';
    document.getElementById('key-name').value = '';
    newKeyPlain = '';
    document.getElementById('create-modal').classList.add('open');
    setTimeout(() => document.getElementById('key-name').focus(), 100);
}
function closeCreateModal() {
    document.getElementById('create-modal').classList.remove('open');
    if (newKeyPlain) { loadKeys(); newKeyPlain = ''; }
}

async function createKey() {
    const btn = document.getElementById('create-key-btn');
    const alertBox = document.getElementById('create-alert');
    alertBox.style.display = 'none';
    btn.disabled = true;
    document.getElementById('ck-text').style.display = 'none';
    document.getElementById('ck-spinner').style.display = 'inline-block';
    try {
        const name = document.getElementById('key-name').value.trim() || 'My Key';
        const res = await api('/api/v1/keys', { method:'POST', body: JSON.stringify({ name }) });
        const json = await res.json();
        if (res.ok || res.status === 201) {
            newKeyPlain = json.key;
            document.getElementById('new-key-value').textContent = newKeyPlain;
            document.getElementById('new-key-reveal').style.display = 'block';
            document.getElementById('create-form-wrap').style.display = 'none';
            document.getElementById('close-after-copy').style.display = 'block';
        } else {
            alertBox.textContent = json.message || 'Failed to create key.';
            alertBox.style.display = 'flex';
        }
    } catch {
        alertBox.textContent = 'Network error. Please try again.';
        alertBox.style.display = 'flex';
    } finally {
        btn.disabled = false;
        document.getElementById('ck-text').style.display = 'inline';
        document.getElementById('ck-spinner').style.display = 'none';
    }
}

function copyKey() {
    const btn = document.getElementById('copy-btn');
    navigator.clipboard.writeText(newKeyPlain).then(() => {
        btn.textContent = ' Copied!';
        setTimeout(() => btn.textContent = ' Copy key', 2000);
    }).catch(() => {
        const ta = document.createElement('textarea');
        ta.value = newKeyPlain;
        document.body.appendChild(ta);
        ta.select(); document.execCommand('copy');
        document.body.removeChild(ta);
        btn.textContent = ' Copied!';
        setTimeout(() => btn.textContent = ' Copy key', 2000);
    });
}

async function openBillingPortal() {
    const res = await api('/api/v1/billing/portal', { method:'POST' });
    if (res.ok) {
        const d = await res.json();
        window.location.href = d.portal_url;
    } else {
        const json = await res.json().catch(() => ({}));
        alert(json.message || 'No billing account. Subscribe to a plan first.');
    }
}

async function activateFreeFromDashboard() {
    const btn     = document.getElementById('activate-free-btn');
    const btnText = document.getElementById('free-btn-text');
    const spinner = document.getElementById('free-btn-spinner');
    const msgEl   = document.getElementById('free-plan-msg');
    btn.disabled = true;
    btnText.style.display = 'none';
    spinner.style.display = 'inline-block';

    try {
        const res  = await api('/api/v1/subscription/activate-free', { method: 'POST', body: JSON.stringify({}) });
        const json = await res.json().catch(() => ({}));

        if (res.ok || res.status === 201) {
            msgEl.style.cssText = 'display:block;color:#34d399;font-size:.85rem;';
            msgEl.textContent = json.message || 'Free plan activated! Reloading…';
            setTimeout(() => window.location.reload(), 1500);
        } else {
            msgEl.style.cssText = 'display:block;color:#f87171;font-size:.85rem;';
            msgEl.textContent = json.message || 'Could not activate free plan.';
            btn.disabled = false;
        }
    } catch {
        msgEl.style.cssText = 'display:block;color:#f87171;font-size:.85rem;';
        msgEl.textContent = 'Network error. Please try again.';
        btn.disabled = false;
    } finally {
        btnText.style.display = '';
        spinner.style.display = 'none';
    }
}

// ── Profile / Account settings ────────────────────────────────────────────

function loadProfile(name, email, verifiedAt) {
    const nameEl  = document.getElementById('profile-name');
    const emailEl = document.getElementById('profile-email');
    if (nameEl)  nameEl.value  = name  || '';
    if (emailEl) emailEl.value = email || '';
    // Show/hide verification notice inside drawer
    const notice = document.getElementById('drawer-verify-notice');
    if (notice) notice.style.display = !verifiedAt ? 'block' : 'none';
}

async function saveProfile() {
    const name    = document.getElementById('profile-name').value.trim();
    const email   = document.getElementById('profile-email').value.trim();
    const msgEl   = document.getElementById('profile-msg');
    const btnText = document.getElementById('profile-btn-text');
    const spinner = document.getElementById('profile-spinner');

    if (!name && !email) return;

    btnText.style.display = 'none'; spinner.style.display = 'inline-block';
    msgEl.style.display = 'none';

    const res  = await api('/api/v1/user/profile', { method: 'PATCH', body: JSON.stringify({ name, email }) });
    const json = await res.json().catch(() => ({}));

    btnText.style.display = ''; spinner.style.display = 'none';

    if (res.ok) {
        msgEl.className = 'settings-msg ok';
        msgEl.textContent = json.message || 'Saved.';
        msgEl.style.display = 'block';
        if (json.user?.name)  {
            document.getElementById('sidebar-name').textContent = json.user.name;
            document.getElementById('nav-user').textContent = json.user.name;
        }
        if (json.user?.email) {
            document.getElementById('sidebar-email').textContent = json.user.email;
        }
        // Show/hide verification notices based on actual verified state from server
        const isVerified = !!json.user?.email_verified_at;
        userEmailVerified = isVerified;
        const notice = document.getElementById('drawer-verify-notice');
        if (notice) notice.style.display = isVerified ? 'none' : 'block';
        document.getElementById('verify-banner').style.display = isVerified ? 'none' : 'flex';
        setTimeout(() => { msgEl.style.display = 'none'; }, 4000);
    } else {
        msgEl.className = 'settings-msg err';
        const firstErr = json.errors ? Object.values(json.errors)[0]?.[0] : null;
        msgEl.textContent = firstErr || json.message || 'Could not save changes.';
        msgEl.style.display = 'block';
    }
}

async function changePassword() {
    const current = document.getElementById('current-password').value;
    const newPwd  = document.getElementById('new-password').value;
    const confirm = document.getElementById('confirm-password').value;
    const msgEl   = document.getElementById('password-msg');
    const btnText = document.getElementById('pwd-btn-text');
    const spinner = document.getElementById('pwd-spinner');

    msgEl.style.display = 'none';

    if (!current || !newPwd || !confirm) {
        msgEl.className = 'settings-msg err';
        msgEl.textContent = 'Please fill in all password fields.';
        msgEl.style.display = 'block';
        return;
    }

    if (newPwd !== confirm) {
        msgEl.className = 'settings-msg err';
        msgEl.textContent = 'New passwords do not match.';
        msgEl.style.display = 'block';
        return;
    }

    btnText.style.display = 'none'; spinner.style.display = 'inline-block';

    const res  = await api('/api/v1/user/profile', {
        method: 'PATCH',
        body: JSON.stringify({ current_password: current, password: newPwd, password_confirmation: confirm }),
    });
    const json = await res.json().catch(() => ({}));

    btnText.style.display = ''; spinner.style.display = 'none';

    if (res.ok) {
        msgEl.className = 'settings-msg ok';
        msgEl.textContent = 'Password updated successfully.';
        msgEl.style.display = 'block';
        document.getElementById('current-password').value = '';
        document.getElementById('new-password').value = '';
        document.getElementById('confirm-password').value = '';
        setTimeout(() => { msgEl.style.display = 'none'; }, 4000);
    } else {
        msgEl.className = 'settings-msg err';
        const firstErr = json.errors ? Object.values(json.errors)[0]?.[0] : null;
        msgEl.textContent = firstErr || json.message || 'Could not update password.';
        msgEl.style.display = 'block';
    }
}

async function resendVerification() {
    const btn      = document.getElementById('resend-btn');
    const btnText  = document.getElementById('resend-text');
    const spinner  = document.getElementById('resend-spinner');
    const drawerBtn = document.getElementById('drawer-resend-btn');
    if (btn) { btn.disabled = true; btnText.style.display = 'none'; spinner.style.display = 'inline-block'; }
    if (drawerBtn) { drawerBtn.textContent = 'Sending…'; drawerBtn.disabled = true; }
    try {
        const res = await api('/email/verification-notification', { method: 'POST' });
        const json = await res.json().catch(() => ({}));
        const ok = res.ok || res.status === 202;
        const msg = ok ? '&#10003; Verification email sent! Check your inbox.' : (json.message || 'Failed to send. Try again.');
        const banner = document.getElementById('verify-banner');
        if (banner) {
            banner.innerHTML = `<span style="font-size:1.1rem;">${ok ? '&#10003;' : '&#9888;'}</span><span class="verify-banner-text">${msg}</span>`;
            if (ok) banner.style.borderLeftColor = '#34d399';
        }
        if (drawerBtn) { drawerBtn.textContent = ok ? '\u2713 Sent' : 'Resend link'; drawerBtn.disabled = false; }
    } catch {
        if (drawerBtn) { drawerBtn.textContent = 'Resend link'; drawerBtn.disabled = false; }
    } finally {
        if (btn) { btn.disabled = false; btnText.style.display = ''; spinner.style.display = 'none'; }
    }
}

function logout() {
    document.getElementById('logout-form').submit();
}

function esc(s) { const e=document.createElement('span'); e.textContent=String(s??''); return e.innerHTML; }
function fmtNum(n) { return Number(n).toLocaleString(); }
function fmtDate(s) { return new Date(s).toLocaleDateString('en-GB', {day:'2-digit',month:'short',year:'numeric'}); }
function timeAgo(s) {
    const d = Math.floor((Date.now() - new Date(s)) / 1000);
    if (d < 60) return `${d}s ago`;
    if (d < 3600) return `${Math.floor(d/60)}m ago`;
    if (d < 86400) return `${Math.floor(d/3600)}h ago`;
    return `${Math.floor(d/86400)}d ago`;
}

document.getElementById('create-modal').addEventListener('click', e => {
    if (e.target === document.getElementById('create-modal')) closeCreateModal();
});
document.getElementById('key-name').addEventListener('keydown', e => {
    if (e.key === 'Enter') createKey();
});

(async () => {
    // -- Handle post-checkout redirect --------------------------------------
    const urlParams = new URLSearchParams(window.location.search);
    const isCheckoutSuccess = urlParams.get('checkout') === 'success';
    const sessionId = urlParams.get('session_id');

    // -- Handle post-email-verification redirect ----------------------------
    if (urlParams.get('verified') === '1') {
        window.history.replaceState({}, '', '/dashboard');
        // Reload user data so email_verified_at is fresh
        await loadUser();
        // Show a green success message in the verify banner slot
        const banner = document.getElementById('verify-banner');
        banner.className = 'verify-banner';
        banner.style.background = 'rgba(0,212,170,0.08)';
        banner.style.borderColor = 'rgba(0,212,170,0.3)';
        banner.style.color = '#34d399';
        banner.style.display = 'flex';
        banner.innerHTML = `<span style="font-size:1.1rem;">&#10003;</span>`
            + `<span class="verify-banner-text"><strong>Email verified successfully.</strong> Your account is now fully active.</span>`;
        setTimeout(() => { banner.style.display = 'none'; }, 7000);
    }

    if (isCheckoutSuccess) {
        // Clean URL without reloading
        window.history.replaceState({}, '', '/dashboard');

        const banner  = document.getElementById('checkout-banner');
        const msg     = document.getElementById('checkout-banner-msg');
        const spinner = document.getElementById('checkout-spinner');
        banner.style.cssText = 'display:flex;background:rgba(0,212,170,0.08);border:1px solid rgba(0,212,170,0.2);border-left:3px solid #00d4aa;color:#34d399;padding:.75rem 1rem;font-size:.83rem;align-items:center;gap:.6rem;margin-bottom:1.5rem;';
        spinner.style.display = 'inline-block';

        await loadUser();
        await loadKeys();

        const activate = async () => {
            // Step 1: call /api/checkout/verify to sync subscription immediately (no webhook needed)
            if (sessionId) {
                try {
                    const vRes = await api('/api/v1/checkout/verify', {
                        method: 'POST',
                        body: JSON.stringify({ session_id: sessionId }),
                    });
                    if (vRes.ok) {
                        const vData = await vRes.json();
                        if (vData.activated) {
                            await loadUsage();
                            spinner.style.display = 'none';
                            msg.textContent = `Subscription activated! Welcome to the ${vData.plan} plan.`;
                            setTimeout(() => { banner.style.display = 'none'; }, 6000);
                            return;
                        }
                    }
                } catch (_) {}
            }

            // Step 2: fallback -- poll /api/usage until webhook delivers (up to 30s)
            let attempts = 0;
            const maxAttempts = 10;
            const poll = async () => {
                const res = await api('/api/v1/usage');
                if (res.ok) {
                    await loadUsage();
                    spinner.style.display = 'none';
                    msg.textContent = 'Subscription activated! Welcome to your plan.';
                    setTimeout(() => { banner.style.display = 'none'; }, 6000);
                } else if (++attempts < maxAttempts) {
                    msg.textContent = `Payment confirmed! Activating your subscription\u2026 (${attempts * 3}s)`;
                    setTimeout(poll, 3000);
                } else {
                    spinner.style.display = 'none';
                    banner.style.cssText = 'display:flex;background:rgba(245,158,11,0.08);border:1px solid rgba(245,158,11,0.2);border-left:3px solid #f59e0b;color:#fbbf24;padding:.75rem 1rem;font-size:.83rem;align-items:center;gap:.6rem;margin-bottom:1.5rem;';
                    msg.textContent = 'Payment confirmed. If your subscription is not visible, refresh the page in a moment.';
                    await loadUsage();
                }
            };
            setTimeout(poll, 3000);
        };

        activate();
    } else {
        const u = await loadUser();
        const planCode = u?.subscription?.plan_code ?? null;

        // Fetch plans catalogue in parallel alongside keys + usage (public endpoint, no extra auth)
        const plansPromise = planCode
            ? fetch('/api/v1/plans', { headers: { 'Accept': 'application/json' } })
                .then(r => r.ok ? r.json() : null).catch(() => null)
            : Promise.resolve(null);

        const results  = await Promise.all([loadKeys(), loadUsage(), plansPromise]);
        const hasSub   = results[1]; // loadUsage returns true if subscription found
        const allPlans = results[2];

        // Set "of X max" active-keys hint using plans data fetched in parallel above
        if (planCode && allPlans) {
            const myPlan = allPlans.find(p => p.code === planCode);
            if (myPlan) document.getElementById('stat-keys-hint').textContent = `of ${myPlan.max_api_keys} max`;
        }

        // Recovery: if no local subscription, check Stripe for an active subscription
        // that may have been created but never synced (e.g. after a failed redirect).
        // Gated to once per browser session to avoid a Stripe API call on every page load.
        if (!hasSub && !sessionStorage.getItem('_stripe_sync_done')) {
            sessionStorage.setItem('_stripe_sync_done', '1');
            const synced = await tryStripeSync();
            if (synced) {
                // Subscription restored from Stripe — re-render the UI
                document.getElementById('no-sub-section').style.display = 'none';
                document.getElementById('usage-content').style.display = 'block';
                document.getElementById('usage-empty').style.display = 'none';
                await loadUsage();
            }
        }
    }
})();
</script>
@endsection

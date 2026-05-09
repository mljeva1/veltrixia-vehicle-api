@extends('layouts.app')

@section('title', 'API Reference — Veltrixia')
@section('meta_description', 'Interactive API reference for the Veltrixia Vehicle Data API. Browse endpoints, try live requests, and explore response schemas directly in your browser.')

@section('head')
<style>
    body {
        background-image:
            linear-gradient(rgba(255,255,255,0.012) 1px, transparent 1px),
            linear-gradient(90deg, rgba(255,255,255,0.012) 1px, transparent 1px);
        background-size: 40px 40px;
    }

    /* ── Docs page layout ───────────────────────────────────────────────────── */
    .docs-header {
        background: linear-gradient(180deg, rgba(109,68,255,0.06) 0%, transparent 100%);
        border-bottom: 1px solid var(--border);
        padding: 2.5rem 2rem 2rem;
        display: flex;
        align-items: flex-end;
        justify-content: space-between;
        flex-wrap: wrap;
        gap: 1rem;
    }
    .docs-header-left {}
    .docs-badge {
        display: inline-flex;
        align-items: center;
        gap: 0.4rem;
        background: rgba(109,68,255,0.12);
        border: 1px solid rgba(109,68,255,0.25);
        border-radius: 20px;
        padding: 0.2rem 0.75rem;
        font-size: 0.72rem;
        font-family: 'JetBrains Mono', monospace;
        color: #a78bfa;
        letter-spacing: 0.08em;
        text-transform: uppercase;
        margin-bottom: 0.75rem;
    }
    .docs-badge::before {
        content: '';
        width: 6px; height: 6px;
        border-radius: 50%;
        background: #a78bfa;
        box-shadow: 0 0 6px #a78bfa;
    }
    .docs-title {
        font-size: 2rem;
        font-weight: 900;
        letter-spacing: -0.04em;
        color: #fff;
        line-height: 1.1;
    }
    .docs-title span { color: #a78bfa; }
    .docs-sub {
        margin-top: 0.5rem;
        font-size: 0.88rem;
        color: var(--text-2);
        max-width: 480px;
        line-height: 1.6;
    }
    .docs-header-actions {
        display: flex;
        align-items: center;
        gap: 0.75rem;
        flex-shrink: 0;
    }
    .docs-spec-pill {
        display: inline-flex;
        align-items: center;
        gap: 0.5rem;
        background: rgba(255,255,255,0.04);
        border: 1px solid var(--border);
        border-radius: 8px;
        padding: 0.45rem 0.9rem;
        font-size: 0.78rem;
        font-family: 'JetBrains Mono', monospace;
        color: var(--text-2);
        text-decoration: none;
        transition: border-color .15s, color .15s;
    }
    .docs-spec-pill:hover { border-color: var(--border-2); color: var(--text); }
    .docs-spec-pill svg { flex-shrink: 0; }

    /* ── Swagger container ──────────────────────────────────────────────────── */
    #swagger-wrapper {
        padding: 2rem;
        max-width: 1360px;
        margin: 0 auto;
    }

    /* ── Swagger UI dark-mode overrides ─────────────────────────────────────── */
    .swagger-ui { color: #e2e8f0 !important; font-family: 'Inter', sans-serif !important; }

    /* top bar */
    .swagger-ui .topbar { display: none !important; }

    /* backgrounds */
    .swagger-ui .wrapper,
    .swagger-ui .information-container { background: transparent !important; padding: 0 !important; }
    .swagger-ui .scheme-container {
        background: #0d1320 !important;
        border: 1px solid rgba(255,255,255,0.07) !important;
        border-radius: 12px !important;
        box-shadow: none !important;
        padding: 1rem 1.5rem !important;
        margin-bottom: 1.5rem !important;
    }

    /* info block */
    .swagger-ui .info { margin: 0 0 2rem !important; }
    .swagger-ui .info .title { color: #fff !important; font-weight: 800 !important; font-size: 1.6rem !important; }
    .swagger-ui .info .description { color: #8b98b1 !important; font-size: 0.87rem !important; }
    .swagger-ui .info a { color: #a78bfa !important; }
    .swagger-ui .info .base-url { color: var(--text-2, #8b98b1) !important; font-family: 'JetBrains Mono', monospace !important; }

    /* tags / operation groups */
    .swagger-ui .opblock-tag {
        border-bottom: 1px solid rgba(255,255,255,0.07) !important;
        color: #e2e8f0 !important;
        font-size: 1rem !important;
        font-weight: 700 !important;
    }
    .swagger-ui .opblock-tag:hover { background: rgba(255,255,255,0.02) !important; }
    .swagger-ui .opblock-tag small { color: #8b98b1 !important; font-weight: 400 !important; }
    .swagger-ui section.models { border: 1px solid rgba(255,255,255,0.07) !important; border-radius: 12px !important; }
    .swagger-ui section.models h4 { color: #e2e8f0 !important; }

    /* operation blocks */
    .swagger-ui .opblock {
        border-radius: 10px !important;
        border: 1px solid rgba(255,255,255,0.07) !important;
        margin-bottom: 0.5rem !important;
        background: #0d1320 !important;
        box-shadow: none !important;
    }
    .swagger-ui .opblock.is-open { border-color: rgba(109,68,255,0.2) !important; }
    .swagger-ui .opblock .opblock-summary { border-radius: 10px !important; }
    .swagger-ui .opblock .opblock-summary-description { color: #8b98b1 !important; font-size: 0.84rem !important; }
    .swagger-ui .opblock-body { background: #111827 !important; border-radius: 0 0 10px 10px !important; }

    /* HTTP method badges */
    .swagger-ui .opblock.opblock-get .opblock-summary-method { background: #2563eb !important; }
    .swagger-ui .opblock.opblock-post .opblock-summary-method { background: #16a34a !important; }
    .swagger-ui .opblock.opblock-put .opblock-summary-method { background: #d97706 !important; }
    .swagger-ui .opblock.opblock-patch .opblock-summary-method { background: #7c3aed !important; }
    .swagger-ui .opblock.opblock-delete .opblock-summary-method { background: #dc2626 !important; }
    .swagger-ui .opblock-summary-method {
        font-family: 'JetBrains Mono', monospace !important;
        font-size: 0.7rem !important;
        border-radius: 6px !important;
        min-width: 68px !important;
        text-align: center !important;
        padding: 0.3rem 0.6rem !important;
    }
    .swagger-ui .opblock-summary-path {
        font-family: 'JetBrains Mono', monospace !important;
        color: #e2e8f0 !important;
        font-size: 0.87rem !important;
    }
    .swagger-ui .opblock-summary-path__deprecated { color: #6b7280 !important; text-decoration: line-through !important; }

    /* parameters table */
    .swagger-ui .parameters-container,
    .swagger-ui .opblock-section-header { background: transparent !important; }
    .swagger-ui .opblock-section-header h4,
    .swagger-ui .opblock-section-header label { color: #e2e8f0 !important; font-size: 0.82rem !important; }
    .swagger-ui table.parameters { color: #e2e8f0 !important; }
    .swagger-ui table thead tr td,
    .swagger-ui table thead tr th { color: #8b98b1 !important; border-bottom: 1px solid rgba(255,255,255,0.07) !important; font-size: 0.78rem !important; }
    .swagger-ui table tbody tr td { border-bottom: 1px solid rgba(255,255,255,0.05) !important; }
    .swagger-ui .parameter__name { color: #e2e8f0 !important; font-family: 'JetBrains Mono', monospace !important; font-size: 0.82rem !important; }
    .swagger-ui .parameter__type { color: #a78bfa !important; font-family: 'JetBrains Mono', monospace !important; font-size: 0.74rem !important; }
    .swagger-ui .parameter__in { color: #8b98b1 !important; font-size: 0.72rem !important; }
    .swagger-ui .parameter__deprecated { color: #f87171 !important; }
    .swagger-ui .parameter__required { color: #f87171 !important; font-size: 0.72rem !important; }
    .swagger-ui .markdown p,
    .swagger-ui .renderedMarkdown p { color: #8b98b1 !important; font-size: 0.83rem !important; }
    .swagger-ui .markdown code,
    .swagger-ui .renderedMarkdown code {
        background: rgba(109,68,255,0.12) !important;
        color: #a78bfa !important;
        padding: 0.1rem 0.3rem !important;
        border-radius: 3px !important;
        font-family: 'JetBrains Mono', monospace !important;
    }

    /* inputs */
    .swagger-ui input[type=text],
    .swagger-ui input[type=email],
    .swagger-ui input[type=password],
    .swagger-ui select,
    .swagger-ui textarea {
        background: #070b14 !important;
        border: 1px solid rgba(255,255,255,0.1) !important;
        color: #e2e8f0 !important;
        border-radius: 6px !important;
        font-family: 'JetBrains Mono', monospace !important;
        font-size: 0.82rem !important;
    }
    .swagger-ui input:focus,
    .swagger-ui select:focus,
    .swagger-ui textarea:focus {
        outline: none !important;
        border-color: #a78bfa !important;
        box-shadow: 0 0 0 2px rgba(109,68,255,0.15) !important;
    }
    .swagger-ui select option { background: #0d1320 !important; color: #e2e8f0 !important; }

    /* ── Buttons: base reset (prevents global .btn { border:none } from leaking in) ── */
    .swagger-ui .btn {
        border-radius: 8px !important;
        font-family: 'Inter', sans-serif !important;
        font-size: 0.82rem !important;
        font-weight: 600 !important;
        transition: background 0.15s, border-color 0.15s, color 0.15s, opacity 0.15s !important;
        border: 1px solid rgba(255,255,255,0.1) !important;   /* restore from global reset */
        width: auto !important;
        min-width: 0 !important;
        display: inline-flex !important;
        align-items: center !important;
        justify-content: center !important;
        gap: 0.35rem !important;
        padding: 0.35rem 1rem !important;
        cursor: pointer !important;
        line-height: 1.4 !important;
        text-transform: none !important;
        letter-spacing: 0 !important;
    }
    .swagger-ui .btn:hover { opacity: 0.85 !important; }

    /* Execute / Try button */
    .swagger-ui .btn.execute {
        background: rgba(109,68,255,0.15) !important;
        border: 1px solid rgba(109,68,255,0.45) !important;
        color: #a78bfa !important;
        font-size: 0.78rem !important;
        padding: 0.35rem 1.1rem !important;
        font-weight: 600 !important;
        box-shadow: 0 0 0 0 rgba(109,68,255,0) !important;
    }
    .swagger-ui .btn.execute:hover {
        background: rgba(109,68,255,0.25) !important;
        border-color: rgba(109,68,255,0.65) !important;
        box-shadow: 0 0 8px rgba(109,68,255,0.2) !important;
        opacity: 1 !important;
    }

    /* Clear / Reset button */
    .swagger-ui .btn-clear,
    .swagger-ui .btn.clear {
        background: transparent !important;
        border: 1px solid rgba(255,255,255,0.08) !important;
        color: #64748b !important;
        font-size: 0.78rem !important;
        padding: 0.35rem 1rem !important;
        font-weight: 500 !important;
    }
    .swagger-ui .btn-clear:hover,
    .swagger-ui .btn.clear:hover { border-color: rgba(255,255,255,0.18) !important; color: #94a3b8 !important; opacity: 1 !important; }

    /* Cancel button */
    .swagger-ui .btn.cancel {
        background: transparent !important;
        border: 1px solid rgba(255,255,255,0.08) !important;
        color: #64748b !important;
        font-size: 0.78rem !important;
        padding: 0.35rem 1rem !important;
    }
    .swagger-ui .btn.cancel:hover { color: #94a3b8 !important; border-color: rgba(255,255,255,0.18) !important; opacity: 1 !important; }

    /* Try it out toggle */
    .swagger-ui .btn.try-out__btn {
        background: rgba(109,68,255,0.06) !important;
        border: 1px solid rgba(109,68,255,0.22) !important;
        color: #a78bfa !important;
        font-size: 0.78rem !important;
        padding: 0.3rem 0.9rem !important;
    }
    .swagger-ui .btn.try-out__btn:hover { background: rgba(109,68,255,0.14) !important; border-color: rgba(109,68,255,0.4) !important; opacity: 1 !important; }
    .swagger-ui .btn.try-out__btn.cancel {
        background: transparent !important;
        border: 1px solid rgba(255,255,255,0.08) !important;
        color: #64748b !important;
    }

    /* Authorize button */
    .swagger-ui .btn.authorize {
        background: rgba(52,211,153,0.08) !important;
        border: 1px solid rgba(52,211,153,0.28) !important;
        color: #34d399 !important;
        padding: 0.4rem 1.1rem !important;
    }
    .swagger-ui .btn.authorize:hover { background: rgba(52,211,153,0.16) !important; border-color: rgba(52,211,153,0.45) !important; opacity: 1 !important; }
    .swagger-ui .btn.authorize svg { fill: #34d399 !important; width: 14px !important; height: 14px !important; }

    /* Authorize modal buttons */
    .swagger-ui .auth-btn-wrapper { display: flex !important; gap: 0.5rem !important; align-items: center !important; flex-wrap: wrap !important; }
    .swagger-ui .auth-btn-wrapper .btn.authorize { background: rgba(52,211,153,0.1) !important; border: 1px solid rgba(52,211,153,0.35) !important; color: #34d399 !important; }
    .swagger-ui .auth-btn-wrapper .btn.modal-btn-logout { background: transparent !important; border: 1px solid rgba(248,113,113,0.3) !important; color: #f87171 !important; }
    .swagger-ui .auth-btn-wrapper .btn.modal-btn-logout:hover { background: rgba(248,113,113,0.08) !important; border-color: rgba(248,113,113,0.5) !important; opacity: 1 !important; }

    /* expand/collapse all button */
    .swagger-ui .expand-operation { background: transparent !important; border: none !important; padding: 0 !important; }

    /* execute row layout */
    .swagger-ui .execute-wrapper {
        display: flex !important;
        gap: 0.5rem !important;
        align-items: center !important;
        flex-wrap: wrap !important;
        padding: 0.75rem 0 0 !important;
    }
    .swagger-ui .btn-group {
        display: flex !important;
        gap: 0.5rem !important;
        flex-wrap: wrap !important;
        align-items: center !important;
    }

    /* filter bar */
    .swagger-ui .filter-container {
        padding: 0 0 1.25rem !important;
    }
    .swagger-ui .filter .operation-filter-input {
        background: #0d1320 !important;
        border: 1px solid rgba(255,255,255,0.09) !important;
        border-radius: 8px !important;
        color: #e2e8f0 !important;
        font-family: 'Inter', sans-serif !important;
        font-size: 0.84rem !important;
        padding: 0.45rem 0.85rem !important;
        width: 100% !important;
        max-width: 380px !important;
        transition: border-color 0.15s !important;
    }
    .swagger-ui .filter .operation-filter-input:focus {
        outline: none !important;
        border-color: rgba(109,68,255,0.5) !important;
        box-shadow: 0 0 0 3px rgba(109,68,255,0.1) !important;
    }

    /* responses */
    .swagger-ui .responses-inner { background: transparent !important; }
    .swagger-ui .response {
        border: 1px solid rgba(255,255,255,0.05) !important;
        border-radius: 8px !important;
        margin-bottom: 0.5rem !important;
        background: #070b14 !important;
    }
    /* HTTP status code coloring */
    .swagger-ui .response-col_status {
        font-family: 'JetBrains Mono', monospace !important;
        font-weight: 700 !important;
        font-size: 0.85rem !important;
    }
    /* 2xx - green */
    .swagger-ui tr.response:not(.response-undocumented) .response-col_status[data-code^="2"],
    .swagger-ui .live-responses-table .response-col_status[data-code^="2"] { color: #34d399 !important; }
    /* 3xx - cyan */
    .swagger-ui .response-col_status[data-code^="3"] { color: #22d3ee !important; }
    /* 4xx - yellow/amber */
    .swagger-ui .response-col_status[data-code^="4"] { color: #fbbf24 !important; }
    /* 5xx - red */
    .swagger-ui .response-col_status[data-code^="5"] { color: #f87171 !important; }
    /* default (docs): green for 200/201, amber for 4xx, red for 5xx */
    .swagger-ui table.responses-table .response-col_status { color: #34d399 !important; }
    .swagger-ui table.responses-table tr[data-code^="4"] .response-col_status { color: #fbbf24 !important; }
    .swagger-ui table.responses-table tr[data-code^="5"] .response-col_status { color: #f87171 !important; }
    /* live response block returned after execute */
    .swagger-ui .responses-wrapper .response .response-col_status { display: flex !important; align-items: center !important; }

    .swagger-ui .response-col_description { color: #8b98b1 !important; font-size: 0.83rem !important; }
    .swagger-ui .response-col_links { color: #8b98b1 !important; font-size: 0.83rem !important; }

    /* response body / example block */
    .swagger-ui .highlight-code {
        background: #070b14 !important;
        border-radius: 8px !important;
        border: 1px solid rgba(255,255,255,0.05) !important;
        padding: 0.75rem !important;
    }
    .swagger-ui .microlight {
        color: #e2e8f0 !important;
        font-family: 'JetBrains Mono', monospace !important;
        font-size: 0.8rem !important;
        line-height: 1.6 !important;
        white-space: pre-wrap !important;
        word-break: break-word !important;
    }
    /* download response button */
    .swagger-ui .download-contents {
        background: transparent !important;
        border: 1px solid rgba(255,255,255,0.08) !important;
        color: #64748b !important;
        border-radius: 6px !important;
        font-size: 0.75rem !important;
        padding: 0.25rem 0.6rem !important;
        cursor: pointer !important;
    }
    .swagger-ui .download-contents:hover { color: #94a3b8 !important; border-color: rgba(255,255,255,0.15) !important; }

    /* model / schema */
    .swagger-ui .model-box,
    .swagger-ui .model { background: #111827 !important; color: #e2e8f0 !important; border-radius: 8px !important; }
    .swagger-ui .model-toggle { color: #a78bfa !important; }
    .swagger-ui .prop-type { color: #a78bfa !important; font-family: 'JetBrains Mono', monospace !important; }
    .swagger-ui .prop-name { color: #e2e8f0 !important; }
    .swagger-ui .model h4 { color: #e2e8f0 !important; }
    .swagger-ui .prop-format { color: #8b98b1 !important; font-family: 'JetBrains Mono', monospace !important; }

    /* ── Schemas section ─────────────────────────────────────────────────────── */
    .swagger-ui section.models {
        background: #0d1320 !important;
        border: 1px solid rgba(255,255,255,0.07) !important;
        border-radius: 12px !important;
    }
    .swagger-ui section.models .models-control,
    .swagger-ui section.models h4 { color: #e2e8f0 !important; }
    /* expanded model container */
    .swagger-ui section.models .model-container {
        background: #111827 !important;
        border: 1px solid rgba(255,255,255,0.05) !important;
        border-radius: 8px !important;
        margin: 0.5rem 0 !important;
    }
    .swagger-ui section.models .model-container:hover { background: #131c2e !important; }
    /* model title row */
    .swagger-ui .models-control button,
    .swagger-ui section.models h4 span { color: #e2e8f0 !important; font-size: 0.9rem !important; }
    /* property rows inside schema */
    .swagger-ui .model table { background: transparent !important; }
    .swagger-ui .model table tr td { border-bottom: 1px solid rgba(255,255,255,0.04) !important; color: #e2e8f0 !important; }
    .swagger-ui .model span,
    .swagger-ui .model span.prop { color: #e2e8f0 !important; }
    .swagger-ui .model span.prop-type { color: #a78bfa !important; }
    .swagger-ui .model span.prop-format { color: #8b98b1 !important; }
    /* required badge */
    .swagger-ui .model .required { color: #f87171 !important; }
    /* inner model boxes */
    .swagger-ui .inner-object .model-box { background: #070b14 !important; color: #e2e8f0 !important; }

    /* auth modal */
    .swagger-ui .dialog-ux .modal-ux {
        background: #0d1320 !important;
        border: 1px solid rgba(255,255,255,0.07) !important;
        border-radius: 12px !important;
        box-shadow: 0 24px 64px rgba(0,0,0,0.6) !important;
    }
    .swagger-ui .dialog-ux .modal-ux-header { border-bottom: 1px solid rgba(255,255,255,0.07) !important; }
    .swagger-ui .dialog-ux .modal-ux-header h3 { color: #e2e8f0 !important; }
    .swagger-ui .dialog-ux .modal-ux-content { color: #8b98b1 !important; }
    .swagger-ui .dialog-ux .modal-ux-content p { color: #8b98b1 !important; }
    .swagger-ui .auth-container h4 { color: #e2e8f0 !important; }
    .swagger-ui .scopes h2 { color: #e2e8f0 !important; }

    /* arrows/icons */
    .swagger-ui .arrow { fill: #8b98b1 !important; }
    .swagger-ui svg.arrow { fill: #8b98b1 !important; }

    /* loading */
    .swagger-ui .loading-container { background: transparent !important; }
    .swagger-ui .loading-container .loading::before { border-color: #a78bfa transparent transparent !important; }

    /* servers dropdown */
    .swagger-ui .servers label { color: #8b98b1 !important; font-size: 0.82rem !important; }
    .swagger-ui .servers-title { color: #e2e8f0 !important; }

    /* copy curl */
    .swagger-ui .curl-command { background: #070b14 !important; color: #e2e8f0 !important; border-radius: 8px !important; font-family: 'JetBrains Mono', monospace !important; font-size: 0.78rem !important; }

    /* empty state */
    .swagger-ui .no-margin { color: #8b98b1 !important; }
</style>
<!-- Swagger UI CSS from local vendor assets -->
<link rel="stylesheet" href="/vendor/api-platform/swagger-ui.css">
@endsection

@section('navbar')
<nav class="navbar">
    <a href="{{ route('home') }}" class="navbar-logo">
        <span class="logo-mark">V/</span>
        Veltrixia
    </a>
    <ul class="navbar-nav">
        <li><a href="{{ route('home') }}">Home</a></li>
        <li><a href="{{ route('pricing') }}">Pricing</a></li>
        <li><a href="{{ route('docs') }}" class="active">API Docs</a></li>
    </ul>
    <div class="navbar-actions">
        @auth
            <a href="{{ route('dashboard') }}" class="btn btn-primary btn-sm">Dashboard →</a>
        @else
            <a href="{{ route('login.page') }}" class="btn btn-ghost btn-sm">Sign in</a>
            <a href="{{ route('register.page') }}" class="btn btn-primary btn-sm">Get API Key</a>
        @endauth
        <button class="menu-toggle" id="menu-toggle" aria-label="Toggle navigation">
            <span></span><span></span><span></span>
        </button>
    </div>
</nav>
<div id="mobile-menu" class="mobile-menu">
    <a href="{{ route('home') }}">Home</a>
    <a href="{{ route('pricing') }}">Pricing</a>
    <a href="{{ route('docs') }}">API Docs</a>
    @auth
        <a href="{{ route('dashboard') }}" class="mobile-cta">Dashboard →</a>
    @else
        <a href="{{ route('register.page') }}" class="mobile-cta">Get API Key</a>
    @endauth
</div>
@endsection

@section('content')

{{-- ── Page header ──────────────────────────────────────────────────────────── --}}
<div class="docs-header">
    <div class="docs-header-left">
        <div class="docs-badge">v1.0.0 · OpenAPI 3.1</div>
        <h1 class="docs-title">API <span>Reference</span></h1>
        <p class="docs-sub">
            Complete reference for every endpoint — parameters, filters, response shapes, and schemas.
            Click <strong>Authorize</strong>, enter your API key, then use <strong>Try it out</strong> to make live requests directly from this page.
        </p>
    </div>
    <div class="docs-header-actions">
        <a href="/api/docs.jsonopenapi" class="docs-spec-pill" target="_blank">
            <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M12 2L2 7l10 5 10-5-10-5zM2 17l10 5 10-5M2 12l10 5 10-5"/></svg>
            OpenAPI JSON
        </a>
        @auth
            <a href="{{ route('dashboard') }}" class="btn btn-primary btn-sm">Dashboard →</a>
        @else
            <a href="{{ route('register.page') }}" class="btn btn-primary btn-sm">Get API Key</a>
        @endauth
    </div>
</div>

{{-- ── Swagger UI mount point ───────────────────────────────────────────────── --}}
<div id="swagger-wrapper">
    <div id="swagger-ui"></div>
</div>

@endsection

@section('scripts')
<script src="/vendor/api-platform/swagger-ui-bundle.js"></script>
<script src="/vendor/api-platform/swagger-ui-standalone-preset.js"></script>
<script>
window.addEventListener('DOMContentLoaded', function () {
    SwaggerUIBundle({
        url: '/api/docs.jsonopenapi',
        dom_id: '#swagger-ui',
        deepLinking: true,
        presets: [
            SwaggerUIBundle.presets.apis,
            SwaggerUIStandalonePreset,
        ],
        layout: 'StandaloneLayout',
        docExpansion: 'list',
        defaultModelsExpandDepth: 1,
        displayRequestDuration: true,
        filter: true,
        tryItOutEnabled: true,
        syntaxHighlight: {
            activated: true,
            theme: 'monokai',
        },
        onComplete: function () {
            // Hide the Standalone topbar injected by StandaloneLayout — we have our own nav
            const topbar = document.querySelector('.swagger-ui .topbar');
            if (topbar) topbar.remove();
        },
    });
});
</script>
@endsection

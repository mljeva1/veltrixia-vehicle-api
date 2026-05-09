@extends('layouts.app')

@section('title', 'Login — Veltrixia')

@section('head')
<style>
    body { background-image:
        linear-gradient(rgba(255,255,255,0.015) 1px, transparent 1px),
        linear-gradient(90deg, rgba(255,255,255,0.015) 1px, transparent 1px);
        background-size: 40px 40px;
    }
    .auth-wrap {
        min-height: calc(100vh - 64px);
        display: flex;
        align-items: stretch;
    }
    /* Left panel — decorative */
    .auth-panel {
        flex: 1;
        background: linear-gradient(160deg, #050a0e 60%, #091018 100%);
        border-right: 1px solid rgba(245,158,11,0.12);
        display: flex;
        align-items: center;
        justify-content: center;
        padding: 3rem;
        position: relative;
        overflow: hidden;
    }
    .auth-panel::before {
        content:'';
        position:absolute; top:-20%; left:-20%;
        width:80%; height:80%;
        background: radial-gradient(circle, rgba(245,158,11,0.06) 0%, transparent 65%);
        pointer-events:none;
    }
    .panel-content { position:relative; z-index:1; max-width:400px; width:100%; }
    .panel-label {
        font-family:'JetBrains Mono',monospace;
        font-size:0.65rem; letter-spacing:0.15em; text-transform:uppercase;
        color: rgba(245,158,11,0.6); margin-bottom:2rem;
    }
    .panel-headline {
        font-size:2.4rem; font-weight:900; line-height:1.1;
        letter-spacing:-0.03em; color:#fff; margin-bottom:1rem;
    }
    .panel-headline span { color:transparent; -webkit-text-stroke:1.5px #f59e0b; }
    .panel-sub { font-size:0.88rem; color:rgba(255,255,255,0.35); line-height:1.7; }
    .panel-dots {
        display:flex; gap:0.4rem; margin-top:2.5rem;
    }
    .panel-dot { width:8px;height:8px;border-radius:50%; background:rgba(245,158,11,0.15); }
    .panel-dot.active { background:var(--amber,#f59e0b); }

    /* decorative grid lines */
    .auth-panel-deco {
        position:absolute; bottom:2rem; right:2rem;
        font-family:'JetBrains Mono',monospace;
        font-size:0.62rem; color:rgba(255,255,255,0.08);
        line-height:1.9; text-align:right;
        user-select:none;
    }

    /* Right panel — form */
    .auth-form-panel {
        width: 480px; flex-shrink:0;
        display:flex; align-items:center; justify-content:center;
        padding: 3rem 2.5rem;
        background: #070b14;
    }
    .auth-form-inner { width:100%; max-width:380px; }
    .auth-form-title {
        font-size:1.6rem; font-weight:800;
        letter-spacing:-0.03em; color:#fff;
        margin-bottom:0.35rem;
    }
    .auth-form-sub {
        font-size:0.85rem; color:var(--text-2,#8b98b1);
        margin-bottom:2rem;
    }
    .form-sep { height:1px; background:var(--border,rgba(255,255,255,0.07)); margin:1.5rem 0; }
    .auth-switch {
        text-align:center; font-size:0.83rem; color:var(--text-2,#8b98b1);
    }
    .auth-switch a { color:#f59e0b; text-decoration:none; font-weight:600; }
    .auth-switch a:hover { text-decoration:underline; }
    .btn-block { width:100%; }

    @media(max-width:900px){
        .auth-panel { display:none; }
        .auth-form-panel { width:100%; }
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
        <li><a href="{{ route('pricing') }}">Pricing</a></li>
    </ul>
    <div class="navbar-actions">
        <a href="{{ route('register.page') }}" class="btn btn-primary btn-sm">Create Account</a>
    </div>
</nav>
@endsection

@section('content')
<div class="auth-wrap">

    <!-- Left decorative panel -->
    <div class="auth-panel">
        <div class="panel-content">
            <div class="panel-label">// Veltrixia · Secure Access</div>
            <h2 class="panel-headline">Welcome<br><span>back.</span></h2>
            <p class="panel-sub">Query 55,000+ vehicles. Decode VINs. Power your automotive apps with structured, reliable data.</p>
            <div class="panel-dots">
                <div class="panel-dot active"></div>
                <div class="panel-dot"></div>
                <div class="panel-dot"></div>
            </div>
        </div>
        <div class="auth-panel-deco">
            GET /api/v1/vehicles?year=2024<br>
            200 OK · application/json<br>
            ——————————————<br>
            X-API-Key: vk_live_***<br>
            Content-Type: application/json<br>
            ——————————————<br>
            { "data": [...], "meta": {"total": 4291} }
        </div>
    </div>

    <!-- Right form panel -->
    <div class="auth-form-panel">
        <div class="auth-form-inner">
            <div class="auth-form-title">Sign in</div>
            <div class="auth-form-sub">Access your API keys and dashboard</div>

            <div id="notice-box" style="display:none;margin-bottom:1rem;padding:.8rem 1rem;border-radius:6px;font-size:.84rem;line-height:1.5;" role="status"></div>

            @if ($errors->any())
                <div class="alert alert-error" style="margin-bottom:1rem;" role="alert">
                    {{ $errors->first() }}
                </div>
            @endif

            <form method="POST" action="/login">
                @csrf
                <div class="form-group" style="margin-bottom:1rem;">
                    <label class="form-label" for="email">Email</label>
                    <input class="form-input{{ $errors->has('email') ? ' form-input-error' : '' }}"
                        type="email" id="email" name="email"
                        value="{{ old('email') }}"
                        placeholder="you@example.com" required autocomplete="email">
                </div>
                <div class="form-group" style="margin-bottom:0.5rem;">
                    <label class="form-label" for="password">Password</label>
                    <div style="position:relative;">
                        <input class="form-input" type="password" id="password" name="password"
                            placeholder="••••••••" required autocomplete="current-password" style="padding-right:2.8rem;">
                        <button type="button" id="toggle-pw" tabindex="-1"
                            style="position:absolute;right:0.8rem;top:50%;transform:translateY(-50%);background:none;border:none;cursor:pointer;color:var(--text-3);padding:0;line-height:1;">
                            👁
                        </button>
                    </div>
                </div>
                <div style="text-align:right;margin-bottom:1.5rem;">
                    <a href="{{ route('password.request') }}" style="font-size:0.8rem;color:var(--text-2);text-decoration:none;">Forgot password?</a>
                </div>
                <button type="submit" class="btn btn-primary btn-block">
                    Sign in
                </button>
            </form>

            <div class="form-sep"></div>
            <div class="auth-switch">
                Don't have an account? <a href="{{ route('register.page') }}">Create one →</a>
            </div>
        </div>
    </div>
</div>
@endsection

@section('scripts')
<script>
// ── Contextual notice from URL param ──────────────────────────────────────────
(function () {
    const p = new URLSearchParams(window.location.search);
    const notice = document.getElementById('notice-box');
    const configs = {
        'verified=1': {
            msg: '<strong>Email verified!</strong> Your account is now active. Please sign in.',
            bg: 'rgba(0,212,170,0.08)', border: 'rgba(0,212,170,0.3)', color: '#34d399',
        },
        'reset=1': {
            msg: '<strong>Password reset successfully.</strong> Please sign in with your new password.',
            bg: 'rgba(0,212,170,0.08)', border: 'rgba(0,212,170,0.3)', color: '#34d399',
        },
        'verify=expired': {
            msg: '<strong>Verification link expired.</strong> Sign in and use the resend button to get a fresh link.',
            bg: 'rgba(245,158,11,0.08)', border: 'rgba(245,158,11,0.3)', color: '#fbbf24',
        },
        'verify=invalid': {
            msg: '<strong>Invalid verification link.</strong> Please sign in and request a new one.',
            bg: 'rgba(239,68,68,0.08)', border: 'rgba(239,68,68,0.3)', color: '#f87171',
        },
    };
    for (const [key, cfg] of Object.entries(configs)) {
        const [param, val] = key.split('=');
        if (p.get(param) === val) {
            notice.innerHTML = cfg.msg;
            notice.style.background = cfg.bg;
            notice.style.border = `1px solid ${cfg.border}`;
            notice.style.color = cfg.color;
            notice.style.display = 'block';
            window.history.replaceState({}, '', '/login');
            break;
        }
    }
})();

document.getElementById('toggle-pw').addEventListener('click', function () {
    const pw = document.getElementById('password');
    pw.type = pw.type === 'password' ? 'text' : 'password';
});
</script>
@endsection

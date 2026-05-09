@extends('layouts.app')

@section('title', 'Create Account — Veltrixia')

@section('head')
<style>
    body { background-image:
        linear-gradient(rgba(255,255,255,0.015) 1px, transparent 1px),
        linear-gradient(90deg, rgba(255,255,255,0.015) 1px, transparent 1px);
        background-size: 40px 40px;
    }
    .auth-wrap { min-height:calc(100vh - 64px); display:flex; align-items:stretch; }
    .auth-panel {
        flex:1;
        background: linear-gradient(160deg, #050a0e 60%, #091018 100%);
        border-right: 1px solid rgba(34,211,238,0.1);
        display:flex; align-items:center; justify-content:center;
        padding:3rem; position:relative; overflow:hidden;
    }
    .auth-panel::before {
        content:''; position:absolute; top:-20%; right:-10%;
        width:80%; height:80%;
        background: radial-gradient(circle, rgba(34,211,238,0.05) 0%, transparent 65%);
        pointer-events:none;
    }
    .panel-content { position:relative; z-index:1; max-width:400px; width:100%; }
    .panel-label { font-family:'JetBrains Mono',monospace; font-size:0.65rem; letter-spacing:0.15em; text-transform:uppercase; color:rgba(34,211,238,0.6); margin-bottom:2rem; }
    .panel-headline { font-size:2.4rem; font-weight:900; line-height:1.1; letter-spacing:-0.03em; color:#fff; margin-bottom:1rem; }
    .panel-headline em { color:#22d3ee; font-style:normal; }
    .panel-sub { font-size:0.88rem; color:rgba(255,255,255,0.35); line-height:1.7; }
    .perks { list-style:none; margin-top:2rem; display:flex; flex-direction:column; gap:0.65rem; }
    .perk { display:flex; align-items:center; gap:0.7rem; font-size:0.83rem; color:rgba(255,255,255,0.5); }
    .perk::before { content:'✓'; color:#22d3ee; font-weight:700; flex-shrink:0; font-family:'JetBrains Mono',monospace; }
    .auth-panel-deco { position:absolute; bottom:2rem; right:2rem; font-family:'JetBrains Mono',monospace; font-size:0.62rem; color:rgba(255,255,255,0.07); line-height:1.9; text-align:right; user-select:none; }
    .auth-form-panel { width:520px; flex-shrink:0; display:flex; align-items:center; justify-content:center; padding:3rem 2.5rem; background:#070b14; }
    .auth-form-inner { width:100%; max-width:400px; }
    .auth-form-title { font-size:1.6rem; font-weight:800; letter-spacing:-0.03em; color:#fff; margin-bottom:0.35rem; }
    .auth-form-sub { font-size:0.85rem; color:var(--text-2,#8b98b1); margin-bottom:2rem; }
    .grid-2-form { display:grid; grid-template-columns:1fr 1fr; gap:1rem; }
    .form-sep { height:1px; background:var(--border,rgba(255,255,255,0.07)); margin:1.5rem 0; }
    .auth-switch { text-align:center; font-size:0.83rem; color:var(--text-2,#8b98b1); }
    .auth-switch a { color:#22d3ee; text-decoration:none; font-weight:600; }
    .auth-switch a:hover { text-decoration:underline; }
    .btn-block { width:100%; }
    .pw-strength { height:3px; border-radius:2px; background:var(--border); margin-top:0.4rem; overflow:hidden; }
    .pw-strength-bar { height:100%; width:0%; transition:width 0.3s, background 0.3s; }
    @media(max-width:960px){ .auth-panel{display:none;} .auth-form-panel{width:100%;} }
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
        <a href="{{ route('login.page') }}" class="btn btn-ghost btn-sm">Log in</a>
    </div>
</nav>
@endsection

@section('content')
<div class="auth-wrap">

    <!-- Left decorative panel -->
    <div class="auth-panel">
        <div class="panel-content">
            <div class="panel-label">// Veltrixia · Join the API</div>
            <h2 class="panel-headline">Start<br>building<br><em>today.</em></h2>
            <p class="panel-sub">Your free account includes an API key, live endpoint access, and a usage dashboard.</p>
            <ul class="perks">
                <li class="perk">No credit card required</li>
                <li class="perk">500 vehicle requests + 50 VIN decodes/month, free</li>
                <li class="perk">Full API response — all data fields on every plan</li>
                <li class="perk">Upgrade or cancel anytime</li>
            </ul>
        </div>
        <div class="auth-panel-deco">
            POST /register<br>
            201 Created<br>
            ——————————————<br>
            { "user": { "id": 1 } }<br>
            ——————————————<br>
            GET /api/v1/keys → vk_live_***
        </div>
    </div>

    <!-- Right form panel -->
    <div class="auth-form-panel">
        <div class="auth-form-inner">
            <div class="auth-form-title">Create account</div>
            <div class="auth-form-sub">Free tier · No card required</div>

            <div id="alert-box" style="display:none;" class="alert alert-error" role="alert"></div>

            @if ($errors->any())
                <div class="alert alert-error" style="margin-bottom:1rem;" role="alert">
                    {{ $errors->first() }}
                </div>
            @endif

            <form method="POST" action="/register">
                @csrf
                <div class="form-group" style="margin-bottom:1rem;">
                    <label class="form-label" for="name">Full Name</label>
                    <input class="form-input{{ $errors->has('name') ? ' form-input-error' : '' }}"
                        type="text" id="name" name="name"
                        value="{{ old('name') }}"
                        placeholder="Jane Smith" required autocomplete="name">
                </div>
                <div class="form-group" style="margin-bottom:1rem;">
                    <label class="form-label" for="email">Email Address</label>
                    <input class="form-input{{ $errors->has('email') ? ' form-input-error' : '' }}"
                        type="email" id="email" name="email"
                        value="{{ old('email') }}"
                        placeholder="jane@example.com" required autocomplete="email">
                </div>
                <div class="form-group" style="margin-bottom:1rem;">
                    <label class="form-label" for="password">Password</label>
                    <input class="form-input{{ $errors->has('password') ? ' form-input-error' : '' }}"
                        type="password" id="password" name="password"
                        placeholder="Min. 8 characters" required autocomplete="new-password">
                    <div class="pw-strength"><div class="pw-strength-bar" id="pw-bar"></div></div>
                    <div class="form-hint" id="pw-hint" style="margin-top:0.3rem;"></div>
                </div>
                <div class="form-group" style="margin-bottom:1.5rem;">
                    <label class="form-label" for="password_confirmation">Confirm Password</label>
                    <input class="form-input" type="password" id="password_confirmation" name="password_confirmation"
                        placeholder="Repeat password" required autocomplete="new-password">
                </div>
                <button type="submit" class="btn btn-primary btn-block">
                    Create Account
                </button>
                <div class="form-hint" style="text-align:center;margin-top:0.75rem;">
                    No credit card required &mdash; free tier is always available.<br>
                    <span style="font-size:.78rem;color:var(--text-3);">By continuing you agree to our <a href="{{ route('terms') }}" target="_blank" style="color:var(--text-2);">Terms</a> and <a href="{{ route('privacy') }}" target="_blank" style="color:var(--text-2);">Privacy Policy</a>.</span>
                </div>
            </form>

            <div class="form-sep"></div>
            <div class="auth-switch">
                Already have an account? <a href="{{ route('login.page') }}">Sign in →</a>
            </div>
        </div>
    </div>
</div>
@endsection

@section('scripts')
<script>
// Password strength meter
const pwInput = document.getElementById('password');
const bar = document.getElementById('pw-bar');
const hint = document.getElementById('pw-hint');
pwInput.addEventListener('input', () => {
    const v = pwInput.value;
    let score = 0;
    if (v.length >= 8) score++;
    if (/[A-Z]/.test(v)) score++;
    if (/[0-9]/.test(v)) score++;
    if (/[^A-Za-z0-9]/.test(v)) score++;
    const colors = ['#ef4444','#f97316','#f59e0b','#22d3ee'];
    const labels = ['Weak','Fair','Good','Strong'];
    bar.style.width = (score * 25) + '%';
    bar.style.background = colors[score - 1] || 'transparent';
    hint.textContent = score > 0 ? labels[score - 1] : '';
    hint.style.color = colors[score - 1] || 'transparent';
});

// If arriving from pricing "Subscribe" click, acknowledge the chosen plan
(function () {
    const plan = new URLSearchParams(window.location.search).get('plan');
    if (!plan || plan === 'free') return;
    const names = { basic: 'Basic ($29/mo)', pro: 'Pro ($59/mo)', biz: 'Premium ($99/mo)' };
    const label = names[plan] || (plan.charAt(0).toUpperCase() + plan.slice(1));
    const formSub = document.querySelector('.auth-form-sub');
    if (formSub) formSub.textContent = 'You selected ' + label + ' — create an account first, then activate from your dashboard.';
    const panelSub = document.querySelector('.panel-sub');
    if (panelSub) panelSub.textContent = 'Create a free account then upgrade to ' + label + ' from your dashboard. No credit card needed until you activate.';
})();
</script>
@endsection

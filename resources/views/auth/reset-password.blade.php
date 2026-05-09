@extends('layouts.app')

@section('title', 'New Password — Veltrixia')

@section('head')
<style>
    body { background-image:
        linear-gradient(rgba(255,255,255,0.015) 1px, transparent 1px),
        linear-gradient(90deg, rgba(255,255,255,0.015) 1px, transparent 1px);
        background-size: 40px 40px;
    }
    .auth-center {
        min-height: calc(100vh - 64px);
        display: flex; align-items: center; justify-content: center;
        padding: 2rem;
    }
    .auth-box {
        width: 100%; max-width: 440px;
        background: #0d1320;
        border: 1px solid rgba(255,255,255,0.07);
        border-top: 2px solid #22d3ee;
        padding: 2.5rem;
    }
    .auth-icon {
        width:52px; height:52px;
        background:rgba(34,211,238,0.1);
        border:1px solid rgba(34,211,238,0.2);
        display:flex; align-items:center; justify-content:center;
        font-size:1.4rem;
        margin-bottom:1.5rem;
    }
    .auth-title { font-size:1.5rem; font-weight:800; color:#fff; letter-spacing:-0.02em; margin-bottom:0.4rem; }
    .auth-sub { font-size:0.85rem; color:var(--text-2,#8b98b1); margin-bottom:2rem; line-height:1.6; }
    .btn-block { width:100%; }
    .pw-strength { height:3px; border-radius:2px; background:var(--border); margin-top:0.4rem; overflow:hidden; }
    .pw-strength-bar { height:100%; width:0%; transition:width 0.3s, background 0.3s; }
</style>
@endsection

@section('navbar')
<nav class="navbar">
    <a href="{{ route('home') }}" class="navbar-logo">
        <span class="logo-mark">V/</span>
        Veltrixia
    </a>
    <div class="navbar-actions">
        <a href="{{ route('login.page') }}" class="btn btn-ghost btn-sm">Back to Login</a>
    </div>
</nav>
@endsection

@section('content')
<div class="auth-center">
    <div class="auth-box">
        <div class="auth-icon">🔒</div>
        <div class="auth-title">Set new password</div>
        <div class="auth-sub">Pick a strong, unique password for your Veltrixia account.</div>

        <div id="alert-box" style="display:none;" class="alert alert-error" role="alert"></div>

        <form id="reset-form" novalidate>
            <input type="hidden" id="token" value="{{ $token }}">

            <div class="form-group" style="margin-bottom:1rem;">
                <label class="form-label" for="email">Email Address</label>
                <input class="form-input" type="email" id="email" name="email"
                    placeholder="The email you registered with" required autocomplete="email">
            </div>
            <div class="form-group" style="margin-bottom:1rem;">
                <label class="form-label" for="password">New Password</label>
                <input class="form-input" type="password" id="password" name="password"
                    placeholder="Min. 8 characters" required autocomplete="new-password">
                <div class="pw-strength"><div class="pw-strength-bar" id="pw-bar"></div></div>
                <div class="form-hint" id="pw-hint" style="margin-top:0.3rem;"></div>
            </div>
            <div class="form-group" style="margin-bottom:1.5rem;">
                <label class="form-label" for="password_confirmation">Confirm Password</label>
                <input class="form-input" type="password" id="password_confirmation"
                    placeholder="Repeat new password" required autocomplete="new-password">
            </div>
            <button type="submit" class="btn btn-primary btn-block" id="submit-btn">
                <span id="btn-text">Reset Password</span>
                <span id="btn-spinner" class="spinner" style="display:none;"></span>
            </button>
        </form>
    </div>
</div>
@endsection

@section('scripts')
<script>
// Pre-fill email from URL ?email=... (Laravel includes it in the reset link)
(function () {
    const urlEmail = new URLSearchParams(window.location.search).get('email');
    if (urlEmail) {
        const emailField = document.getElementById('email');
        if (emailField) emailField.value = decodeURIComponent(urlEmail);
    }
})();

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

document.getElementById('reset-form').addEventListener('submit', async function (e) {
    e.preventDefault();
    const btn = document.getElementById('submit-btn');
    const alertBox = document.getElementById('alert-box');
    alertBox.style.display = 'none';

    btn.disabled = true;
    document.getElementById('btn-text').style.display = 'none';
    document.getElementById('btn-spinner').style.display = 'inline-block';

    try {
        const res = await fetch('/api/v1/reset-password', {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                'Accept': 'application/json',
                'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content,
            },
            body: JSON.stringify({
                token: document.getElementById('token').value,
                email: document.getElementById('email').value,
                password: document.getElementById('password').value,
                password_confirmation: document.getElementById('password_confirmation').value,
            }),
        });

        if (res.ok || res.status === 204) {
            window.location.href = '/login?reset=1';
            return;
        }

        const json = await res.json().catch(() => ({}));
        const msg = json.message
            || (json.errors ? Object.values(json.errors).flat().join(' ') : null)
            || 'Reset failed. The link may have expired.';
        alertBox.textContent = msg;
        alertBox.style.display = 'flex';
    } catch {
        alertBox.textContent = 'Network error. Please try again.';
        alertBox.style.display = 'flex';
    } finally {
        btn.disabled = false;
        document.getElementById('btn-text').style.display = 'inline';
        document.getElementById('btn-spinner').style.display = 'none';
    }
});
</script>
@endsection

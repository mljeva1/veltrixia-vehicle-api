@extends('layouts.app')

@section('title', 'Reset Password — Veltrixia')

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
        border-top: 2px solid #f59e0b;
        padding: 2.5rem;
    }
    .auth-icon {
        width:52px; height:52px;
        background:rgba(245,158,11,0.1);
        border:1px solid rgba(245,158,11,0.2);
        display:flex; align-items:center; justify-content:center;
        font-size:1.4rem;
        margin-bottom:1.5rem;
    }
    .auth-title { font-size:1.5rem; font-weight:800; color:#fff; letter-spacing:-0.02em; margin-bottom:0.4rem; }
    .auth-sub { font-size:0.85rem; color:var(--text-2,#8b98b1); margin-bottom:2rem; line-height:1.6; }
    .btn-block { width:100%; }
    .back-link { display:block; text-align:center; margin-top:1.25rem; font-size:0.82rem; color:var(--text-2); text-decoration:none; }
    .back-link:hover { color:#fff; }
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
        <div class="auth-icon">🔑</div>
        <div class="auth-title">Forgot password?</div>
        <div class="auth-sub">Enter your email and we'll send you a reset link. Check your spam folder if you don't see it.</div>

        <div id="alert-box" style="display:none;" class="alert alert-error" role="alert"></div>
        <div id="success-box" style="display:none;" class="alert alert-success" role="alert"></div>

        <form id="forgot-form" novalidate>
            <div class="form-group" style="margin-bottom:1.25rem;">
                <label class="form-label" for="email">Email Address</label>
                <input class="form-input" type="email" id="email" name="email"
                    placeholder="you@example.com" required autocomplete="email">
            </div>
            <button type="submit" class="btn btn-primary btn-block" id="submit-btn">
                <span id="btn-text">Send Reset Link</span>
                <span id="btn-spinner" class="spinner" style="display:none;"></span>
            </button>
        </form>

        <a href="{{ route('login.page') }}" class="back-link">← Back to sign in</a>
    </div>
</div>
@endsection

@section('scripts')
<script>
document.getElementById('forgot-form').addEventListener('submit', async function (e) {
    e.preventDefault();
    const btn = document.getElementById('submit-btn');
    const alertBox = document.getElementById('alert-box');
    const successBox = document.getElementById('success-box');
    alertBox.style.display = 'none';
    successBox.style.display = 'none';

    btn.disabled = true;
    document.getElementById('btn-text').style.display = 'none';
    document.getElementById('btn-spinner').style.display = 'inline-block';

    try {
        const res = await fetch('/api/v1/forgot-password', {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                'Accept': 'application/json',
                'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content,
            },
            body: JSON.stringify({ email: document.getElementById('email').value }),
        });

        const json = await res.json().catch(() => ({}));

        if (res.ok) {
            successBox.textContent = json.message || 'Reset link sent! Check your inbox.';
            successBox.style.display = 'flex';
            document.getElementById('forgot-form').style.display = 'none';
        } else {
            const msg = json.message
                || (json.errors ? Object.values(json.errors).flat().join(' ') : null)
                || 'Could not send reset link. Please try again.';
            alertBox.textContent = msg;
            alertBox.style.display = 'flex';
        }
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

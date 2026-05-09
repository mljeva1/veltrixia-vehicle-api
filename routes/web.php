<?php

use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\URL;

// ── Public pages ─────────────────────────────────────────────────────────────
Route::get('/', fn () => view('home'))->name('home');
Route::get('/pricing', fn () => view('pricing'))->name('pricing');
Route::get('/terms', fn () => view('legal.terms'))->name('terms');
Route::get('/privacy', fn () => view('legal.privacy'))->name('privacy');

// ── Email verification (web-level, works without an active session) ───────────
//
// This is the canonical "verification.verify" named route.
// Laravel's VerifyEmail notification generates signed URLs pointing here via
// URL::temporarySignedRoute('verification.verify', ...).
//
// By handling it at the web layer we avoid the broken loop where:
//   email link → API (requires auth) → redirect /login → 204 JSON → never verified
Route::get('/email/verify/{id}/{hash}', function (Request $request, string $id, string $hash) {
    // 1. Validate signed URL (also checks expiry)
    if (! URL::hasValidSignature($request)) {
        return redirect('/login?verify=expired');
    }

    $user = User::find((int) $id);

    if (! $user) {
        return redirect('/login?verify=invalid');
    }

    // 2. Validate hash (prevents forged IDs)
    if (! hash_equals((string) $hash, sha1($user->getEmailForVerification()))) {
        return redirect('/login?verify=invalid');
    }

    // 3. Mark as verified (idempotent – safe to click twice)
    if (! $user->hasVerifiedEmail()) {
        $user->markEmailAsVerified();
        event(new \Illuminate\Auth\Events\Verified($user));
    }

    // 4. If already logged in as this user → go straight to dashboard
    if (Auth::check() && Auth::id() === (int) $id) {
        return redirect('/dashboard?verified=1');
    }

    // 5. Not logged in → redirect to login with success notice
    return redirect('/login?verified=1');
})->middleware('signed')->name('verification.verify');

// ── Auth pages (web UI) ───────────────────────────────────────────────────────
Route::middleware('guest')->group(function () {
    Route::get('/login', fn () => view('auth.login'))->name('login.page');
    Route::get('/register', fn () => view('auth.register'))->name('register.page');
});

// Forgot-password page is accessible to ALL users (including logged-in).
// A user accessing it from the password settings drawer is authenticated;
// the guest middleware would redirect them and the reset email would never send.
Route::get('/forgot-password', fn () => view('auth.forgot-password'))->name('password.request');

// Password reset page – intentionally outside the 'guest' group.
// A user who forgot their password on a different device may be logged in on
// this one; the guest middleware would redirect them away and mask the issue.
// The token already provides all the security needed here.
Route::get('/reset-password/{token}', fn (string $token) => view('auth.reset-password', ['token' => $token]))
    ->where('token', '[a-zA-Z0-9]+')
    ->name('password.reset');

// ── Protected pages ───────────────────────────────────────────────────────────
Route::middleware('auth')->group(function () {
    Route::get('/dashboard', fn () => view('dashboard'))->name('dashboard');
});

// ── API Reference docs (custom-styled Swagger UI) ─────────────────────────────
Route::get('/docs', fn () => view('docs'))->name('docs');

// ── Web authentication routes ─────────────────────────────────────────────────
// POST /login, POST /register, POST /logout, POST /forgot-password, etc.
// These run through the full web middleware stack (EncryptCookies, StartSession,
// VerifyCsrfToken, ShareErrorsFromSession) — the only correct setup for
// Blade-based session authentication.
require __DIR__.'/auth.php';



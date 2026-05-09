<!DOCTYPE html>
<html lang="en" class="scroll-smooth">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>@yield('title', 'Veltrixia — Vehicle Data at Scale')</title>
    <meta name="description" content="@yield('meta_description', 'Production-ready REST API for vehicle data. Query make, model, generation, engine specs, and VIN decode with confidence scoring. Clean JSON responses.')">

    <!-- Fonts -->
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700;800;900&family=JetBrains+Mono:wght@400;500;600&display=swap" rel="stylesheet">

    <style>
        *, *::before, *::after { box-sizing: border-box; margin: 0; padding: 0; }

        :root {
            --bg:       #070b14;
            --bg-2:     #0d1320;
            --bg-3:     #111827;
            --border:   rgba(255,255,255,0.07);
            --border-2: rgba(255,255,255,0.12);
            --accent:   #6d44ff;
            --accent-2: #00d4aa;
            --accent-3: #ff6b6b;
            --text:     #e2e8f0;
            --text-2:   #8b98b1;
            --text-3:   #4a5568;
            --radius:   12px;
            --radius-lg: 20px;
            --shadow:   0 4px 32px rgba(0,0,0,0.5);
            --glow:     0 0 40px rgba(109,68,255,0.25);
        }

        html { font-size: 16px; }
        body {
            font-family: 'Inter', sans-serif;
            background: var(--bg);
            color: var(--text);
            line-height: 1.6;
            min-height: 100vh;
            -webkit-font-smoothing: antialiased;
        }

        /* ── Scrollbar ── */
        ::-webkit-scrollbar { width: 6px; }
        ::-webkit-scrollbar-track { background: var(--bg); }
        ::-webkit-scrollbar-thumb { background: var(--accent); border-radius: 3px; }

        /* ── Navbar ── */
        .navbar {
            position: sticky;
            top: 0;
            z-index: 100;
            background: rgba(7,11,20,0.85);
            backdrop-filter: blur(20px);
            border-bottom: 1px solid var(--border);
            padding: 0 2rem;
            height: 64px;
            display: flex;
            align-items: center;
            justify-content: space-between;
        }
        .navbar-logo {
            display: flex;
            align-items: center;
            gap: 0.6rem;
            text-decoration: none;
            font-weight: 700;
            font-size: 1.15rem;
            color: var(--text);
            letter-spacing: -0.02em;
        }
        .navbar-logo .logo-mark {
            width: 32px; height: 32px;
            background: linear-gradient(135deg, var(--accent), var(--accent-2));
            border-radius: 8px;
            display: flex; align-items: center; justify-content: center;
            font-family: 'JetBrains Mono', monospace;
            font-size: 0.75rem;
            font-weight: 600;
            color: #fff;
            flex-shrink: 0;
        }
        .navbar-nav {
            display: flex;
            align-items: center;
            gap: 0.25rem;
            list-style: none;
        }
        .navbar-nav a {
            display: block;
            padding: 0.4rem 0.85rem;
            color: var(--text-2);
            text-decoration: none;
            font-size: 0.875rem;
            font-weight: 500;
            border-radius: var(--radius);
            transition: color 0.2s, background 0.2s;
        }
        .navbar-nav a:hover { color: var(--text); background: rgba(255,255,255,0.05); }
        .navbar-nav a.active { color: var(--text); }
        .navbar-actions { display: flex; align-items: center; gap: 0.6rem; }

        /* ── Buttons ── */
        .btn {
            display: inline-flex; align-items: center; justify-content: center; gap: 0.4rem;
            padding: 0.55rem 1.2rem;
            border-radius: var(--radius);
            font-size: 0.875rem;
            font-weight: 600;
            font-family: inherit;
            cursor: pointer;
            border: none;
            transition: all 0.2s;
            text-decoration: none;
            white-space: nowrap;
        }
        .btn-ghost {
            background: transparent;
            color: var(--text-2);
        }
        .btn-ghost:hover { color: var(--text); background: rgba(255,255,255,0.05); }

        .btn-outline {
            background: transparent;
            color: var(--text);
            border: 1px solid var(--border-2);
        }
        .btn-outline:hover { border-color: var(--accent); color: var(--accent); }

        .btn-primary {
            background: linear-gradient(135deg, var(--accent), #8b5cf6);
            color: #fff;
            box-shadow: 0 4px 16px rgba(109,68,255,0.35);
        }
        .btn-primary:hover { transform: translateY(-1px); box-shadow: 0 6px 24px rgba(109,68,255,0.5); }
        .btn-primary:active { transform: translateY(0); }

        .btn-secondary {
            background: rgba(255,255,255,0.07);
            color: var(--text);
            border: 1px solid var(--border);
        }
        .btn-secondary:hover { background: rgba(255,255,255,0.12); }

        .btn-lg { padding: 0.8rem 1.8rem; font-size: 1rem; border-radius: 14px; }
        .btn-sm { padding: 0.35rem 0.8rem; font-size: 0.8rem; }

        .btn-success {
            background: linear-gradient(135deg, #059669, var(--accent-2));
            color: #fff;
        }

        .btn-danger {
            background: rgba(255,107,107,0.15);
            color: var(--accent-3);
            border: 1px solid rgba(255,107,107,0.25);
        }
        .btn-danger:hover { background: rgba(255,107,107,0.25); }

        /* ── Form Elements ── */
        .form-group { display: flex; flex-direction: column; gap: 0.4rem; }
        .form-label {
            font-size: 0.8rem;
            font-weight: 600;
            color: var(--text-2);
            text-transform: uppercase;
            letter-spacing: 0.06em;
        }
        .form-input {
            background: var(--bg-2);
            border: 1px solid var(--border);
            border-radius: var(--radius);
            padding: 0.7rem 1rem;
            color: var(--text);
            font-size: 0.9rem;
            font-family: inherit;
            outline: none;
            transition: border-color 0.2s, box-shadow 0.2s;
            width: 100%;
        }
        .form-input:focus { border-color: var(--accent); box-shadow: 0 0 0 3px rgba(109,68,255,0.15); }
        .form-input::placeholder { color: var(--text-3); }
        .form-input-error { border-color: rgba(255,107,107,0.6); box-shadow: 0 0 0 3px rgba(255,107,107,0.15); }
        .form-input-error:focus { border-color: var(--accent-3); box-shadow: 0 0 0 3px rgba(255,107,107,0.2); }
        .form-hint { font-size: 0.78rem; color: var(--text-3); }
        .form-error { font-size: 0.78rem; color: var(--accent-3); }

        /* ── Card ── */
        .card {
            background: var(--bg-2);
            border: 1px solid var(--border);
            border-radius: var(--radius-lg);
            padding: 1.5rem;
        }
        .card-lg { padding: 2rem; }
        .card-glow { box-shadow: var(--glow); }

        /* ── Badge ── */
        .badge {
            display: inline-flex; align-items: center; gap: 0.3rem;
            padding: 0.2rem 0.65rem;
            border-radius: 999px;
            font-size: 0.72rem;
            font-weight: 600;
            letter-spacing: 0.04em;
        }
        .badge-purple { background: rgba(109,68,255,0.15); color: #a78bfa; border: 1px solid rgba(109,68,255,0.25); }
        .badge-green  { background: rgba(0,212,170,0.12); color: #34d399; border: 1px solid rgba(0,212,170,0.25); }
        .badge-red    { background: rgba(255,107,107,0.12); color: #f87171; border: 1px solid rgba(255,107,107,0.2); }
        .badge-gray   { background: rgba(255,255,255,0.06); color: var(--text-2); border: 1px solid var(--border); }
        .badge-dot::before { content: ''; width: 6px; height: 6px; border-radius: 50%; background: currentColor; flex-shrink: 0; }

        /* ── Alert ── */
        .alert {
            padding: 0.85rem 1.1rem;
            border-radius: var(--radius);
            font-size: 0.875rem;
            display: flex; align-items: flex-start; gap: 0.6rem;
        }
        .alert-error   { background: rgba(255,107,107,0.1); border: 1px solid rgba(255,107,107,0.2); color: #f87171; }
        .alert-success { background: rgba(0,212,170,0.1); border: 1px solid rgba(0,212,170,0.2); color: #34d399; }
        .alert-info    { background: rgba(109,68,255,0.1); border: 1px solid rgba(109,68,255,0.2); color: #a78bfa; }

        /* ── Code ── */
        code, kbd {
            font-family: 'JetBrains Mono', monospace;
            font-size: 0.82em;
            background: rgba(255,255,255,0.07);
            padding: 0.15em 0.45em;
            border-radius: 5px;
            color: var(--accent-2);
        }
        pre {
            font-family: 'JetBrains Mono', monospace;
            background: var(--bg-3);
            border: 1px solid var(--border);
            border-radius: var(--radius);
            padding: 1.25rem;
            overflow-x: auto;
            font-size: 0.83rem;
            line-height: 1.7;
        }

        /* ── Divider ── */
        .divider {
            display: flex; align-items: center; gap: 0.75rem;
            color: var(--text-3); font-size: 0.78rem;
        }
        .divider::before, .divider::after {
            content: ''; flex: 1; height: 1px; background: var(--border);
        }

        /* ── Footer ── */
        .footer {
            border-top: 1px solid var(--border);
            padding: 2rem;
            color: var(--text-3);
            font-size: 0.78rem;
            display: flex; align-items: center; justify-content: space-between;
            flex-wrap: wrap; gap: 1rem;
        }
        .footer a { color: var(--text-2); text-decoration: none; transition: color 0.2s; }
        .footer a:hover { color: var(--text); }
        .footer-links { display: flex; gap: 1.5rem; }

        /* ── Utilities ── */
        .container { max-width: 1200px; margin: 0 auto; padding: 0 2rem; }
        .container-sm { max-width: 480px; margin: 0 auto; padding: 0 1.5rem; }
        .container-md { max-width: 720px; margin: 0 auto; padding: 0 1.5rem; }

        .text-gradient {
            background: linear-gradient(135deg, #fff 30%, var(--accent), var(--accent-2));
            -webkit-background-clip: text;
            -webkit-text-fill-color: transparent;
            background-clip: text;
        }

        .section { padding: 5rem 0; }
        .section-sm { padding: 3rem 0; }

        .grid-2 { display: grid; grid-template-columns: 1fr 1fr; gap: 1.5rem; }
        .grid-3 { display: grid; grid-template-columns: 1fr 1fr 1fr; gap: 1.5rem; }

        /* ── Mobile menu ── */
        .menu-toggle {
            display: none;
            background: transparent;
            border: 1px solid var(--border);
            border-radius: 8px;
            padding: 0.35rem 0.55rem;
            cursor: pointer;
            color: var(--text-2);
            flex-direction: column;
            gap: 4px;
            align-items: center;
            justify-content: center;
            flex-shrink: 0;
            transition: border-color 0.2s, color 0.2s;
        }
        .menu-toggle:hover { border-color: var(--border-2); color: var(--text); }
        .menu-toggle span {
            display: block; width: 16px; height: 1.5px;
            background: currentColor; border-radius: 1px;
        }
        @media (max-width: 768px) { .menu-toggle { display: flex; } }
        .mobile-menu {
            display: none;
            position: sticky; top: 64px; z-index: 99;
            background: rgba(7,11,20,0.98);
            backdrop-filter: blur(20px);
            border-bottom: 1px solid var(--border);
            padding: 0.5rem 1.5rem 1rem;
            flex-direction: column;
        }
        .mobile-menu.open { display: flex; }
        .mobile-menu a {
            padding: 0.65rem 0.25rem;
            color: var(--text-2);
            text-decoration: none;
            font-size: 0.9rem; font-weight: 500;
            border-bottom: 1px solid var(--border);
            transition: color 0.15s;
        }
        .mobile-menu a:last-child { border-bottom: none; }
        .mobile-menu a:hover { color: var(--text); }
        .mobile-menu .mobile-cta {
            margin-top: 0.75rem; padding: 0.65rem 1rem;
            text-align: center;
            background: linear-gradient(135deg, var(--accent), #8b5cf6);
            color: #fff !important; border-radius: var(--radius);
            font-weight: 600; border-bottom: none;
            box-shadow: 0 4px 16px rgba(109,68,255,0.25);
        }

        @media (max-width: 768px) {
            .navbar-nav { display: none; }
            .grid-2, .grid-3 { grid-template-columns: 1fr; }
            .container { padding: 0 1rem; }
            .section { padding: 3rem 0; }
        }

        /* ── Spinner ── */
        @keyframes spin { to { transform: rotate(360deg); } }
        .spinner {
            width: 18px; height: 18px;
            border: 2px solid rgba(255,255,255,0.2);
            border-top-color: #fff;
            border-radius: 50%;
            animation: spin 0.6s linear infinite;
        }

        /* ── Flash messages ── */
        .flash { position: fixed; top: 80px; right: 1.5rem; z-index: 999; display: flex; flex-direction: column; gap: 0.5rem; }
        .flash-item {
            padding: 0.75rem 1.1rem;
            border-radius: var(--radius);
            font-size: 0.85rem;
            font-weight: 500;
            animation: slideIn 0.3s ease;
            max-width: 360px;
        }
        .flash-success { background: rgba(0,212,170,0.15); border: 1px solid rgba(0,212,170,0.3); color: #34d399; }
        .flash-error   { background: rgba(255,107,107,0.15); border: 1px solid rgba(255,107,107,0.3); color: #f87171; }
        @keyframes slideIn { from { transform: translateX(20px); opacity: 0; } to { transform: translateX(0); opacity: 1; } }
    </style>

    @yield('head')
</head>
<body>

    <!-- Flash Messages -->
    <div class="flash" id="flash">
        @if(session('success'))
            <div class="flash-item flash-success">{{ session('success') }}</div>
        @endif
        @if(session('error'))
            <div class="flash-item flash-error">{{ session('error') }}</div>
        @endif
    </div>

    <!-- Navbar -->
    @yield('navbar')

    <!-- Main Content -->
    @yield('content')

    <!-- Footer -->
    @yield('footer')

    <script>
        // Auto-dismiss flash messages
        setTimeout(() => {
            const flash = document.getElementById('flash');
            if (flash) flash.style.opacity = '0';
        }, 4000);

        // Mobile menu toggle
        const menuToggle = document.getElementById('menu-toggle');
        const mobileMenu = document.getElementById('mobile-menu');
        if (menuToggle && mobileMenu) {
            menuToggle.addEventListener('click', () => {
                mobileMenu.classList.toggle('open');
            });
        }
    </script>

    @yield('scripts')
</body>
</html>

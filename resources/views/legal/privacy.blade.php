@extends('layouts.app')

@section('title', 'Privacy Policy — Veltrixia')
@section('meta_description', 'Veltrixia Privacy Policy — how we collect, use, and protect your personal data.')

@section('head')
<style>
    .legal-page {
        max-width: 780px;
        margin: 0 auto;
        padding: 5rem 2rem 6rem;
    }
    .legal-tag {
        display: inline-flex; align-items: center; gap: .4rem;
        font-family: 'JetBrains Mono', monospace; font-size: .68rem;
        color: rgba(109,68,255,0.9); letter-spacing: .12em; text-transform: uppercase;
        border: 1px solid rgba(109,68,255,0.2); border-radius: 3px;
        padding: .25rem .7rem; margin-bottom: 1.5rem;
    }
    .legal-title { font-size: clamp(1.8rem,4vw,2.8rem); font-weight: 900; letter-spacing: -.04em; color: #fff; margin-bottom: .5rem; }
    .legal-meta { font-size: .85rem; color: var(--text-2); margin-bottom: 3rem; border-bottom: 1px solid var(--border); padding-bottom: 2rem; }
    .legal-page h2 { font-size: 1.15rem; font-weight: 700; color: #fff; margin: 2.5rem 0 .8rem; }
    .legal-page h3 { font-size: 1rem; font-weight: 600; color: var(--text); margin: 1.75rem 0 .5rem; }
    .legal-page p { color: var(--text-2); line-height: 1.75; margin-bottom: 1rem; }
    .legal-page ul { color: var(--text-2); line-height: 1.75; padding-left: 1.5rem; margin-bottom: 1rem; }
    .legal-page ul li { margin-bottom: .4rem; }
    .legal-page a { color: var(--accent); text-decoration: none; }
    .legal-page a:hover { text-decoration: underline; }
    .legal-footer { margin-top: 4rem; padding: 2rem; background: var(--bg-2); border: 1px solid var(--border); border-radius: var(--radius); }
    .legal-footer p { color: var(--text-2); font-size: .9rem; margin: 0; }
    .page-footer { border-top: 1px solid var(--border); padding: 2rem; text-align: center; margin-top: 4rem; }
    .page-footer a { color: var(--text-2); font-size: .85rem; margin: 0 .75rem; text-decoration: none; }
    .page-footer a:hover { color: var(--text); }
</style>
@endsection

@section('content')
<div class="legal-page">

    <div class="legal-tag">Legal</div>
    <h1 class="legal-title">Privacy Policy</h1>
    <p class="legal-meta">Effective date: January 1, 2025 &nbsp;·&nbsp; Last updated: April 2026</p>

    <p>This Privacy Policy explains how Veltrixia ("we", "our", "us") collects, uses, and protects information about you when you use the Veltrixia vehicle data API, dashboard, and related services (collectively, "the Service").</p>

    <h2>1. Information We Collect</h2>

    <h3>Account information</h3>
    <p>When you create an account, we collect:</p>
    <ul>
        <li><strong>Name and email address</strong> — used for account identification, authentication, and transactional emails (email verification, billing receipts, usage warnings)</li>
        <li><strong>Password</strong> — stored as a bcrypt hash; we never store your plaintext password</li>
    </ul>

    <h3>Billing information</h3>
    <p>Paid plans are processed by <strong>Stripe</strong>. When you subscribe, Stripe collects and stores your payment card details directly. Veltrixia stores only Stripe customer IDs and subscription status references — we never see or store raw card numbers, CVVs, or full card data.</p>
    <p>Stripe's privacy practices are governed by the <a href="https://stripe.com/privacy" target="_blank" rel="noopener">Stripe Privacy Policy</a>.</p>

    <h3>API usage data</h3>
    <p>We log every authenticated API request including:</p>
    <ul>
        <li>Timestamp and endpoint called</li>
        <li>HTTP status code and response time</li>
        <li>API key identifier and associated account</li>
        <li>IP address of the requesting client</li>
    </ul>
    <p>This data is used for rate-limiting enforcement, usage quota tracking, abuse detection, and performance monitoring. Raw request logs are retained for 90 days, then deleted. Aggregated usage statistics (request counts per period) are retained for the life of the account.</p>

    <h3>Technical and session data</h3>
    <ul>
        <li><strong>Session cookies</strong> — encrypted session cookies are issued on login to maintain authenticated state in the dashboard. They expire when you close your browser or log out.</li>
        <li><strong>Browser information</strong> — standard HTTP headers (User-Agent, Accept-Language) are recorded in server logs for security and compatibility analysis.</li>
    </ul>

    <h2>2. How We Use Your Information</h2>
    <ul>
        <li>Provide and operate the Service (authentication, API key management, usage enforcement)</li>
        <li>Process billing and send payment receipts via Stripe</li>
        <li>Send transactional emails: email verification, password reset, usage warnings (80% of plan limit), payment success and failure notifications</li>
        <li>Detect and prevent abuse (rate-limit circumvention, credential stuffing, mass VIN enumeration)</li>
        <li>Improve service performance and reliability</li>
        <li>Comply with legal obligations</li>
    </ul>
    <p>We do not use your data for advertising, and we do not sell or share your personal information with third parties for their own marketing purposes.</p>

    <h2>3. Legal Basis for Processing (GDPR)</h2>
    <p>If you are located in the European Economic Area, our legal bases for processing personal data are:</p>
    <ul>
        <li><strong>Contract performance</strong> — processing necessary to provide the Service you subscribed to</li>
        <li><strong>Legitimate interests</strong> — security monitoring, abuse prevention, service improvement</li>
        <li><strong>Legal obligation</strong> — compliance with applicable laws and regulations</li>
    </ul>

    <h2>4. Cookies</h2>
    <p>We use only essential cookies required to operate the Service:</p>
    <ul>
        <li><code>veltrixia_session</code> — encrypted session cookie; required for dashboard authentication</li>
        <li><code>XSRF-TOKEN</code> — CSRF protection token for form submissions</li>
    </ul>
    <p>We do not use advertising cookies, tracking pixels, or third-party analytics SDKs.</p>

    <h2>5. Data Retention</h2>
    <ul>
        <li><strong>Account data</strong> — retained for the life of the account plus 30 days after deletion</li>
        <li><strong>Raw API request logs</strong> — 90 days</li>
        <li><strong>Aggregated usage statistics</strong> — life of account</li>
        <li><strong>Billing records</strong> — 7 years as required by financial regulations</li>
    </ul>

    <h2>6. Your Rights</h2>
    <p>Depending on your location, you may have the following rights regarding your personal data:</p>
    <ul>
        <li><strong>Access</strong> — request a copy of the personal data we hold about you</li>
        <li><strong>Correction</strong> — request correction of inaccurate data</li>
        <li><strong>Deletion</strong> — request deletion of your account and associated data (subject to retention requirements above)</li>
        <li><strong>Portability</strong> — receive your account data in a machine-readable format</li>
        <li><strong>Objection</strong> — object to processing based on legitimate interests</li>
        <li><strong>Restriction</strong> — request restriction of processing in certain circumstances</li>
    </ul>
    <p>To exercise any of these rights, contact us at <a href="mailto:dstoleoni@gmail.com">dstoleoni@gmail.com</a>. We will respond within 30 days.</p>
    <p>If you are in California, the CCPA grants you additional rights including the right to know what personal information is collected, the right to delete, and the right to opt-out of sale (note: we do not sell personal information).</p>

    <h2>7. Data Security</h2>
    <p>We implement industry-standard security measures including:</p>
    <ul>
        <li>TLS encryption for all data in transit</li>
        <li>Database encryption at rest</li>
        <li>Bcrypt hashing for passwords</li>
        <li>API keys stored as SHA-256 hashes (only the prefix is stored in plaintext for display)</li>
        <li>Regular security reviews of access controls and dependencies</li>
    </ul>
    <p>No method of transmission or storage is 100% secure. In the event of a data breach affecting your personal information, we will notify you as required by applicable law.</p>

    <h2>8. Third-Party Services</h2>
    <p>We use the following third-party services that may process data on our behalf:</p>
    <ul>
        <li><strong>Stripe</strong> — payment processing (<a href="https://stripe.com/privacy" target="_blank" rel="noopener">Privacy Policy</a>)</li>
    </ul>
    <p>All third-party processors are bound by data processing agreements and are prohibited from using your data for their own purposes.</p>

    <h2>9. International Transfers</h2>
    <p>If you access the Service from outside the country where our servers are located, your data may be transferred internationally. Where such transfers occur, we rely on appropriate safeguards such as Standard Contractual Clauses.</p>

    <h2>10. Children</h2>
    <p>The Service is not directed at children under 16. We do not knowingly collect personal data from children. If you believe we have inadvertently collected data from a minor, contact us and we will delete it promptly.</p>

    <h2>11. Changes to This Policy</h2>
    <p>We may update this Privacy Policy from time to time. Material changes will be communicated by email. The "last updated" date at the top of this page indicates when the most recent revision was made. Continued use of the Service after changes take effect constitutes acceptance of the updated policy.</p>

    <h2>12. Contact</h2>
    <p>Questions about this Privacy Policy or data practices? Contact us at <a href="mailto:dstoleoni@gmail.com">dstoleoni@gmail.com</a>.</p>

    <div class="legal-footer">
        <p>See also our <a href="{{ route('terms') }}">Terms of Service</a>.</p>
    </div>

</div>

<footer class="page-footer">
    <a href="{{ route('home') }}">Home</a>
    <a href="{{ route('pricing') }}">Pricing</a>
    <a href="{{ route('terms') }}">Terms</a>
    <a href="{{ route('login.page') }}">Login</a>
    <a href="{{ route('register.page') }}">Register</a>
    <span style="color:var(--text-3);font-size:.8rem;margin-left:1rem;">© {{ date('Y') }} Veltrixia. All rights reserved.</span>
</footer>
@endsection

@extends('layouts.app')

@section('title', 'Terms of Service — Veltrixia')
@section('meta_description', 'Veltrixia Terms of Service — the rules governing your use of the Veltrixia vehicle data API.')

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
    <h1 class="legal-title">Terms of Service</h1>
    <p class="legal-meta">Effective date: January 1, 2025 &nbsp;·&nbsp; Last updated: April 2026</p>

    <p>These Terms of Service ("Terms") govern your access to and use of the Veltrixia vehicle data API, dashboard, and related services (collectively, "the Service"). By creating an account or making any use of the Service, you agree to be bound by these Terms.</p>

    <h2>1. The Service</h2>
    <p>Veltrixia provides a REST API delivering structured data about vehicles — including make, model, trim, engine specifications, and VIN decoding with confidence scoring. The catalog contains data on 55,000+ vehicle configurations sourced from publicly available and commercially licensed datasets.</p>
    <p>The Service is intended for integration into software applications, research tools, and internal business workflows. Resale of raw API responses as a standalone data product is not permitted without a written enterprise licence.</p>

    <h2>2. Account Registration and Verification</h2>
    <p>You must provide accurate information when registering. Each account corresponds to one individual or legal entity. You are responsible for keeping your credentials confidential.</p>
    <p>Email verification is required before creating API keys. Verification emails are sent immediately after registration; check your spam folder if the email does not arrive within a few minutes.</p>

    <h2>3. API Keys and Authentication</h2>
    <p>All authenticated API requests require a valid API key sent via the <code>X-API-Key</code> header. Your plan determines how many keys you may create simultaneously.</p>
    <ul>
        <li><strong>Free plan:</strong> 1 key</li>
        <li><strong>Basic plan:</strong> 2 keys</li>
        <li><strong>Pro plan:</strong> 3 keys</li>
        <li><strong>Premium plan:</strong> 5 keys</li>
    </ul>
    <p>You must not share API keys publicly, embed them in client-side code, or distribute them to third parties. Veltrixia may revoke any key that it reasonably suspects is being misused.</p>

    <h2>4. Usage Limits and Rate Limiting</h2>
    <p>Each plan carries per-minute and per-billing-period request limits for both vehicle data queries and VIN decode lookups. Exceeding a limit returns HTTP 429. Limits reset at the start of each billing period (calendar month for paid plans).</p>
    <p>Automated abuse — including crawling the full catalog, mass VIN enumeration, or circumventing rate limits through multiple accounts — is prohibited and may result in immediate account termination.</p>

    <h2>5. Billing and Subscriptions</h2>
    <p>Paid plans are billed monthly in advance through Stripe. All prices are listed in USD excluding applicable taxes.</p>
    <ul>
        <li>Subscriptions renew automatically unless cancelled before the next billing date.</li>
        <li>Upgrades take effect immediately; you are charged a prorated amount for the remainder of the current period.</li>
        <li>Downgrades take effect at the end of the current billing period.</li>
        <li>Cancellations take effect at the end of the current billing period; no partial-month refunds are issued.</li>
    </ul>
    <p>If a payment fails, your account enters a grace period. Continued failure results in suspension until payment is updated.</p>

    <h2>6. VIN Decode Accuracy</h2>
    <p>VIN decode is performed using an offline heuristic engine. Every response includes a numeric <code>confidence</code> score (0.0&ndash;1.0) and a <code>meta.status</code> field with one of three values: <code>high_confidence</code> (strong match, score &ge; 0.65), <code>candidates</code> (multiple plausible matches returned as a ranked list), or <code>unresolved</code> (no catalog match found).</p>
    <p>Results with <code>status: candidates</code> or a confidence score below 0.65 should be treated as indicative rather than authoritative. Make identification is reliable across all status levels; model and generation accuracy is lower for <code>candidates</code> results, particularly for BMW, Mercedes-Benz Sprinter, Renault, and Skoda vehicles.</p>
    <p>Veltrixia makes no warranty that VIN decode results are accurate, complete, or suitable for safety-critical decisions such as insurance underwriting, vehicle purchase, or regulatory compliance. Always verify with the vehicle's manufacturer or official registration records for high-stakes use cases. See our <a href="/docs/vin-accuracy">VIN Accuracy Limitations</a> document for known weak families and improvement status.</p>

    <h2>7. Data Accuracy</h2>
    <p>Vehicle catalog data is compiled from multiple sources and updated periodically. Veltrixia does not guarantee that specifications, availability information, or any other catalog data are free from errors. The Service is provided "as is" for informational and development purposes.</p>

    <h2>8. Intellectual Property</h2>
    <p>The Veltrixia platform, API design, documentation, and underlying software are proprietary to Veltrixia. Raw facts (e.g., engine displacement, vehicle weight) are not subject to copyright, but the structured compilation, formatting, and enrichment of data in our responses are.</p>
    <p>You retain ownership of any applications or software you build using the API.</p>

    <h2>9. Prohibited Uses</h2>
    <ul>
        <li>Reselling API responses as a competing data feed</li>
        <li>Systematic scraping intended to replicate the full vehicle catalog</li>
        <li>Using the Service to facilitate illegal activity</li>
        <li>Creating multiple free accounts to circumvent usage limits</li>
        <li>Attempting to reverse-engineer, decompile, or disassemble the Service</li>
    </ul>

    <h2>10. Termination</h2>
    <p>You may close your account at any time from the dashboard or by contacting support. Veltrixia may suspend or terminate accounts that violate these Terms, with or without notice, at its discretion.</p>
    <p>Upon termination, your API keys are revoked immediately. Data associated with your account is retained for 30 days in case of accidental deletion, then permanently deleted.</p>

    <h2>11. Disclaimer of Warranties</h2>
    <p>The Service is provided "as is" and "as available" without warranty of any kind, express or implied, including but not limited to warranties of merchantability, fitness for a particular purpose, or non-infringement. Veltrixia does not warrant that the Service will be uninterrupted, error-free, or free of harmful components.</p>

    <h2>12. Limitation of Liability</h2>
    <p>To the maximum extent permitted by applicable law, Veltrixia's total liability to you for any claim arising out of or relating to these Terms or the Service shall not exceed the amount you paid to Veltrixia in the twelve months preceding the claim. In no event shall Veltrixia be liable for indirect, incidental, special, consequential, or punitive damages.</p>

    <h2>13. Changes to These Terms</h2>
    <p>Veltrixia may update these Terms from time to time. Material changes will be communicated by email to the address on your account. Continued use of the Service after the effective date of revised Terms constitutes acceptance.</p>

    <h2>14. Governing Law</h2>
    <p>These Terms are governed by and construed in accordance with applicable law. Any dispute that cannot be resolved informally shall be submitted to binding arbitration on an individual basis.</p>

    <h2>15. Contact</h2>
    <p>Questions about these Terms? Contact us at <a href="mailto:dstoleoni@gmail.com">dstoleoni@gmail.com</a>.</p>

    <div class="legal-footer">
        <p>By using Veltrixia you confirm that you have read, understood, and agree to these Terms of Service. See also our <a href="{{ route('privacy') }}">Privacy Policy</a>.</p>
    </div>

</div>

<footer class="page-footer">
    <a href="{{ route('home') }}">Home</a>
    <a href="{{ route('pricing') }}">Pricing</a>
    <a href="{{ route('privacy') }}">Privacy</a>
    <a href="{{ route('login.page') }}">Login</a>
    <a href="{{ route('register.page') }}">Register</a>
    <span style="color:var(--text-3);font-size:.8rem;margin-left:1rem;">© {{ date('Y') }} Veltrixia. All rights reserved.</span>
</footer>
@endsection

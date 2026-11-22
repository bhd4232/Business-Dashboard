<?php

/*
| Switches for the hardening steps that depend on how the site is deployed.
| Every default keeps today's behaviour, so nothing changes until the owner
| sets the matching environment variable (see .env.production.example).
*/

return [

    // Cloudflare's proxy (orange cloud) is in front of the site: take the visitor's
    // real IP from `CF-Connecting-IP`, but only for a request that really came
    // through a Cloudflare address (App\Http\Middleware\TrustCloudflareClientIp).
    // Turn it on at the same time as the proxy; see docs/deployment.md.
    'cloudflare_proxy' => (bool) env('CLOUDFLARE_PROXY', false),

    // HSTS `includeSubDomains`: only safe once EVERY subdomain, company and
    // reseller domain included, answers over HTTPS (audit SEC-20).
    'hsts_include_subdomains' => (bool) env('HSTS_INCLUDE_SUBDOMAINS', false),

    // Every staff member must set up an authenticator app before using the
    // admin, office and trade panels (audit SEC-13). Off: it stays optional.
    'staff_two_factor_required' => (bool) env('STAFF_TWO_FACTOR_REQUIRED', false),

    // Most website chat messages one company can send per day, across all
    // visitors (audit SEC-15). Raise it for a very busy store.
    'support_chat_website_messages_per_day_per_company' => (int) env('SUPPORT_CHAT_WEBSITE_MESSAGES_PER_DAY', 2000),

    // A query that runs before any company was chosen returns nothing instead of
    // every company's rows (audit SEC-18). The whole test suite passes with it on and
    // off; it stays off until the owner turns it on (see .env.production.example).
    'company_scope_fail_closed' => (bool) env('COMPANY_SCOPE_FAIL_CLOSED', false),

];

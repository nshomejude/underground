<?php

declare(strict_types=1);

/*
|--------------------------------------------------------------------------
| Member API (API as a product)
|--------------------------------------------------------------------------
| STAND-IN NOTE: the shared core owns this file (scope catalogue, tier caps). The keys
| `quotas`, `webhooks` and `max_keys_per_member` below belong to the API product layer
| (metering, webhooks, key management) and must be merged into the core's version.
*/

return [

    // Scope catalogue: scope => description (shown in the key-management UI and the developer docs).
    'scopes' => [
        'directory:read' => 'Read the member directory',
        'profile:read' => 'Read your own profile',
        'profile:write' => 'Update your own profile',
        'connections:read' => 'Read your connections',
        'connections:write' => 'Send, answer and withdraw connection requests',
        'messages:read' => 'Read your conversations',
        'messages:write' => 'Send messages to your connections',
        'motions:read' => 'Read motions and results',
        'motions:vote' => 'Cast votes on motions',
        'verification:read' => 'Read your verification status',
        'plans:read' => 'Read membership plans and your change requests',
        'webhooks:manage' => 'Manage webhook endpoints',
    ],

    // Requests per minute by tier slug (stand-in for the core's 'api-tier' limiter).
    'rate_per_minute' => [
        'sovereign-partner' => 600,
        'principal-circle' => 300,
        'corporate-affiliate' => 120,
    ],

    // Monthly request quota by tier slug. Enforced by the `api.meter` middleware (HTTP 429 problem+json).
    'quotas' => [
        'sovereign-partner' => (int) env('API_QUOTA_SOVEREIGN', 1_000_000),
        'principal-circle' => (int) env('API_QUOTA_PRINCIPAL', 250_000),
        'corporate-affiliate' => (int) env('API_QUOTA_AFFILIATE', 50_000),
        'default' => 10_000,
    ],

    'max_keys_per_member' => 10,

    // Webhooks: which domain events a member may subscribe to, and the scope that entitles them to it.
    'webhooks' => [
        'events' => [
            'verification.submitted.v1' => 'verification:read',
            'verification.identity.verified.v1' => 'verification:read',
            'verification.company.verified.v1' => 'verification:read',
            'verification.rejected.v1' => 'verification:read',
        ],
        'timeout_seconds' => 10,
        'max_attempts' => 6,
        // Backoff in seconds before attempt N+1 (attempt N failed): 1 min, 5 min, 30 min, 2 h, 6 h.
        'backoff' => [60, 300, 1800, 7200, 21600],
        'max_endpoints_per_member' => 5,
        // https is mandatory outside local/testing; private and loopback addresses are always refused in production.
        'require_https' => env('API_WEBHOOKS_REQUIRE_HTTPS', null),
    ],
];

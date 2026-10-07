<?php

declare(strict_types=1);

/*
|--------------------------------------------------------------------------
| Member API configuration
|--------------------------------------------------------------------------
*/

return [

    // Scope catalogue: every scope an API key may carry, with a human description.
    'scopes' => [
        'directory:read' => 'Search and read the member directory',
        'profile:read' => 'Read your member profile',
        'profile:write' => 'Update your member profile',
        'connections:read' => 'Read your connections and requests',
        'connections:write' => 'Send, respond to and remove connection requests',
        'messages:read' => 'Read your conversations and messages',
        'messages:write' => 'Send messages and report conversations',
        'motions:read' => 'Read motions and results',
        'motions:vote' => 'Cast votes on motions',
        'motions:create' => 'Open motions for a vote',
        'verification:read' => 'Read your verification status',
        'plans:read' => 'Read your membership plan and plan requests',
        'plans:write' => 'Request plan changes',
        'webhooks:manage' => 'Manage webhook endpoints and subscriptions',
    ],

    // Scopes granted at each tier rank (network.tier_ranks); a rank gets its own list
    // plus every lower rank's. Rank 0 (not an approved member) gets nothing.
    'tier_scopes' => [
        1 => [
            'directory:read', 'profile:read', 'profile:write', 'connections:read', 'messages:read',
            'motions:read', 'motions:vote', 'verification:read', 'plans:read', 'plans:write',
        ],
        2 => ['connections:write', 'messages:write', 'webhooks:manage'],
        3 => ['motions:create'],
    ],

    // Scopes that need an identity-verified member regardless of tier
    // (mirrors the MemberAccess rules for connecting, messaging and voting).
    'identity_verified_scopes' => [
        'connections:write', 'messages:write', 'motions:vote', 'motions:create',
    ],

    // Requests per minute per API key, by tier rank. 'guest' applies per IP to unauthenticated calls.
    'rate_limits' => [
        'guest' => 30,
        1 => 60,
        2 => 300,
        3 => 1200,
    ],

    // Monthly request quota per tier rank (enforced by the metering step, not by core).
    'monthly_quota' => [
        1 => 50_000,
        2 => 500_000,
        3 => 5_000_000,
    ],

    // Base URI for RFC 7807 problem "type" identifiers.
    'problem_base_uri' => env('API_PROBLEM_BASE_URI', rtrim((string) env('APP_URL', 'http://localhost'), '/').'/problems'),

    'openapi' => [
        'title' => 'FECAPME API',
        'version' => '1.0.0',
        'description' => 'Member and public API of the FECAPME platform.',
    ],

    'cursor' => [
        'default_limit' => 25,
        'max_limit' => 100,
    ],

    // API product layer (key management, webhooks).
    'max_keys_per_member' => 10,

    // Webhooks: event type => the scope that entitles a member to receive it.
    'webhooks' => [
        'events' => [
            'verification.submitted.v1' => 'verification:read',
            'verification.identity.verified.v1' => 'verification:read',
            'verification.company.verified.v1' => 'verification:read',
            'verification.rejected.v1' => 'verification:read',
        ],
        'timeout_seconds' => 10,
        'max_attempts' => 6,
        // Also send the pre-rename X-FECAPME-* headers (same values as X-FECAPME-*)
        // so existing receivers keep verifying. Deprecated: set to false once integrators
        // have moved to the X-FECAPME-* names.
        'legacy_headers' => (bool) env('WEBHOOKS_LEGACY_HEADERS', true),
        // Seconds to wait after the 1st, 2nd, ... failed attempt (exponential).
        'backoff' => [60, 300, 1800, 7200, 21600],
        'max_endpoints_per_member' => 5,
        // null = https required only in production. Private/loopback targets are always refused.
        'require_https' => env('API_WEBHOOKS_REQUIRE_HTTPS', null),
    ],
];

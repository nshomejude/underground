<?php

declare(strict_types=1);

/*
|--------------------------------------------------------------------------
| Matchmaking, B2B opportunities and deal pipeline
|--------------------------------------------------------------------------
| Scoring weights are config so they can be tuned from the match quality
| report (/admin/network/analytics) without a code change. Every weight is
| the number of points (on a 0-100 scale) the signal adds.
*/

return [

    // Member-to-member suggestions (Domain\Network\Matching\MatchScorer).
    'member_weights' => [
        'one_shared_sector' => (int) env('MATCH_W_ONE_SECTOR', 24),
        'two_shared_sectors' => (int) env('MATCH_W_TWO_SECTORS', 34),
        'many_shared_sectors' => (int) env('MATCH_W_MANY_SECTORS', 40),
        'complementary_roles' => (int) env('MATCH_W_ROLES', 20),
        'they_supply_what_you_seek' => (int) env('MATCH_W_SEEK', 15),
        'you_offer_what_they_seek' => (int) env('MATCH_W_OFFER', 8),
        'mutual' => (int) env('MATCH_W_MUTUAL', 4),
        'same_country' => (int) env('MATCH_W_COUNTRY', 8),
        'same_city' => (int) env('MATCH_W_CITY', 3),
        'both_open' => (int) env('MATCH_W_OPEN', 7),
        'adjacent_tier' => (int) env('MATCH_W_TIER', 5),
    ],

    // Opportunity-to-company matching (Domain\Network\Opportunities\OpportunityMatcher).
    'opportunity_weights' => [
        'per_shared_sector' => (int) env('OPP_W_SECTOR', 20),
        'max_sector' => (int) env('OPP_W_SECTOR_MAX', 40),
        'wanted_role' => (int) env('OPP_W_ROLE', 25),
        'type_fit' => (int) env('OPP_W_TYPE', 15),
        'same_region' => (int) env('OPP_W_REGION', 12),
        'open_to_collaboration' => (int) env('OPP_W_OPEN', 8),
    ],

    // Score bands used by analytics and feedback (inclusive lower bounds).
    'score_bands' => [
        'high' => 70,
        'medium' => 40,
    ],

    // Record which matches were shown (feeds the funnel).
    'log_impressions' => (bool) env('MATCH_LOG_IMPRESSIONS', true),

    // Impressions older than this many days are pruned by `matchmaking:prune-impressions`.
    'impression_retention_days' => (int) env('MATCH_IMPRESSION_RETENTION_DAYS', 400),

    'default_currency' => env('OPPORTUNITY_DEFAULT_CURRENCY', 'XAF'),

    'currencies' => ['XAF', 'XOF', 'EUR', 'USD', 'GBP', 'NGN', 'CNY'],
];

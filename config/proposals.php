<?php

declare(strict_types=1);

return [
    // Co-signatures from members in good standing that move a submitted proposal to secretariat review.
    // The site_settings.proposal_support_threshold column, when set, overrides this.
    'support_threshold' => (int) env('PROPOSAL_SUPPORT_THRESHOLD', 10),

    // Member reports that hide a comment pending moderation (0 disables automatic hiding).
    'auto_hide_reports' => (int) env('PROPOSAL_COMMENT_AUTO_HIDE_REPORTS', 3),

    // Defaults for the motion created when a proposal is put to the vote (the admin can override them).
    'motion_defaults' => [
        'kind' => 'decision',
        'min_tier_rank' => (int) env('PROPOSAL_MOTION_MIN_TIER_RANK', 1),
        'quorum' => (int) env('PROPOSAL_MOTION_QUORUM', 10),
        'pass_threshold' => 50,
        'show_results' => 'after_close',
        'voting_days' => (int) env('PROPOSAL_MOTION_VOTING_DAYS', 14),
    ],
];

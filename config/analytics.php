<?php

declare(strict_types=1);

/*
|--------------------------------------------------------------------------
| Analytics (ERP): rollups, dashboards and the public transparency page
|--------------------------------------------------------------------------
*/

return [

    // Public buckets (tier, sector, region) with fewer members than this are suppressed (k-anonymity).
    'k_anonymity' => (int) env('ANALYTICS_K_ANONYMITY', 5),

    // Reporting currency: money metrics in other currencies are kept but not summed into dashboards.
    'currency' => env('ANALYTICS_CURRENCY', 'XAF'),

    // Longest date range a dashboard or API call may ask for, in days.
    'max_range_days' => 366,

    // Days rebuilt by the nightly `analytics:rollup` (yesterday and the days before it, to absorb late data).
    'rollup_lookback_days' => (int) env('ANALYTICS_ROLLUP_LOOKBACK_DAYS', 3),

    // City (lowercase, accents stripped) => Cameroon region, used to place members from their profile city.
    'cameroon_regions' => [
        'Adamawa' => ['ngaoundere', 'meiganga', 'tibati', 'banyo', 'tignere'],
        'Centre' => ['yaounde', 'mbalmayo', 'obala', 'bafia', 'eseka', 'nanga-eboko', 'monatele', 'akonolinga'],
        'East' => ['bertoua', 'batouri', 'abong-mbang', 'yokadouma', 'belabo'],
        'Far North' => ['maroua', 'kousseri', 'mokolo', 'mora', 'yagoua', 'kaele'],
        'Littoral' => ['douala', 'nkongsamba', 'edea', 'loum', 'manjo', 'yabassi', 'mbanga'],
        'North' => ['garoua', 'guider', 'poli', 'tchollire', 'pitoa'],
        'Northwest' => ['bamenda', 'kumbo', 'wum', 'ndop', 'nkambe', 'mbengwi'],
        'South' => ['ebolowa', 'kribi', 'sangmelima', 'ambam', 'campo'],
        'Southwest' => ['buea', 'limbe', 'kumba', 'tiko', 'mamfe', 'mundemba'],
        'West' => ['bafoussam', 'dschang', 'foumban', 'mbouda', 'bafang', 'bangangte', 'baham'],
    ],

    // Outbox event type => [metric, bucket payload key|null, amount payload key|null].
    // These feed analytics_daily_events, so no other context's tables are ever read.
    'event_metrics' => [
        'payments.payment.succeeded.v1' => ['payments.succeeded', 'channel', 'amount_minor'],
        'payments.payment.failed.v1' => ['payments.failed', 'channel', 'amount_minor'],
        'payments.payment.refunded.v1' => ['payments.refunded', 'channel', 'refunded_amount_minor'],
        'dues.invoice.issued.v1' => ['dues.issued', null, 'amount_minor'],
        'dues.invoice.paid.v1' => ['dues.paid', null, 'amount_minor'],
        'plans.subscription.activated.v1' => ['plans.activated', 'plan_id', 'amount_minor'],
        'projects.contribution.confirmed.v1' => ['projects.contributions', 'project_id', 'amount_minor'],
        'projects.expense.recorded.v1' => ['projects.expenses', 'project_id', 'amount_minor'],
        'companies.company.registered.v1' => ['companies.registered', 'region', null],
        'benefits.voucher.claimed.v1' => ['benefits.claimed', 'benefit_id', null],
        'benefits.voucher.redeemed.v1' => ['benefits.redeemed', 'benefit_id', null],
        'network.opportunity.created.v1' => ['network.opportunities', null, null],
        'governance.proposal.submitted.v1' => ['governance.proposals', null, null],
        'petitions.petition.signed.v1' => ['petitions.signatures', 'petition_id', null],
        // Contexts merged after the analytics agent (integration).
        'dues.invoice.waived.v1' => ['dues.waived', null, null],
        'fees.registration.paid.v1' => ['fees.registration_paid', null, 'amount_minor'],
        'printing.request.paid.v1' => ['printing.paid', 'fee_code', 'amount_minor'],
        'companies.financials.submitted.v1' => ['companies.financials_submitted', null, null],
        'investment.opportunity.published.v1' => ['investment.rounds_published', 'instrument', 'amount_sought_minor'],
        'investment.interest.expressed.v1' => ['investment.interests', null, null],
        'governance.proposal.promoted.v1' => ['governance.proposals_promoted', null, null],
        'governance.vote.cast.v1' => ['governance.votes', null, null],
        'petitions.petition.opened.v1' => ['petitions.opened', null, null],
        'petitions.certificate.issued.v1' => ['petitions.certificates', null, null],
        'network.opportunity.responded.v1' => ['network.opportunity_responses', null, null],
        'network.connection.accepted.v1' => ['network.connections', null, null],
        'verification.identity.verified.v1' => ['verification.identities', null, null],
        'verification.company.verified.v1' => ['verification.companies', null, null],
        'revenue_share.settlement.recorded.v1' => ['revenue_share.settlements', 'beneficiary', 'amount_minor'],
    ],
];

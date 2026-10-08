<?php

declare(strict_types=1);

/*
|--------------------------------------------------------------------------
| Admin navigation
|--------------------------------------------------------------------------
| Rendered by resources/views/components/admin/sidebar-nav.blade.php.
| Each item: label, route (route name), group, optional icon, optional
| pattern (routeIs pattern for the active state; defaults to the route's
| prefix + '*') and optional gate (ability the user must have).
| Items whose route is not registered are hidden, so a context can be
| disabled without editing this file. Contexts may still append items from
| their provider's boot() with config(['admin.nav' => [...]]).
*/

return [

    'groups' => ['Overview', 'Membership', 'Companies & Investment', 'Governance', 'Network', 'Projects', 'Finance', 'Revenue share', 'Content', 'System'],

    'nav' => [
        ['group' => 'Overview', 'label' => 'Dashboard', 'route' => 'admin.index', 'pattern' => 'admin.index', 'icon' => 'home'],

        ['group' => 'Membership', 'label' => 'Applications', 'route' => 'admin.applications.index', 'icon' => 'briefcase'],
        ['group' => 'Membership', 'label' => 'Members', 'route' => 'admin.members.index', 'icon' => 'users'],
        ['group' => 'Membership', 'label' => 'Inquiries', 'route' => 'admin.inquiries.index', 'icon' => 'lock'],
        ['group' => 'Membership', 'label' => 'Users', 'route' => 'admin.users.index', 'icon' => 'user'],

        ['group' => 'Content', 'label' => 'Insights', 'route' => 'admin.insights.index', 'icon' => 'newspaper'],
        ['group' => 'Content', 'label' => 'Capabilities', 'route' => 'admin.capabilities.index', 'icon' => 'gem'],
        ['group' => 'Content', 'label' => 'Sectors', 'route' => 'admin.sectors.index', 'icon' => 'globe'],
        ['group' => 'Content', 'label' => 'Metrics', 'route' => 'admin.metrics.index', 'icon' => 'target'],
        ['group' => 'Content', 'label' => 'Engagement Models', 'route' => 'admin.engagement-models.index', 'icon' => 'handshake'],
        ['group' => 'Content', 'label' => 'Pillars', 'route' => 'admin.pillars.index', 'icon' => 'landmark'],
        ['group' => 'Content', 'label' => 'Membership Tiers', 'route' => 'admin.membership-tiers.index', 'icon' => 'flag'],
        ['group' => 'Content', 'label' => 'Team', 'route' => 'admin.team.index', 'icon' => 'users'],
        ['group' => 'Content', 'label' => 'Partners', 'route' => 'admin.partners.index', 'icon' => 'building-2'],
        ['group' => 'Content', 'label' => 'Portfolio', 'route' => 'admin.portfolio.index', 'icon' => 'check-circle'],
        ['group' => 'Projects', 'label' => 'Projects & transparency', 'route' => 'admin.projects.index', 'icon' => 'rotate-cw'],
        ['group' => 'Content', 'label' => 'Events', 'route' => 'admin.events.index', 'icon' => 'clock'],

        ['group' => 'Membership', 'label' => 'Verifications', 'route' => 'admin.verifications.index', 'icon' => 'fingerprint'],
        ['group' => 'Network', 'label' => 'Connections', 'route' => 'admin.network.index', 'pattern' => 'admin.network.index', 'icon' => 'users'],
        ['group' => 'Network', 'label' => 'Network analytics', 'route' => 'admin.network.analytics', 'pattern' => 'admin.network.analytics*', 'icon' => 'target'],
        ['group' => 'Companies & Investment', 'label' => 'Companies', 'route' => 'admin.companies.index', 'icon' => 'building-2'],
        ['group' => 'Companies & Investment', 'label' => 'Investments', 'route' => 'admin.investments.index', 'icon' => 'gem'],

        ['group' => 'Membership', 'label' => 'Membership Plans', 'route' => 'admin.plans.index', 'icon' => 'gem'],
        ['group' => 'Membership', 'label' => 'Plan Requests', 'route' => 'admin.plan-requests.index', 'icon' => 'credit-card'],
        ['group' => 'Membership', 'label' => 'Dues', 'route' => 'admin.dues.index', 'icon' => 'credit-card'],
        ['group' => 'Membership', 'label' => 'Fees', 'route' => 'admin.fees.index', 'icon' => 'coins'],
        ['group' => 'Membership', 'label' => 'Print requests', 'route' => 'admin.print-requests.index', 'icon' => 'library'],

        ['group' => 'Governance', 'label' => 'Motions', 'route' => 'admin.motions.index', 'icon' => 'check-circle'],
        ['group' => 'Governance', 'label' => 'Proposals', 'route' => 'admin.proposals.index', 'icon' => 'file-text'],
        ['group' => 'Governance', 'label' => 'Petitions', 'route' => 'admin.petitions.index', 'icon' => 'flag'],

        ['group' => 'Membership', 'label' => 'Benefits', 'route' => 'admin.benefits.index', 'pattern' => 'admin.benefits.index', 'icon' => 'gem'],
        ['group' => 'Membership', 'label' => 'Benefit partners', 'route' => 'admin.benefit-partners.index', 'icon' => 'handshake'],
        ['group' => 'Membership', 'label' => 'Benefits report', 'route' => 'admin.benefits.report', 'pattern' => 'admin.benefits.report*', 'icon' => 'newspaper'],
        ['group' => 'Membership', 'label' => 'Redeem voucher', 'route' => 'admin.benefits.redeem', 'pattern' => 'admin.benefits.redeem*', 'icon' => 'check-circle'],

        ['group' => 'Finance', 'label' => 'Accounting', 'route' => 'admin.finance.dashboard', 'pattern' => ['admin.finance.*', '!admin.finance.revenue-share.*'], 'icon' => 'landmark', 'gate' => 'finance'],
        ['group' => 'Finance', 'label' => 'Payments', 'route' => 'admin.payments.index', 'pattern' => ['admin.payments.*', '!admin.payments.reconciliation*'], 'icon' => 'credit-card', 'gate' => 'finance'],
        ['group' => 'Finance', 'label' => 'Reconciliation', 'route' => 'admin.payments.reconciliation', 'pattern' => 'admin.payments.reconciliation*', 'icon' => 'rotate-cw', 'gate' => 'finance'],
        ['group' => 'Companies & Investment', 'label' => 'Company financials', 'route' => 'admin.financials.index', 'icon' => 'target', 'gate' => 'finance'],
        ['group' => 'Revenue share', 'label' => 'Revenue share', 'route' => 'admin.finance.revenue-share.index', 'pattern' => 'admin.finance.revenue-share.*', 'icon' => 'handshake', 'gate' => 'finance'],
        ['group' => 'Revenue share', 'label' => 'Operator revenue share', 'route' => 'operator.revenue-share.index', 'pattern' => 'operator.revenue-share.*', 'icon' => 'building-2', 'gate' => 'revenue-share.operator'],

        ['group' => 'Overview', 'label' => 'Analytics', 'route' => 'admin.analytics.index', 'icon' => 'target'],

        ['group' => 'System', 'label' => 'Configuration', 'route' => 'admin.settings.edit', 'pattern' => 'admin.settings.*', 'icon' => 'sliders-horizontal'],
        ['group' => 'Content', 'label' => 'Public statistics', 'route' => 'admin.public-statistics.edit', 'pattern' => 'admin.public-statistics.*', 'icon' => 'chart-column'],
        ['group' => 'Content', 'label' => 'Media library', 'route' => 'admin.media.index', 'pattern' => 'admin.media.*', 'icon' => 'camera'],
        ['group' => 'System', 'label' => 'Queues', 'route' => 'horizon.index', 'pattern' => 'horizon.*', 'icon' => 'sliders-horizontal', 'gate' => 'viewHorizon'],
        ['group' => 'System', 'label' => 'Narrative', 'route' => 'admin.narrative.edit', 'pattern' => 'admin.narrative.*', 'icon' => 'library'],
    ],

    /*
    | Top-bar "+ Create" menu: key (label in lang admin_member.create.*) => route.
    | Unregistered routes are skipped.
    */
    'quick_create' => [
        'communique' => 'admin.insights.create',
        'event' => 'admin.events.create',
        'programme' => 'admin.projects.create',
        'plan' => 'admin.plans.create',
        'tier' => 'admin.membership-tiers.create',
    ],

    /*
    | Region slug (config/companies.php) => FECAPME regional office shown on the
    | member record. A region without an office is shown as such.
    */
    'regional_offices' => [
        'adamawa' => 'Ngaoundéré',
        'centre' => 'Yaoundé',
        'east' => 'Bertoua',
        'far-north' => 'Maroua',
        'littoral' => 'Douala',
        'north' => 'Garoua',
        'northwest' => 'Bamenda',
        'south' => 'Ebolowa',
        'southwest' => 'Buea',
        'west' => 'Bafoussam',
    ],
];

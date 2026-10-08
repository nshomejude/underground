<?php

/*
|--------------------------------------------------------------------------
| One-click demo login (DEV ONLY)
|--------------------------------------------------------------------------
| Shows a "Demo accounts" panel on /login that signs in as a seeded demo user
| with one click. The route only exists when APP_ENV=local AND DEMO_LOGIN=true,
| and it only answers requests from this machine (127.0.0.1 / ::1). Accounts
| are seeded by AdminUserSeeder, MembershipAccountDemoSeeder, DemoDataSeeder
| and DemoAccountsSeeder. Never enable outside a developer machine.
*/

return [
    'enabled' => (bool) env('DEMO_LOGIN', false),

    // email => [label, description, landing route, icon]
    'accounts' => [
        'admin@fecapme.example' => ['Super admin (finance)', 'Full administration incl. finance, accounting, revenue share', 'admin.index', 'shield-check'],
        'staff@fecapme.example' => ['Staff admin', 'Administration without finance access', 'admin.index', 'shield'],
        'demo.owner@fecapme.example' => ['Company owner', 'Approved member who owns a company (Standard Company)', 'account.show', 'factory'],
        'demo.member@fecapme.example' => ['Member', 'Approved member of a company', 'account.show', 'user'],
        'demo.investor@fecapme.example' => ['Investor', 'Approved investor (Institutional Partner)', 'investments.index', 'trending-up'],
        'demo.operator@fecapme.example' => ['Opesware operator', 'Read-only revenue-share view for Opesware', 'operator.revenue-share.index', 'chart-column'],
        'demo.partner@fecapme.example' => ['Benefit partner', 'Partner counter that redeems member vouchers', 'partner.vouchers.redeem', 'gift'],
        'approved.member@fecapme.example' => ['Approved member (no company)', 'Approved individual membership', 'account.show', 'id-card'],
        'pending.member@fecapme.example' => ['Pending applicant', 'Application still under review', 'account.show', 'clock'],
    ],
];

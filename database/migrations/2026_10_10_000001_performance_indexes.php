<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Indexes justified by EXPLAIN (ANALYZE, BUFFERS) at 200k users / 2M connections / 5M messages.
 * See docs/performance/2026-10-perf-review.md for the before/after plans of every index below.
 *
 * PostgreSQL only (no-op on MySQL/SQLite), built CONCURRENTLY so it can run on a live database
 * without blocking writes; therefore outside a transaction. IF NOT EXISTS makes a re-run after an
 * interrupted CONCURRENTLY build safe (drop any INVALID leftover first: see the review's runbook).
 */
return new class extends Migration
{
    public $withinTransaction = false;

    /** @var array<string, string> name => "ON table ..." */
    private const INDEXES = [
        // Directory "listed" predicate: correlated EXISTS on membership_applications.email had no index
        // -> a full scan of membership_applications per candidate row (directory page 1: 17.5 s).
        'perf_membership_applications_email_approved' => "ON membership_applications (email) INCLUDE (tier_id, submitted_at) WHERE status = 'approved'",
        // MemberStandingReader -> findByEmail (WHERE email = ? ORDER BY submitted_at DESC LIMIT 1): ~13x per page
        // via NavMenu::routeAllows, 117 ms each without an index (seq scan of 200k applications).
        'perf_membership_applications_email_submitted' => 'ON membership_applications (email, submitted_at DESC)',
        'perf_identity_verifications_user_approved' => "ON identity_verifications (user_id) INCLUDE (expires_at) WHERE status = 'approved'",

        // Matches / sort=match: ORDER BY updated_at DESC LIMIT n over listed profiles.
        'perf_member_profiles_listed_updated' => "ON member_profiles (updated_at DESC) WHERE slug IS NOT NULL AND visibility <> 'hidden'",

        // Messaging: unread badge (every page), markRead, unread digest sweep, poll "seen" marker.
        'perf_messages_unread_by_conversation' => 'ON messages (conversation_id) INCLUDE (sender_id) WHERE read_at IS NULL',
        'perf_messages_unnotified' => 'ON messages (id) INCLUDE (conversation_id, sender_id, created_at) WHERE read_at IS NULL AND notified_at IS NULL',
        'perf_messages_seen' => 'ON messages (conversation_id, sender_id, id DESC) WHERE read_at IS NOT NULL',

        // Governance: tally becomes an index-only scan (weight was a heap fetch per vote).
        'perf_votes_motion_choice_weight' => 'ON votes (motion_id, choice) INCLUDE (weight)',

        // Payments admin list / reconciliation by status, newest first.
        'perf_payment_intents_status_created' => 'ON payment_intents (status, created_at DESC)',

        // Ledger: trial balance / income statement by date range; general ledger by account prefix (LIKE '521%').
        'perf_ledger_lines_entry_date' => 'ON ledger_lines (entry_date) INCLUDE (account_id, entry_id, debit_minor, credit_minor)',
        'perf_ledger_lines_account_code_pattern' => 'ON ledger_lines (account_code varchar_pattern_ops, entry_date)',

        // Revenue-share summary: period scans by currency + date, covering the aggregated columns.
        'perf_revenue_allocations_period' => 'ON revenue_allocations (currency, occurred_on) INCLUDE (beneficiary_id, kind, purpose, unmapped, gross_minor, amount_minor)',

        // Analytics daily rollup counters (append-only, time-correlated tables -> tiny BRIN indexes).
        'perf_votes_created_brin' => 'ON votes USING brin (created_at)',
        'perf_connections_created_brin' => 'ON connections USING brin (created_at)',
        'perf_connections_accepted_responded' => "ON connections (responded_at) WHERE status = 'accepted'",
        'perf_membership_applications_submitted' => 'ON membership_applications (submitted_at)',
        'perf_api_usage_created_brin' => 'ON api_usage USING brin (created_at)',
    ];

    public function up(): void
    {
        if (DB::getDriverName() !== 'pgsql') {
            return;
        }

        foreach (self::INDEXES as $name => $definition) {
            DB::statement("CREATE INDEX CONCURRENTLY IF NOT EXISTS {$name} {$definition}");
        }
    }

    public function down(): void
    {
        if (DB::getDriverName() !== 'pgsql') {
            return;
        }

        foreach (array_keys(self::INDEXES) as $name) {
            DB::statement("DROP INDEX CONCURRENTLY IF EXISTS {$name}");
        }
    }
};

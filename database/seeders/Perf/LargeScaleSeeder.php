<?php

declare(strict_types=1);

namespace Database\Seeders\Perf;

use Closure;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use RuntimeException;

/**
 * Bulk volume generator for performance work (PostgreSQL only).
 *
 * Everything is generated server-side with INSERT ... SELECT FROM generate_series,
 * which is an order of magnitude faster than shipping rows from PHP (no per-row
 * round trips, no PDO binding, no COPY buffer in PHP memory). Rows are tagged so
 * the run is identifiable and repeatable:
 *   - users           perf{i}@perf.fecapme.test   (password: "password")
 *   - member slugs    perf-member-{i}
 *   - companies       perf-co-{j}
 *   - ledger entries  source_type = 'perf_seed'
 *
 * Volumes scale from the single `users` knob (defaults reproduce the brief at 200k):
 *   connections  = users * connectionsPerUser   (10  -> 2M at 200k)
 *   messages     = users * messagesPerUser      (25  -> 5M at 200k)
 *   companies    = users / 4
 *   motions      = 40, votes ~= users/3 per non-draft motion
 *   dues invoices= approved members x 2 years, payments + ledger + revenue split for paid ones
 *
 * NEVER run against production. The command refuses unless APP_ENV is local/testing/perf
 * or --force is passed.
 */
final class LargeScaleSeeder extends Seeder
{
    public int $users = 200_000;

    public int $connectionsPerUser = 10;

    public int $messagesPerUser = 25;

    public int $motions = 40;

    public int $apiTokens = 1_000;

    public int $chunk = 250_000;

    /** @var (Closure(string): void)|null */
    public ?Closure $log = null;

    private int $userBase = 0;

    private int $conversationBase = 0;

    public function run(): void
    {
        if (DB::getDriverName() !== 'pgsql') {
            throw new RuntimeException('LargeScaleSeeder is PostgreSQL-only (uses generate_series / jsonb).');
        }

        if ((int) DB::table('users')->where('email', 'like', 'perf%@perf.fecapme.test')->count() > 0) {
            throw new RuntimeException('Perf data already present. Use a fresh database (migrate:fresh) before re-seeding.');
        }

        DB::statement('SET synchronous_commit = off');
        DB::statement("SET work_mem = '256MB'");
        DB::statement("SET maintenance_work_mem = '512MB'");

        $this->userBase = (int) DB::table('users')->max('id') + 1000;

        $this->step('users', fn () => $this->seedUsers());
        $this->step('member_profiles', fn () => $this->seedProfiles());
        $this->step('membership_applications', fn () => $this->seedApplications());
        $this->step('identity_verifications', fn () => $this->seedIdentity());
        $this->step('companies (+members, sectors, financials)', fn () => $this->seedCompanies());
        $this->step('connections', fn () => $this->seedConnections());
        $this->step('conversations', fn () => $this->seedConversations());
        $this->step('messages', fn () => $this->seedMessages());
        $this->step('motions + votes', fn () => $this->seedGovernance());
        $this->step('dues schedules + invoices', fn () => $this->seedDues());
        $this->step('payment intents', fn () => $this->seedPayments());
        $this->step('ledger entries + lines', fn () => $this->seedLedger());
        $this->step('revenue allocations', fn () => $this->seedRevenue());
        $this->step('api tokens', fn () => $this->seedTokens());
        $this->step('sequences + ANALYZE', fn () => $this->finish());
    }

    private function step(string $name, Closure $fn): void
    {
        $t = microtime(true);
        $fn();
        $this->say(sprintf('  %-45s %7.1fs', $name, microtime(true) - $t));
    }

    private function say(string $line): void
    {
        if ($this->log) {
            ($this->log)($line);
        } elseif ($this->command) {
            $this->command->line($line);
        }
    }

    /** Run an INSERT ... SELECT over generate_series(1, $total) in chunks; {lo} / {hi} are substituted. */
    private function chunked(int $total, string $sql): void
    {
        for ($lo = 1; $lo <= $total; $lo += $this->chunk) {
            $hi = min($total, $lo + $this->chunk - 1);
            DB::unprepared(strtr($sql, ['{lo}' => (string) $lo, '{hi}' => (string) $hi]));
        }
    }

    private static function arr(array $values): string
    {
        return "ARRAY['".implode("','", array_map(static fn ($v) => str_replace("'", "''", (string) $v), $values))."']";
    }

    private function seedUsers(): void
    {
        $hash = str_replace("'", "''", Hash::make('password'));
        $first = self::arr(['Amina', 'Jean', 'Paul', 'Christelle', 'Ibrahim', 'Brigitte', 'Samuel', 'Nadège', 'Ousmane', 'Mireille', 'Eric', 'Aïcha', 'Patrice', 'Florence', 'Hamadou', 'Josiane', 'Rodrigue', 'Yvette', 'Moussa', 'Carine']);
        $last = self::arr(['Nkemelu', 'Mbarga', 'Fotso', 'Tchoupo', 'Bello', 'Ngono', 'Etoundi', 'Kamga', 'Abena', 'Moukoko', 'Njoya', 'Atangana', 'Djomo', 'Essomba', 'Manga', 'Ondoa', 'Tchinda', 'Wandji', 'Youmbi', 'Zambo']);
        $b = $this->userBase;

        $this->chunked($this->users, "
            INSERT INTO users (id, name, email, email_verified_at, password, created_at, updated_at, is_admin, is_finance)
            SELECT {$b} + i,
                   ({$first})[1 + (i * 7) % 20] || ' ' || ({$last})[1 + (i * 13) % 20] || ' ' || i,
                   'perf' || i || '@perf.fecapme.test',
                   CASE WHEN i % 50 = 0 THEN NULL ELSE now() - ((i % 700) || ' days')::interval END,
                   '{$hash}',
                   now() - ((i % 730) || ' days')::interval,
                   now() - ((i % 30) || ' days')::interval,
                   false, false
            FROM generate_series({lo}, {hi}) AS i");
    }

    private function seedProfiles(): void
    {
        $sectors = DB::table('sectors')->pluck('slug')->all() ?: ['technology-innovation'];
        $roles = array_keys((array) config('network.supply_chain_roles', ['producer' => 1, 'buyer' => 1]));
        $cities = self::arr(['Douala', 'Yaoundé', 'Garoua', 'Bamenda', 'Bafoussam', 'Kribi', 'Limbe', 'Ngaoundéré', 'Bertoua', 'Ebolowa', 'Maroua', 'Buea']);
        $heads = self::arr(['Cocoa exporter', 'Logistics and freight forwarding', 'Solar energy installer', 'Agro-processing SME', 'Fintech founder', 'Civil engineering contractor', 'Timber and wood products', 'Textile manufacturer', 'Telecom infrastructure', 'Pharmaceutical distributor', 'Coffee cooperative', 'Mining services']);
        $orgs = self::arr(['Sarl', 'SA', 'Group', 'Holdings', 'Industries', 'Services', 'Trading', 'Partners']);
        $sa = self::arr($sectors);
        $ra = self::arr($roles);
        $ns = count($sectors);
        $nr = count($roles);
        $b = $this->userBase;

        $this->chunked($this->users, "
            INSERT INTO member_profiles (id, user_id, slug, display_name, headline, bio, city, country, timezone, languages,
                   sectors, supply_chain_roles, organisation_name, organisation_role, visibility, open_to_collaboration,
                   completeness, completed_at, created_at, updated_at)
            SELECT {$b} + i, {$b} + i, 'perf-member-' || i, u.name,
                   ({$heads})[1 + (i * 3) % 12] || ' in ' || ({$cities})[1 + (i * 5) % 12],
                   'Generated performance profile number ' || i || '. Works across Central African supply chains.',
                   ({$cities})[1 + (i * 5) % 12],
                   CASE WHEN i % 10 = 0 THEN 'GA' WHEN i % 13 = 0 THEN 'TD' ELSE 'CM' END,
                   'Africa/Douala',
                   CASE WHEN i % 3 = 0 THEN '[\"fr\",\"en\"]'::jsonb ELSE '[\"fr\"]'::jsonb END,
                   CASE WHEN i % 4 = 0
                        THEN jsonb_build_array(({$sa})[1 + i % {$ns}], ({$sa})[1 + (i + 1) % {$ns}])
                        ELSE jsonb_build_array(({$sa})[1 + i % {$ns}]) END,
                   jsonb_build_array(({$ra})[1 + (i * 11) % {$nr}]),
                   split_part(u.name, ' ', 2) || ' ' || ({$orgs})[1 + i % 8],
                   'Director',
                   CASE WHEN i % 20 = 0 THEN 'hidden' ELSE 'members' END,
                   i % 5 <> 0,
                   40 + i % 61,
                   CASE WHEN i % 3 = 0 THEN now() END,
                   u.created_at,
                   now() - ((i % 400) || ' hours')::interval
            FROM generate_series({lo}, {hi}) AS i
            JOIN users u ON u.id = {$b} + i");
    }

    private function seedApplications(): void
    {
        $tiers = DB::table('membership_tiers')->orderBy('id')->pluck('id')->all();
        if ($tiers === []) {
            throw new RuntimeException('Run the base DatabaseSeeder first (membership tiers missing).');
        }
        $ta = 'ARRAY['.implode(',', $tiers).']';
        $nt = count($tiers);
        $b = $this->userBase;

        // References follow MembershipReference (FCP-YYYY-XXXXXX, base-32 of i, unique per i). ~92% approved, the rest pending/rejected so status filters are selective.
        $this->chunked($this->users, "
            INSERT INTO membership_applications (reference, tier_id, applicant_name, organisation, email, phone, country,
                   statement, status, submitted_at, created_at, updated_at)
            SELECT 'FCP-' || extract(year FROM u.created_at)::int || '-' || (SELECT string_agg(substr('ABCDEFGHJKLMNPQRSTUVWXYZ23456789', 1 + ((i / (32 ^ d)::bigint) % 32)::int, 1), '' ORDER BY d DESC) FROM generate_series(0, 5) AS d), ({$ta})[1 + (i * 7) % {$nt}], u.name, 'Perf Org ' || i, u.email,
                   '+2376' || lpad((i % 100000000)::text, 8, '0'), 'CM', 'Performance seed application.',
                   CASE WHEN i % 25 = 0 THEN 'pending' WHEN i % 40 = 0 THEN 'rejected' ELSE 'approved' END,
                   u.created_at, u.created_at, u.created_at + interval '3 days'
            FROM generate_series({lo}, {hi}) AS i
            JOIN users u ON u.id = {$b} + i");
    }

    private function seedIdentity(): void
    {
        $b = $this->userBase;
        $this->chunked($this->users, "
            INSERT INTO identity_verifications (user_id, status, document_type, document_country, document_number_last4,
                   full_name_on_document, consent_at, consent_version, submitted_at, reviewed_at, expires_at, created_at, updated_at, last_step)
            SELECT {$b} + i,
                   CASE WHEN i % 17 = 0 THEN 'submitted' WHEN i % 29 = 0 THEN 'rejected' ELSE 'approved' END,
                   'national_id', 'CM', lpad((i % 10000)::text, 4, '0'), u.name, u.created_at, '2026-01',
                   u.created_at, u.created_at + interval '2 days',
                   CASE WHEN i % 31 = 0 THEN now() - interval '10 days' ELSE now() + interval '2 years' END,
                   u.created_at, u.created_at, 4
            FROM generate_series({lo}, {hi}) AS i
            JOIN users u ON u.id = {$b} + i");
    }

    private function seedCompanies(): void
    {
        $n = intdiv($this->users, 4);
        $b = $this->userBase;
        $cb = (int) DB::table('companies')->max('id') + 1000;
        $regions = self::arr(['Littoral', 'Centre', 'Nord', 'Nord-Ouest', 'Ouest', 'Sud', 'Sud-Ouest', 'Adamaoua', 'Est', 'Extrême-Nord']);
        $words = self::arr(['Cacao', 'Sahel', 'Wouri', 'Sanaga', 'Mungo', 'Bénoué', 'Lobé', 'Nyong', 'Mbam', 'Dja', 'Faro', 'Logone']);
        $kinds = self::arr(['Agro', 'Logistique', 'Énergie', 'Bâtiment', 'Numérique', 'Négoce', 'Industries', 'Services']);
        $bands = self::arr(['micro', 'small', 'medium', 'large']);
        $sectorIds = DB::table('sectors')->orderBy('id')->pluck('id')->all() ?: [0];
        $si = 'ARRAY['.implode(',', $sectorIds).']';
        $ns = count($sectorIds);

        $this->chunked($n, "
            INSERT INTO companies (id, slug, legal_name, trade_name, registration_number, legal_form, size_band, employees_count,
                   founded_year, region, city, email, description, status, created_by, created_at, updated_at)
            SELECT {$cb} + j, 'perf-co-' || j,
                   ({$words})[1 + j % 12] || ' ' || ({$kinds})[1 + (j * 7) % 8] || ' ' || j || ' SARL',
                   ({$words})[1 + j % 12] || ' ' || ({$kinds})[1 + (j * 7) % 8],
                   'RC/DLA/' || (2000 + j % 25) || '/B/' || j, 'SARL', ({$bands})[1 + j % 4], 1 + (j * 37) % 900,
                   1980 + j % 45, ({$regions})[1 + j % 10], 'Douala', 'contact' || j || '@perf-co.test',
                   'Performance seed company ' || j,
                   CASE WHEN j % 15 = 0 THEN 'prospect' WHEN j % 23 = 0 THEN 'lapsed' ELSE 'active' END,
                   {$b} + j * 4, now() - ((j % 1500) || ' days')::interval, now()
            FROM generate_series({lo}, {hi}) AS j");

        $this->chunked($n, "
            INSERT INTO company_members (company_id, user_id, role, created_at, updated_at)
            SELECT {$cb} + j, {$b} + j * 4, 'owner', now(), now() FROM generate_series({lo}, {hi}) AS j
            WHERE j * 4 <= {$this->users}");

        $this->chunked($n, "
            INSERT INTO company_sector (company_id, sector_id, is_primary)
            SELECT {$cb} + j, ({$si})[1 + j % {$ns}], true FROM generate_series({lo}, {hi}) AS j
            UNION ALL
            SELECT {$cb} + j, ({$si})[1 + (j + 2) % {$ns}], false FROM generate_series({lo}, {hi}) AS j WHERE j % 3 = 0 AND {$ns} > 2");

        // Two fiscal years of financials for ~60% of companies (growth aggregates).
        $this->chunked($n, "
            INSERT INTO company_financial_reports (company_id, fiscal_year, currency, revenue_minor, cost_of_sales_minor,
                   operating_expenses_minor, net_profit_minor, employees, exports_minor, investment_minor, status, revision,
                   submitted_by, submitted_at, created_at, updated_at)
            SELECT {$cb} + j, y, 'XAF',
                   (5000000 + (j::bigint * 7919) % 900000000) * (CASE WHEN y = 2025 THEN 112 ELSE 100 END) / 100,
                   (2000000 + (j::bigint * 104729) % 400000000), (1000000 + (j::bigint * 1299709) % 100000000),
                   ((j::bigint * 15485863) % 90000000) - 20000000, 1 + (j * 37) % 900, (j * 7) % 50000000, (j * 11) % 30000000,
                   CASE WHEN j % 7 = 0 THEN 'draft' WHEN j % 3 = 0 THEN 'acknowledged' ELSE 'submitted' END, 1,
                   {$b} + least(j * 4, {$this->users}), now(), now(), now()
            FROM generate_series({lo}, {hi}) AS j CROSS JOIN (VALUES (2024), (2025)) AS fy(y)
            WHERE j % 5 < 3");
    }

    private function seedConnections(): void
    {
        $n = $this->users;
        $b = $this->userBase;
        $per = $this->connectionsPerUser;

        // Pair {i, i + 7k mod n} for k = 1..per: unique per unordered pair as long as 7*per < n/2.
        for ($k = 1; $k <= $per; $k++) {
            $off = 7 * $k;
            $this->chunked($n, "
                INSERT INTO connections (requester_id, addressee_id, kind, status, message, match_score, responded_at,
                       created_at, updated_at, blocked_by)
                SELECT r, a, CASE WHEN s % 4 = 0 THEN 'collaborate' ELSE 'connect' END,
                       CASE WHEN s % 100 < 70 THEN 'accepted' WHEN s % 100 < 85 THEN 'pending'
                            WHEN s % 100 < 95 THEN 'declined' ELSE 'blocked' END,
                       'Hello, let us connect.', (s * 13) % 100,
                       CASE WHEN s % 100 < 70 OR s % 100 >= 85 THEN now() - ((s % 300) || ' days')::interval END,
                       now() - ((s % 400) || ' days')::interval, now() - ((s % 300) || ' days')::interval,
                       CASE WHEN s % 100 >= 95 THEN r END
                FROM (SELECT {$b} + i AS r, {$b} + 1 + ((i - 1 + {$off}) % {$n}) AS a, (i * 31 + {$k} * 17) AS s
                      FROM generate_series({lo}, {hi}) AS i) x");
        }
    }

    private function seedConversations(): void
    {
        $base = $this->conversationBase = (int) DB::table('conversations')->max('id') + 1000;
        DB::unprepared("
            INSERT INTO conversations (id, connection_id, created_at, updated_at)
            SELECT {$base} + row_number() OVER (ORDER BY c.id), c.id, c.responded_at, c.responded_at
            FROM connections c
            WHERE c.status = 'accepted' AND c.requester_id > {$this->userBase}");
    }

    private function seedMessages(): void
    {
        $lo = $this->conversationBase + 1;
        $c = (int) DB::table('conversations')->where('id', '>=', $lo)->count();
        if ($c === 0) {
            return;
        }
        $total = $this->users * $this->messagesPerUser;
        $bodies = self::arr(['Bonjour, merci pour la connexion.', 'Can we meet next week in Douala?', 'Please find the price list attached.', 'Nous sommes intéressés par votre offre.', 'What volumes can you ship per month?', 'Thanks, I will revert shortly.', 'Le contrat est prêt pour signature.', 'Our team visited the site yesterday.']);

        // Skewed distribution: (random^2) concentrates traffic on a hot subset of conversations,
        // like real inboxes. Recent ~10% unread to exercise unread counters.
        $this->chunked($total, "
            INSERT INTO messages (conversation_id, sender_id, body, read_at, created_at, updated_at, notified_at)
            SELECT cv.id,
                   CASE WHEN g % 2 = 0 THEN cn.requester_id ELSE cn.addressee_id END,
                   ({$bodies})[1 + g % 8] || ' #' || g,
                   CASE WHEN g % 10 = 0 THEN NULL ELSE ts + interval '1 hour' END,
                   ts, ts,
                   CASE WHEN g % 10 = 0 AND g % 3 = 0 THEN ts + interval '2 hours' END
            FROM (SELECT g, {$lo} + floor({$c} * power(random(), 2))::bigint AS cid,
                         now() - (({$total} - g) * interval '5 seconds') AS ts
                  FROM generate_series({lo}, {hi}) AS g) x
            JOIN conversations cv ON cv.id = x.cid
            JOIN connections cn ON cn.id = cv.connection_id");

        DB::unprepared('
            UPDATE conversations c SET last_message_at = m.mx, updated_at = m.mx
            FROM (SELECT conversation_id, max(created_at) AS mx FROM messages GROUP BY conversation_id) m
            WHERE m.conversation_id = c.id');
    }

    private function seedGovernance(): void
    {
        $b = $this->userBase;
        $mb = (int) DB::table('motions')->max('id') + 1000;
        $m = $this->motions;

        DB::unprepared("
            INSERT INTO motions (id, title, summary, body, kind, min_tier_rank, created_by, status, choices, quorum, pass_threshold,
                   anonymous, opens_at, closes_at, closed_at, outcome, created_at, updated_at, weighted, allow_change, show_results, published_at)
            SELECT {$mb} + k, 'Perf motion ' || k || ': adopt resolution on sector policy',
                   'Generated motion for load tests.', 'Body of motion ' || k, 'decision', 1, {$b} + 1,
                   CASE WHEN k <= 5 THEN 'open' WHEN k > {$m} - 3 THEN 'draft' WHEN k % 2 = 0 THEN 'passed' ELSE 'rejected' END,
                   '[\"For\",\"Against\",\"Abstain\"]', 100, 0.5, k % 4 = 0,
                   CASE WHEN k <= 5 THEN now() - interval '2 days' ELSE now() - ((k * 10) || ' days')::interval END,
                   CASE WHEN k <= 5 THEN now() + interval '5 days' ELSE now() - ((k * 10 - 7) || ' days')::interval END,
                   CASE WHEN k > 5 AND k <= {$m} - 3 THEN now() - ((k * 10 - 7) || ' days')::interval END,
                   CASE WHEN k > 5 AND k <= {$m} - 3 THEN CASE WHEN k % 2 = 0 THEN 'passed' ELSE 'rejected' END END,
                   now() - ((k * 10 + 3) || ' days')::interval, now(), k % 3 = 0, true, 'after_close',
                   now() - ((k * 10 + 1) || ' days')::interval
            FROM generate_series(1, {$m}) AS k");

        // ~1/3 of members vote on each non-draft motion; the first open motion gets ~60% (hot tally).
        for ($k = 1; $k <= $m - 3; $k++) {
            $mod = $k === 1 ? 5 : 3;
            $keep = $k === 1 ? 3 : 1;
            $this->chunked($this->users, "
                INSERT INTO votes (motion_id, user_id, choice, weight, created_at, updated_at)
                SELECT {$mb} + {$k}, {$b} + i,
                       (ARRAY['For','Against','Abstain'])[1 + (i * 7 + {$k}) % 3],
                       CASE WHEN {$k} % 3 = 0 THEN 1 + i % 3 ELSE 1 END,
                       now() - ((i % 48) || ' hours')::interval, now()
                FROM generate_series({lo}, {hi}) AS i
                WHERE (i + {$k}) % {$mod} < {$keep}");
        }
    }

    private function seedDues(): void
    {
        $tiers = DB::table('membership_tiers')->pluck('slug', 'id')->all();
        foreach ([2025, 2026] as $year) {
            foreach ($tiers as $slug) {
                DB::table('dues_schedules')->updateOrInsert(['tier_slug' => $slug, 'year' => $year], [
                    'amount_minor' => match ($slug) {
                        'sovereign-partner' => 2_500_000, 'principal-circle' => 1_000_000, default => 250_000
                    },
                    'currency' => 'XAF', 'due_date' => "{$year}-03-31", 'grace_days' => 30, 'created_at' => now(), 'updated_at' => now(),
                ]);
            }
        }

        DB::unprepared("
            INSERT INTO dues_invoices (number, user_id, schedule_id, year, tier_slug, amount_minor, currency, status, due_date,
                   grace_until, issued_at, paid_at, created_at, updated_at)
            SELECT 'PERF-D' || y || '-' || lpad(u.id::text, 9, '0'), u.id, s.id, y, t.slug, s.amount_minor, 'XAF',
                   CASE WHEN y = 2025 THEN (CASE WHEN u.id % 20 = 0 THEN 'waived' WHEN u.id % 9 = 0 THEN 'issued' ELSE 'paid' END)
                        ELSE (CASE WHEN u.id % 2 = 0 THEN 'paid' ELSE 'issued' END) END,
                   s.due_date, s.due_date + 30, make_timestamp(y, 1, 5, 8, 0, 0),
                   NULL, now(), now()
            FROM membership_applications a
            JOIN users u ON u.email = a.email
            JOIN membership_tiers t ON t.id = a.tier_id
            CROSS JOIN (VALUES (2025), (2026)) AS fy(y)
            JOIN dues_schedules s ON s.tier_slug = t.slug AND s.year = y
            WHERE a.status = 'approved' AND a.email LIKE 'perf%@perf.fecapme.test'");
    }

    private function seedPayments(): void
    {
        // One succeeded intent per paid invoice, plus failed/expired/pending noise (~25%).
        DB::unprepared("
            INSERT INTO payment_intents (id, purpose, payable_type, payable_id, payer_user_id, amount_minor, currency, channel, provider,
                   provider_reference, provider_transaction_id, msisdn_masked, msisdn_hash, status, idempotency_key, description,
                   succeeded_at, created_at, updated_at)
            SELECT 'pi_perf_' || d.id, 'dues', 'dues_invoice', d.id::text, d.user_id, d.amount_minor, 'XAF',
                   CASE WHEN d.id % 3 = 0 THEN 'orange_money' ELSE 'mtn_momo' END,
                   CASE WHEN d.id % 3 = 0 THEN 'orange' WHEN d.id % 11 = 0 THEN 'fake' ELSE 'mtn' END,
                   'PR' || lpad(d.id::text, 12, '0'), 'TX' || d.id, '+2376*****' || lpad((d.id % 100)::text, 2, '0'),
                   md5('msisdn' || d.user_id), 'succeeded', 'perf-idem-' || d.id, 'Dues ' || d.year,
                   make_timestamp(d.year, 1 + (d.id % 9)::int, 1 + (d.id % 27)::int, 10, 0, 0),
                   make_timestamp(d.year, 1 + (d.id % 9)::int, 1 + (d.id % 27)::int, 9, 55, 0),
                   make_timestamp(d.year, 1 + (d.id % 9)::int, 1 + (d.id % 27)::int, 10, 0, 0)
            FROM dues_invoices d WHERE d.number LIKE 'PERF-%' AND d.status = 'paid';

            UPDATE dues_invoices d SET intent_id = 'pi_perf_' || d.id, paid_at = p.succeeded_at
            FROM payment_intents p WHERE p.id = 'pi_perf_' || d.id AND d.number LIKE 'PERF-%';

            INSERT INTO payment_intents (id, purpose, payable_type, payable_id, payer_user_id, amount_minor, currency, channel, provider,
                   provider_reference, msisdn_masked, msisdn_hash, status, idempotency_key, failure_reason, expires_at, created_at, updated_at)
            SELECT 'pi_perf_x' || d.id, 'dues', 'dues_invoice', d.id::text, d.user_id, d.amount_minor, 'XAF', 'mtn_momo', 'mtn',
                   'PRX' || lpad(d.id::text, 12, '0'), '+2376*****00', md5('msisdn' || d.user_id),
                   CASE WHEN d.id % 4 = 0 THEN 'pending' WHEN d.id % 4 = 1 THEN 'expired' ELSE 'failed' END,
                   'perf-idem-x' || d.id, CASE WHEN d.id % 4 > 1 THEN 'insufficient_funds' END,
                   now() + CASE WHEN d.id % 4 = 0 THEN interval '10 minutes' ELSE interval '-1 day' END,
                   now() - ((d.id % 200) || ' days')::interval, now() - ((d.id % 200) || ' days')::interval
            FROM dues_invoices d WHERE d.number LIKE 'PERF-%' AND d.status = 'issued';");
    }

    private function seedLedger(): void
    {
        $chart = (string) config('accounting.chart', 'syscohada');
        $bank = DB::table('ledger_accounts')->where('chart', $chart)->where('code', '5210')->first(['id', 'code'])
            ?? DB::table('ledger_accounts')->where('chart', $chart)->where('class', 5)->orderBy('code')->first(['id', 'code']);
        $rev = DB::table('ledger_accounts')->where('chart', $chart)->whereIn('code', ['7061', '7068'])->orderBy('code')->first(['id', 'code'])
            ?? DB::table('ledger_accounts')->where('chart', $chart)->where('class', 7)->orderBy('code')->first(['id', 'code']);
        if ($bank === null || $rev === null) {
            $this->say('  (skipping ledger: chart of accounts not seeded)');

            return;
        }

        foreach ([2025, 2026] as $year) {
            $fy = DB::table('ledger_fiscal_years')->where('year', $year)->value('id')
                ?? DB::table('ledger_fiscal_years')->insertGetId(['year' => $year, 'status' => 'open', 'created_at' => now(), 'updated_at' => now()]);
            for ($m = 1; $m <= 12; $m++) {
                if (! DB::table('ledger_periods')->where('year', $year)->where('month', $m)->exists()) {
                    DB::table('ledger_periods')->insert(['fiscal_year_id' => $fy, 'year' => $year, 'month' => $m, 'status' => 'open', 'created_at' => now(), 'updated_at' => now()]);
                }
            }
        }

        $eb = (int) DB::table('ledger_entries')->max('id') + 1000;
        DB::unprepared("
            CREATE TEMP TABLE perf_paid AS
            SELECT row_number() OVER (ORDER BY p.id) AS rn, p.id AS intent_id, p.amount_minor, p.payer_user_id, p.provider,
                   p.succeeded_at::date AS d
            FROM payment_intents p WHERE p.id LIKE 'pi_perf_%' AND p.status = 'succeeded';

            INSERT INTO ledger_entries (id, number, journal_code, fiscal_year, sequence, entry_date, period_id, chart, description,
                   reference, total_minor, currency, source_type, source_id, event_id, posted_at)
            SELECT {$eb} + rn, 'PERF-' || extract(year FROM d)::int || '-' || rn,
                   CASE WHEN provider = 'orange' THEN 'OM' ELSE 'MTN' END,
                   extract(year FROM d)::int, 1000000 + rn, d, per.id, '{$chart}', 'Dues payment ' || intent_id,
                   intent_id, amount_minor, 'XAF', 'perf_seed', intent_id, md5(intent_id)::uuid, d + interval '10 hours'
            FROM perf_paid
            JOIN ledger_periods per ON per.year = extract(year FROM d)::int AND per.month = extract(month FROM d)::int;

            INSERT INTO ledger_lines (entry_id, account_id, account_code, debit_minor, credit_minor, currency, entry_date, member_id, memo)
            SELECT {$eb} + rn, {$bank->id}, '{$bank->code}', amount_minor, 0, 'XAF', d, payer_user_id, 'cash in' FROM perf_paid
            UNION ALL
            SELECT {$eb} + rn, {$rev->id}, '{$rev->code}', 0, amount_minor, 'XAF', d, payer_user_id, 'dues revenue' FROM perf_paid;");
    }

    private function seedRevenue(): void
    {
        $res = DB::table('revenue_beneficiaries')->where('is_residual', true)->value('id');
        $other = DB::table('revenue_beneficiaries')->where('is_residual', false)->orderBy('id')->value('id');
        if ($res === null) {
            $this->say('  (skipping revenue allocations: no residual beneficiary)');

            return;
        }
        $other ??= $res;

        DB::unprepared("
            INSERT INTO revenue_allocations (source_event_id, kind, intent_id, purpose, channel, provider, beneficiary_id, percent_bp,
                   gross_minor, amount_minor, currency, occurred_on, member_id, unmapped, created_at)
            SELECT md5('alloc' || p.id)::uuid, 'allocation', p.id, 'dues', p.channel, p.provider, b.id,
                   CASE WHEN b.id = {$res} THEN 9000 ELSE 1000 END, p.amount_minor,
                   p.amount_minor * CASE WHEN b.id = {$res} THEN 9000 ELSE 1000 END / 10000, 'XAF', p.succeeded_at::date,
                   p.payer_user_id, false, p.succeeded_at
            FROM payment_intents p CROSS JOIN (SELECT DISTINCT unnest(ARRAY[{$res}, {$other}]) AS id) b
            WHERE p.id LIKE 'pi_perf_%' AND p.status = 'succeeded';");
    }

    private function seedTokens(): void
    {
        $b = $this->userBase;
        $tb = (int) DB::table('personal_access_tokens')->max('id') + 1000;
        // Plaintext is perf-token-{i}; the Sanctum bearer value is "{id}|perf-token-{i}" (see PerfSeedCommand output).
        DB::unprepared("
            INSERT INTO personal_access_tokens (id, tokenable_type, tokenable_id, name, token, abilities, created_at, updated_at)
            SELECT {$tb} + i, 'App\\Models\\User', {$b} + i, 'perf-k6', encode(sha256(('perf-token-' || i)::bytea), 'hex'), '[\"*\"]', now(), now()
            FROM generate_series(1, least({$this->apiTokens}, {$this->users})) AS i");

        $this->say("  api tokens: bearer = '<".($tb)."+i>|perf-token-<i>' for i in 1..{$this->apiTokens} (user perf<i>@perf.fecapme.test)");
    }

    private function finish(): void
    {
        foreach (DB::select("SELECT c.table_name, c.column_name, pg_get_serial_sequence(c.table_name, c.column_name) AS seq
                             FROM information_schema.columns c
                             WHERE c.table_schema = 'public' AND c.column_default LIKE 'nextval%'") as $r) {
            if ($r->seq) {
                DB::statement("SELECT setval('{$r->seq}', GREATEST((SELECT COALESCE(MAX(\"{$r->column_name}\"), 0) FROM \"{$r->table_name}\"), 1))");
            }
        }
        DB::unprepared('ANALYZE');
    }
}

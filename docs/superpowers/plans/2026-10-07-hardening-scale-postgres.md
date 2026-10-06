# Hardening, Scale-Readiness and PostgreSQL Migration — Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Fix every bug and security finding from the 2026-10-07 audit, remove the scale blockers for 1M users / 50k concurrent, then move the system from MySQL to PostgreSQL 16.

**Architecture:** Laravel 13 modular monolith (`app/` for HTTP + Eloquent models, `src/` for DDD: `Domain`, `Application` (command/query handlers), `Infrastructure`, `Shared` (bus, outbox, API)). Commands go through a bus with `TransactionMiddleware` and `IdempotencyMiddleware`; side effects go through the transactional outbox (`outbox_events`, relayed by `outbox:relay`). We keep that architecture; fixes go into the layer that owns the rule.

**Tech Stack:** PHP 8.4 (local) / 8.3 (Docker, CI), Laravel 13, Sanctum, PHPUnit via `php artisan test`, Pint, MySQL 8 → PostgreSQL 16, Redis (phpredis), Docker.

---

## Conventions for every task

- **PHP binary (Git Bash):** `PHP=/c/laragon/bin/php/php-8.4.26-Win32-vs17-x64/php.exe` — `php` is not on PATH. All commands below write `$PHP`.
- **Run one test:** `$PHP artisan test --filter=TestClassName`
- **Full suite:** `$PHP artisan test` (≈4–5 min, baseline 681 passing). Run it at the end of each phase, not each task.
- **Style:** `$PHP vendor/bin/pint` before each commit.
- **Commit** after each task with a message ending:
  ```
  Co-Authored-By: Claude Opus 5.5 <noreply@anthropic.com>
  ```
- **Match surrounding code:** `declare(strict_types=1);`, `final` classes, constructor promotion, docblocks only where the neighbours have them. Domain rules throw `Domain\Shared\Exceptions\RuleViolation` (`::invalid`, `::conflict`, `::notFound`).
- **Tests live in** `tests/Feature/<Module>/` and `tests/Unit/<Module>/`. Look at a neighbouring test in the same folder for the factory/helper style before writing a new one.
- Work on branch `hardening-scale-postgres` (create from `main` in Task 0).

## Phase map

| Phase | Tasks | Can run in parallel? |
|---|---|---|
| 0 Baseline | 0 | — |
| 1 Correctness bugs | 1–9 | 1,8 together (Network); 2,3,4 independent; 5; 6; 7; 9 |
| 2 Security | 10–17 | all independent |
| 3 Scale | 18–25 | 18–22 independent; 23–25 infra |
| 4 PostgreSQL | 26–34 | sequential |
| 5 Test coverage gaps | 35 | after phase 1 |
| 6 Final verification | 36 | last |

Out of scope (separate plans, noted in Task 36 report): replacing message polling with Reverb websockets; external search engine (Meilisearch); real load test against staging infra; external pen test.

---

## Phase 0 — Baseline

### Task 0: Branch and green baseline

- [ ] **Step 1:** `git checkout -b hardening-scale-postgres`
- [ ] **Step 2:** `$PHP artisan test` → Expected: `Tests: 681 passed`. If anything fails, stop and report — do not start on a red baseline.
- [ ] **Step 3:** Ensure `storage/framework/views_*` is ignored: add `/storage/framework/views_*/` to `.gitignore` if `git status` shows such folders. Commit `chore: ignore parallel test view caches`.

---

## Phase 1 — Correctness bugs

### Task 1: A blocked member must not be able to lift the other side's block

**Bug:** B blocks A. A can still resolve B (an existing row makes B "visible" in `ConnectionTargets::resolve`). A calls block → `Connection::block()` overwrites `blockedBy` with A. A unblocks → row deleted → B's block is gone.

**Files:**
- Modify: `src/Domain/Network/Connections/Connection.php:139-153` (`block()`)
- Modify: `src/Domain/Network/Connections/ConnectionTargets.php:37-42`
- Test: `tests/Unit/Network/ConnectionBlockTest.php` (create), `tests/Feature/Network/BlockMemberTest.php` (create)

- [ ] **Step 1: Failing unit test**

```php
<?php

declare(strict_types=1);

namespace Tests\Unit\Network;

use DateTimeImmutable;
use Domain\Network\Connections\Connection;
use Domain\Shared\Exceptions\RuleViolation;
use PHPUnit\Framework\TestCase;

final class ConnectionBlockTest extends TestCase
{
    public function test_a_member_blocked_by_the_other_side_cannot_take_over_the_block(): void
    {
        $now = new DateTimeImmutable;
        $row = Connection::block(2, 1, null, $now);   // B(2) blocks A(1)

        $this->expectException(RuleViolation::class);
        Connection::block(1, 2, $row, $now);          // A tries to block back
    }

    public function test_reblocking_your_own_block_is_a_no_op(): void
    {
        $now = new DateTimeImmutable;
        $row = Connection::block(2, 1, null, $now);

        $again = Connection::block(2, 1, $row, $now);

        $this->assertTrue($again->isBlockedBy(2));
    }
}
```

- [ ] **Step 2:** `$PHP artisan test --filter=ConnectionBlockTest` → first test FAILS (no exception).

- [ ] **Step 3: Implement** — in `Connection::block()`, after the self-block check:

```php
        if ($existing !== null && $existing->status === self::BLOCKED && $existing->blockedBy !== $blockerId) {
            throw RuleViolation::notFound('Member not found.');
        }
```

  (404, not 409: a blocked member must not learn they are blocked.)

- [ ] **Step 4: Hide blockers from the blocked member** — in `ConnectionTargets::resolve`, replace the `$visible` computation:

```php
        $existing = $this->connections->between($viewerId, $userId);

        if ($existing !== null && $existing->status() === Connection::BLOCKED && $existing->blockedBy() !== $viewerId) {
            throw RuleViolation::notFound('Member not found.');
        }

        $visible = $this->access->canBeListed($target) || $existing !== null;
```

  Check `Connection::BLOCKED` is public and `status()`/`blockedBy()` accessors exist (they are used by `EloquentConnectionRepository::save`). If `BLOCKED` is private, make it `public const`.

- [ ] **Step 5: Feature test** `tests/Feature/Network/BlockMemberTest.php`: create two approved members with profiles (copy the setup helper from an existing test in `tests/Feature/Network/`), B posts to `route('network.block', $aSlug)`, then A posts to `network.block` B and `network.unblock` B. Assert A gets a redirect back with `network_error` (after Task 6) or 404, and `connections` still has a row with `blocked_by = B`.
- [ ] **Step 6:** Run both tests → PASS. Run `--filter=Network` → all PASS.
- [ ] **Step 7:** Commit `fix(network): blocked member can no longer lift the other side's block`.

### Task 2: Lock plan-change requests during decisions and prevent duplicate pending requests

**Files:**
- Modify: `src/Domain/Plans/Repositories/PlanChangeRequestRepository.php`
- Modify: `src/Infrastructure/Persistence/Eloquent/Plans/EloquentPlanChangeRequestRepository.php`
- Modify: `src/Application/Plans/Commands/DecidePlanChangeHandler.php`
- Modify: `src/Application/Plans/Commands/RequestPlanChangeHandler.php`
- Create: `database/migrations/2026_10_07_100001_add_pending_guard_to_plan_change_requests.php`
- Test: `tests/Feature/Plans/PlanChangeConcurrencyTest.php` (create; check folder name with `ls tests/Feature` — plans tests may live under `Membership` or `Account`; put it next to them)

- [ ] **Step 1: Repository API** — add `bool $forUpdate = false` to `find()` and `pendingFor()` in the interface and implementation:

```php
    public function find(int $id, bool $forUpdate = false): ?PlanChangeRequest
    {
        $record = Record::query()->when($forUpdate, fn ($q) => $q->lockForUpdate())->find($id);

        return $record === null ? null : $this->toDomain($record);
    }
```

  Same pattern for `pendingFor`. (Mirrors `EloquentMotionRepository::find` at line 19.)

- [ ] **Step 2: Lock in handlers** — `DecidePlanChangeHandler`: `$this->requests->find($command->requestId, forUpdate: true)`. `RequestPlanChangeHandler`: first lock the member's user row so concurrent requests serialize: add to `MemberStandingReader` nothing; instead call `$this->requests->pendingFor($command->userId, forUpdate: true)` **and** rely on the DB guard below (a `SELECT … FOR UPDATE` on zero rows does not block inserts).

- [ ] **Step 3: DB guard migration** — a "one pending request per user" constraint that works on MySQL now and PostgreSQL later:

```php
<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (DB::getDriverName() === 'pgsql' || DB::getDriverName() === 'sqlite') {
            DB::statement("CREATE UNIQUE INDEX plan_change_requests_one_pending ON plan_change_requests (user_id) WHERE status = 'pending'");

            return;
        }

        // MySQL has no partial indexes: a generated column that is NULL unless pending.
        Schema::table('plan_change_requests', function (Blueprint $table): void {
            $table->unsignedBigInteger('pending_user_id')->nullable()
                ->storedAs("case when status = 'pending' then user_id end");
            $table->unique('pending_user_id', 'plan_change_requests_one_pending');
        });
    }

    public function down(): void
    {
        if (DB::getDriverName() === 'pgsql' || DB::getDriverName() === 'sqlite') {
            DB::statement('DROP INDEX plan_change_requests_one_pending');

            return;
        }

        Schema::table('plan_change_requests', function (Blueprint $table): void {
            $table->dropUnique('plan_change_requests_one_pending');
            $table->dropColumn('pending_user_id');
        });
    }
};
```

  Before writing it, check existing data won't violate it: on the dev MySQL run `select user_id, count(*) from plan_change_requests where status='pending' group by user_id having count(*)>1;` — if rows come back, have the migration first mark all but the newest as `withdrawn`.

- [ ] **Step 4: Translate the constraint** — in `EloquentPlanChangeRequestRepository::save`, wrap the `create` in `try { … } catch (\Illuminate\Database\UniqueConstraintViolationException) { throw RuleViolation::conflict('You already have a plan change awaiting review.'); }`.
- [ ] **Step 5: Tests** — (a) creating a second pending request directly through the repository throws `RuleViolation` with status 409; (b) deciding an already-decided request a second time throws (domain `decide()` should already reject non-pending — assert it, and if it does not, add `if ($this->status !== 'pending') throw RuleViolation::conflict('That request has already been decided.');` to `Domain\Plans\PlanChangeRequest::decide`).
- [ ] **Step 6:** `--filter=Plan` → PASS. Commit `fix(plans): lock requests on decision and allow one pending request per member`.

### Task 3: Lock verification submissions during review decisions

**Files:**
- Modify: `src/Domain/Verification/Repositories/SubmissionRepository.php` (`find` signature)
- Modify: `src/Infrastructure/Verification/EloquentSubmissionRepository.php:34-42`
- Modify: every handler in `src/Application/Verification/Commands/` that changes status: `ApproveVerificationHandler`, `RejectVerificationHandler`, `RequestVerificationInfoHandler`, `MarkVerificationInReviewHandler`, `WithdrawVerificationHandler`, `SubmitVerificationHandler`
- Test: `tests/Feature/Verification/ReviewDecisionRaceTest.php`

- [ ] **Step 1:** Add a 4th parameter `bool $forUpdate = false` to `find()`; implementation: `if ($forUpdate) { $query->lockForUpdate(); }`.
- [ ] **Step 2:** In each status-changing handler, call `find(..., excludeDrafts: <as today>, forUpdate: true)` (use named args so the `true` meaning is obvious).
- [ ] **Step 3: Test** — approve a submission, then dispatch `RejectVerification` for the same id; assert a `RuleViolation`/domain exception (status no longer reviewable) and that status stays `approved`. (True concurrency can't be unit-tested on sqlite; this asserts the re-check happens after the locked read.) `VerificationRules::assertReviewable` already rejects non-open statuses — confirm by reading it.
- [ ] **Step 4:** `--filter=Verification` → PASS. Commit `fix(verification): lock submissions while deciding`.

### Task 4: One connection row per member pair, regardless of direction

**Bug:** unique index is `(requester_id, addressee_id)`; simultaneous A→B and B→A both insert.

**Files:**
- Create: `database/migrations/2026_10_07_100002_add_pair_uniqueness_to_connections.php`
- Modify: `src/Infrastructure/Persistence/Eloquent/Network/EloquentConnectionRepository.php` (`save`)
- Test: `tests/Feature/Network/ConnectionPairUniquenessTest.php`

- [ ] **Step 1: Migration** — generated columns `pair_low`/`pair_high` with a unique index (works on MySQL, SQLite ≥3.31 and PostgreSQL):

```php
<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Remove any reverse duplicates first: keep the older row.
        DB::statement('DELETE FROM connections WHERE id IN (
            SELECT c2.id FROM (SELECT * FROM connections) c1
            JOIN (SELECT * FROM connections) c2
              ON c1.requester_id = c2.addressee_id AND c1.addressee_id = c2.requester_id AND c1.id < c2.id)');

        Schema::table('connections', function (Blueprint $table): void {
            $table->unsignedBigInteger('pair_low')->storedAs('case when requester_id < addressee_id then requester_id else addressee_id end');
            $table->unsignedBigInteger('pair_high')->storedAs('case when requester_id < addressee_id then addressee_id else requester_id end');
            $table->unique(['pair_low', 'pair_high'], 'connections_pair_unique');
        });
    }

    public function down(): void
    {
        Schema::table('connections', function (Blueprint $table): void {
            $table->dropUnique('connections_pair_unique');
            $table->dropColumn(['pair_low', 'pair_high']);
        });
    }
};
```

  If SQLite rejects `storedAs` via `Schema::table` (it cannot add STORED columns with ALTER), use `virtualAs` on sqlite only (`DB::getDriverName() === 'sqlite' ? 'virtualAs' : 'storedAs'`) — SQLite can index virtual columns.

- [ ] **Step 2:** In `save()`, catch `UniqueConstraintViolationException` on create and throw `RuleViolation::conflict('There is already a connection between you two.')`.
- [ ] **Step 3: Test** — insert A→B via repository, then B→A; assert `RuleViolation` 409 and one row.
- [ ] **Step 4:** `--filter=Network` → PASS. Commit `fix(network): enforce one connection row per member pair`.

### Task 5: Verification emails only after the transaction commits

**Files:**
- Modify: `app/Notifications/VerificationDecisionNotification.php`
- Test: `tests/Feature/Verification/DecisionNotificationAfterCommitTest.php`

- [ ] **Step 1: Failing test** — `Notification::fake()`; dispatch `ApproveVerification` inside a `DB::transaction` that throws after the dispatch; assert `Notification::assertNothingSent()`. Then a normal approve → `assertSentTo($user, VerificationDecisionNotification::class)`.
- [ ] **Step 2: Implement:**

```php
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;

final class VerificationDecisionNotification extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(public readonly string $kind, public readonly string $stage, public readonly array $context = [])
    {
        $this->afterCommit();
    }
```

  (Queued + `afterCommit` → dispatched only after the outer transaction commits; a rollback discards it.) Task 18 applies the same pattern to every notification.

  Note: `Notification::fake()` records at `notify()` time and ignores afterCommit. If the fake makes the rollback assertion impossible, use `Queue::fake()` instead and assert `Queue::assertNothingPushed()` after rollback.
- [ ] **Step 3:** `--filter=Verification` → PASS. Commit `fix(verification): send decision mail only after commit`.

### Task 6: Block/unblock show a flash message instead of a 500; stop matching on exception text

**Files:**
- Modify: `app/Http/Controllers/NetworkConnectionController.php:61-63, 111-124`
- Modify: `src/Domain/Shared/Exceptions/RuleViolation.php` (read it first; add a code accessor only if none exists)
- Test: extend `tests/Feature/Network/BlockMemberTest.php`

- [ ] **Step 1: Failing test** — POST `network.block` with your own slug → expect redirect with session `network_error` = `You cannot block yourself.` (today: 500).
- [ ] **Step 2: Implement:**

```php
    public function block(Request $request, string $slug): RedirectResponse
    {
        try {
            $this->commands->dispatch(new BlockMember($request->user()->id, $slug));
        } catch (RuleViolation $e) {
            if ($e->status() === 404) {
                throw $e;
            }

            return back()->with('network_error', $e->getMessage());
        }

        return redirect()->route('network.connections', ['tab' => 'blocked'])->with('status', 'Member blocked. They can no longer see or contact you.');
    }
```

  Same for `unblock`. At lines 61-63 replace `$e->status() === 404 && $e->getMessage() === 'Member not found.'` with `$e->status() === 404`.
- [ ] **Step 3:** Confirm a thrown 404 `RuleViolation` renders a 404 page on web (it extends a domain exception; check `bootstrap/app.php` / the parent class `render` or `getStatusCode`). If it renders 500, add in `withExceptions`: `$exceptions->render(fn (RuleViolation $e, Request $r) => $r->is('api/*') ? null : abort($e->status(), $e->getMessage()));` — place it before the ProblemRenderer line.
- [ ] **Step 4:** `--filter=Network` → PASS. Commit `fix(network): handle block/unblock rule violations on web`.

### Task 7: Idempotency keys can't get stuck; prune old keys

**Files:**
- Modify: `src/Shared/Bus/Middleware/IdempotencyMiddleware.php`
- Create: `src/Shared/Console/PruneIdempotencyKeys.php`
- Modify: `src/Shared/SharedServiceProvider.php` (register command + schedule, next to `outbox:relay` at line ~80)
- Test: `tests/Feature/Shared/IdempotencyMiddlewareTest.php` (extend if it exists; `grep -rl Idempotency tests`)

- [ ] **Step 1: Failing test** — insert an `idempotency_keys` row with `completed=false`, `created_at = now()->subMinutes(10)`; send the same request with the same key → expect it to run (2xx), not 409.
- [ ] **Step 2: Implement** stale takeover — in `handle()`, before `if (! $row->completed)`:

```php
            if (! $row->completed && now()->subMinutes(self::STALE_AFTER_MINUTES)->greaterThan($row->created_at)) {
                DB::table('idempotency_keys')->where('scope', $scope)->where('key', $key)
                    ->where('completed', false)->update(['created_at' => now()]);
                $row = null;
            }
```

  Restructure so that when `$row` becomes null here, execution falls through to the run path (move the `if ($row !== null) { … return … }` block after this check). Add `private const STALE_AFTER_MINUTES = 5;`.
- [ ] **Step 3: Prune command** `idempotency:prune` deleting rows with `created_at < now()->subDay()`:

```php
final class PruneIdempotencyKeys extends Command
{
    protected $signature = 'idempotency:prune {--hours=24}';

    protected $description = 'Delete idempotency keys older than the retention window';

    public function handle(): int
    {
        $deleted = DB::table('idempotency_keys')->where('created_at', '<', now()->subHours((int) $this->option('hours')))->delete();
        $this->components->info("Pruned {$deleted} idempotency key(s).");

        return self::SUCCESS;
    }
}
```

  Schedule `hourly()->withoutOverlapping()` beside `outbox:relay`. Test that a 2-day-old row is deleted and a fresh one kept.
- [ ] **Step 4:** PASS → commit `fix(bus): recover stale idempotency keys and prune old ones`.

### Task 8: Block and unblock emit domain events

**Files:**
- Create: `src/Domain/Network/Events/MemberBlocked.php`, `src/Domain/Network/Events/MemberUnblocked.php` (copy the shape of `ConnectionWithdrawn.php` in the same folder: same base class/interface, `type()`, `payload()`, aggregate id)
- Modify: `Connection::block()` → `recordThat(fn () => new MemberBlocked(...))`; add `Connection::unblockBy(int $actorId): void` that asserts `isBlockedBy` and records `MemberUnblocked`
- Modify: `BlockMemberHandler`, `UnblockMemberHandler` → inject `Shared\Outbox\Outbox` and call `$this->outbox->record(...$connection->releaseEvents());` (mirror `RequestConnectionHandler`)
- Test: extend `tests/Unit/Network/ConnectionBlockTest.php`, plus a feature assertion that an `outbox_events` row of the new type exists after blocking

- [ ] **Step 1:** Read `ConnectionWithdrawn.php` and `RequestConnectionHandler.php` to copy the exact event + outbox pattern.
- [ ] **Step 2:** Failing tests: `releaseEvents()` after `block()` contains one `MemberBlocked`; after block, `DB::table('outbox_events')->where('type', <MemberBlocked type string>)->count() === 1`.
- [ ] **Step 3:** Implement. Payload: `connectionId`, `blockerId`, `blockedId` only. Do **not** add these events to the public webhook catalogue (`grep -rn "ConnectionAccepted" src/Infrastructure/ApiProduct` shows where event types are whitelisted) — a blocked member must not learn of it via webhooks.
- [ ] **Step 4:** PASS → commit `feat(network): record block and unblock in the outbox`.

### Task 9: Outbox relay claims rows safely; failed rows are visible

**Files:**
- Modify: `src/Shared/Console/RelayOutbox.php`
- Test: `tests/Feature/Shared/RelayOutboxTest.php` (extend existing; `grep -rl RelayOutbox tests`)

- [ ] **Step 1:** Wrap selection + dispatch of each batch so that on MySQL 8 / PostgreSQL rows are claimed with `FOR UPDATE SKIP LOCKED`:

```php
        $rows = DB::table('outbox_events')
            ->whereNull('published_at')->whereNull('failed_at')
            ->orderBy('seq')->limit((int) $this->option('limit'))
            ->when(DB::getDriverName() !== 'sqlite', fn ($q) => $q->lock('FOR UPDATE SKIP LOCKED'))
            ->get();
```

  and run the whole `handle()` body inside `DB::transaction(function () use (...) { … })`. Listeners are queued, so dispatching inside the transaction only enqueues; make sure the queue connection used by those listeners is configured `after_commit => true` (set in `config/queue.php` for `database` and `redis` connections) so jobs are not visible before the publish mark commits.
- [ ] **Step 2:** Add `--loop` option: when set, repeat every 1s until `--max-seconds` (default 55) elapse. The scheduler keeps `everyMinute()`; Task 24 runs it as a long-lived worker with `--loop`. Raise default `--limit` to 500.
- [ ] **Step 3:** Add a test: two unpublished rows → run → both published; a row whose listener throws 8 times ends with `failed_at` set.
- [ ] **Step 4: Visibility** — add `outbox:failed` command that lists `failed_at IS NOT NULL` rows (seq, type, aggregate, last_error) and `outbox:retry {seq}` that clears `failed_at`, `attempts`, `available_at`. Test both.
- [ ] **Step 5:** PASS → commit `fix(outbox): claim rows with skip-locked; add failed/retry commands`.

**Phase 1 gate:** `$PHP artisan test` → all pass. `$PHP vendor/bin/pint --test` clean.

---

## Phase 2 — Security

### Task 10: Throttle public lookups, login and password reset

**Files:** Modify `routes/web.php:103,113,123,131`, `routes/web.php` two-factor challenge POST. Test: `tests/Feature/Auth/ThrottleTest.php`.

- [ ] **Step 1: Failing test** — 11 GETs to `/membership/track?reference=X` → 11th is 429. Same for `/confidential-inquiry/track`, 11 POSTs to `/login`, 11 to `/reset-password`.
- [ ] **Step 2:** Add `->middleware('throttle:10,1')` to the two track routes, `POST /login`, `POST /reset-password`, and `POST /two-factor-challenge`.
- [ ] **Step 3:** PASS (also run `--filter=Auth` to make sure no existing test logs in >10 times per minute in one test; if one does, call `RateLimiter::clear` / use `$this->withoutMiddleware(ThrottleRequests::class)` only in that test).
- [ ] **Step 4:** Commit `security: throttle public lookups, login and password reset`.

### Task 11: Trusted proxies from config; per-account login limit that ignores IP

**Files:**
- Modify: `bootstrap/app.php:31`
- Modify: `app/Http/Controllers/Auth/LoginController.php:27-37`, `app/Http/Controllers/Auth/TwoFactorChallengeController.php:~50`
- Modify: `.env.example` (add `TRUSTED_PROXIES=`)
- Test: `tests/Feature/Auth/LoginLockoutTest.php`

- [ ] **Step 1:** `$middleware->trustProxies(at: array_filter(explode(',', (string) env('TRUSTED_PROXIES', ''))) ?: null);` — empty means trust none. Document in `.env.example`: `# Comma-separated load balancer IPs/CIDRs, e.g. 10.0.0.0/8`. Also add `$middleware->trustHosts(at: fn () => [parse_url(config('app.url'), PHP_URL_HOST)]);` so forged `Host` headers are rejected (skip it when `app()->environment('local','testing')` if it breaks tests).
- [ ] **Step 2: Failing test** — 10 failed logins for one email from 10 different `REMOTE_ADDR`s (`$this->withServerVariables(['REMOTE_ADDR' => "10.0.0.$i"])`) → 11th attempt rejected with the lockout message even with the right password.
- [ ] **Step 3: Implement** a second key in `LoginController::store`:

```php
        $accountKey = 'login-account|'.Str::lower($request->string('email')->value());

        if (RateLimiter::tooManyAttempts($throttleKey, 5) || RateLimiter::tooManyAttempts($accountKey, 10)) {
            event(new Lockout($request));
            $seconds = max(RateLimiter::availableIn($throttleKey), RateLimiter::availableIn($accountKey));
            // … existing ValidationException …
        }
```

  Wherever `RateLimiter::hit($throttleKey)` is called on failure, also `RateLimiter::hit($accountKey, 900)`; wherever `clear($throttleKey)`, also `clear($accountKey)`. Same idea in the 2FA challenge: key `two-factor-account|{userId}`, 10 attempts / 15 min.
- [ ] **Step 4:** PASS → commit `security: explicit trusted proxies and per-account login lockout`.

### Task 12: Security headers on every web response

**Files:** Create `app/Http/Middleware/SecurityHeaders.php`; modify `bootstrap/app.php` (`appendToGroup('web', [...])`); test `tests/Feature/Shared/SecurityHeadersTest.php`.

- [ ] **Step 1: Failing test** — GET `/` → assert headers `X-Frame-Options: DENY`, `X-Content-Type-Options: nosniff`, `Referrer-Policy: strict-origin-when-cross-origin`, `Permissions-Policy` present, `Content-Security-Policy` contains `frame-ancestors 'none'`; on an HTTPS request (`$this->get('https://localhost/')`) `Strict-Transport-Security` present.
- [ ] **Step 2: Implement:**

```php
<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

final class SecurityHeaders
{
    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);
        $headers = $response->headers;

        $headers->set('X-Frame-Options', 'DENY', false);
        $headers->set('X-Content-Type-Options', 'nosniff', false);
        $headers->set('Referrer-Policy', 'strict-origin-when-cross-origin', false);
        $headers->set('Permissions-Policy', 'camera=(), microphone=(), geolocation=()', false);

        if (! $headers->has('Content-Security-Policy')) {
            $headers->set('Content-Security-Policy', "frame-ancestors 'none'; base-uri 'self'; form-action 'self'; object-src 'none'");
        }

        if ($request->isSecure()) {
            $headers->set('Strict-Transport-Security', 'max-age=31536000; includeSubDomains', false);
        }

        return $response;
    }
}
```

  (CSP is deliberately limited to non-script directives so Vite assets, inline JSON-LD and the globe script keep working. A full `script-src` with nonces is a follow-up.) The `false` replace flag keeps the stricter CSP set by `VerificationFileController`.
- [ ] **Step 3:** PASS → commit `security: add security headers middleware`.

### Task 13: API keys expire by default

**Files:** Modify `config/sanctum.php:53`, `src/Shared/Api/ApiKeys.php:22-36`; add `API_KEY_TTL_DAYS=365` to `.env.example`; test in `tests/Feature/ApiProduct/`.

- [ ] **Step 1: Failing test** — create a key via the API-key creation route without an expiry → `personal_access_tokens.expires_at` is ≈ now + 365 days.
- [ ] **Step 2:** In `ApiKeys::issue`: `$expiresAt ??= now()->addDays((int) config('sanctum.default_key_ttl_days', 365));` and add `'default_key_ttl_days' => env('API_KEY_TTL_DAYS', 365),` to `config/sanctum.php`. Leave `'expiration' => null` (that is a global hard cap; per-token `expires_at` is what we want). Rotation already copies `expires_at` — change `RotateApiKeyHandler.php:30` to pass `null` so a rotated key gets a fresh TTL.
- [ ] **Step 3:** Show `expires_at` in the API-keys UI if not already (check `ListApiKeysHandler` consumers).
- [ ] **Step 4:** PASS → commit `security: default expiry for API keys`.

### Task 14: Production-safe environment defaults

**Files:** `.env.example`, create `.env.production.example`, `app/Providers/AppServiceProvider.php` (boot), test `tests/Unit/Shared/ProductionConfigGuardTest.php`.

- [ ] **Step 1:** `.env.production.example`: copy `.env.example` with `APP_ENV=production`, `APP_DEBUG=false`, `LOG_LEVEL=warning`, `SESSION_SECURE_COOKIE=true`, `SESSION_ENCRYPT=true`, `SESSION_DRIVER=redis`, `CACHE_STORE=redis`, `QUEUE_CONNECTION=redis`, `DB_CONNECTION=pgsql`, `DB_PORT=5432`, `FILESYSTEM_DISK=s3`, `TRUSTED_PROXIES=`, `BCRYPT_ROUNDS=12`.
- [ ] **Step 2:** In `AppServiceProvider::boot`, when `app()->isProduction()` and `config('app.debug')` is true or `config('session.secure')` is not true: `throw new \RuntimeException('Unsafe production config: APP_DEBUG must be false and SESSION_SECURE_COOKIE true.');` Test it by toggling config in a unit test that calls a small extracted static `assertSafeProductionConfig(bool $prod, bool $debug, ?bool $secure)`.
- [ ] **Step 3:** Commit `security: production env template and boot-time config guard`.

### Task 15: Replace `$guarded = []` with explicit `$fillable`

**Files:** `app/Models/{CompanyVerification,Connection,Conversation,IdentityVerification,MemberProfile,MembershipCertificate,MembershipPlan,Message,Motion,MotionEvent}.php` (find all: `grep -rln 'guarded = \[\]' app/Models`).

- [ ] **Step 1:** For each model, list columns actually written: `grep -rn "Record::query()->create\|->update(\[" src/Infrastructure` plus the model's migration. Set `protected $fillable = [ ...those columns... ];` and remove `$guarded = []`.
- [ ] **Step 2:** Add `Model::preventSilentlyDiscardingAttributes(! app()->isProduction());` in `AppServiceProvider::boot` so a missed column fails tests loudly instead of being dropped.
- [ ] **Step 3:** Full suite → PASS (fix any MassAssignment exceptions by adding the column to `$fillable`). Commit `security: explicit fillable on all models`.

### Task 16: Escape JSON-LD in FAQ and audit `icon` component

**Files:** `resources/views/components/faq.blade.php:26`, `resources/views/components/icon.blade.php:85`.

- [ ] **Step 1:** Add `JSON_HEX_TAG | JSON_HEX_AMP | JSON_UNESCAPED_SLASHES` flags to the `json_encode` call (match seo-head's flags).
- [ ] **Step 2:** Test: render the component with an answer containing `</script><script>alert(1)</script>`; assert the output does not contain `</script><script>`.
- [ ] **Step 3:** In `icon.blade.php`, confirm `$inner` comes only from the internal icon map (not a prop). If it can come from a prop, restrict to known names. Commit `security: escape FAQ JSON-LD`.

### Task 17: Dependency audit in CI

**Files:** `.github/workflows/ci.yml`.

- [ ] **Step 1:** Run `composer audit` and `npm audit --omit=dev` locally; upgrade any package with a known advisory (`composer update vendor/pkg --with-dependencies`), re-run tests.
- [ ] **Step 2:** Add CI steps after installs: `composer audit --no-dev` and `npm audit --omit=dev --audit-level=high`.
- [ ] **Step 3:** Commit `ci: fail on vulnerable dependencies`.

**Phase 2 gate:** full suite + pint.

---

## Phase 3 — Scale readiness

### Task 18: Queue every notification and mail, after commit

**Files:** all 16 classes in `app/Notifications/` except `BrandedMessage` (a helper, not a notification — check), `app/Mail/WelcomeMail.php`.

- [ ] **Step 1:** For each notification: `implements ShouldQueue`, `use Queueable;`, call `$this->afterCommit();` in the constructor (add a constructor if none). For `WelcomeMail`: `implements ShouldQueue`, `use Queueable;` and send with `Mail::to(...)->queue(...)` or keep `send()` (ShouldQueue mailables are queued automatically).
- [ ] **Step 2:** Exceptions: `ResetPasswordNotification` and `VerifyEmailNotification` are also fine to queue. Keep `TwoFactorChangedNotification` / `PasswordChangedNotification` queued too.
- [ ] **Step 3:** Tests use `QUEUE_CONNECTION=sync`, so behaviour is unchanged; run full suite. Any test that asserts mail *inside* a transaction that is rolled back by `RefreshDatabase` — sync + afterCommit runs at commit; `RefreshDatabase` wraps tests in a transaction, and Laravel treats that transaction as the "base" level, so afterCommit callbacks still fire. If tests fail on this, use `Notification::fake()` in them.
- [ ] **Step 4:** Add a guard test `tests/Unit/Shared/AllNotificationsQueuedTest.php` that scans `app/Notifications/*.php`, reflects each concrete `Notification` subclass and asserts `ShouldQueue` is implemented.
- [ ] **Step 5:** Commit `perf: queue all notifications and mail after commit`.

### Task 19: Paginate unbounded lists

**Files (from audit):**
- `src/Application/Network/Queries/ListMyConnectionsHandler.php:20-23`
- `src/Application/Network/Queries/GetMemberProfileHandler.php:83,92,98`
- `src/Application/Messaging/Queries/ListConversationsHandler.php:17-33`
- `src/Application/Governance/Queries/ExportMotionsHandler.php:16`
- `app/Http/Controllers/Admin/AdminDashboardController.php:56`
- and the views/controllers that render them

- [ ] **Step 1:** For each list query, add `int $page = 1, int $perPage = 25` to the query object and replace `->get()` with `->paginate($perPage, ['*'], 'page', $page)` (or `cursorPaginate` for conversations ordered by `last_message_at`). Return the paginator; update the Blade view to render `{{ $items->links() }}` (look at an existing paginated admin view for the house style).
- [ ] **Step 2:** `GetMemberProfileHandler`: it loads all connections twice to compute mutual connections/counts — replace with two `count()` queries and one `limit(12)` query for the visible "mutual connections" strip.
- [ ] **Step 3:** `ExportMotionsHandler`: stream with `->lazyById(500)` into the CSV response instead of `get()`.
- [ ] **Step 4:** `AdminDashboardController:56`: replace any `->get()` used only for counting with `->count()`/`selectRaw('status, count(*)')->groupBy('status')`.
- [ ] **Step 5:** Per handler, a test that seeds 30 rows and asserts page 1 has 25 and page 2 has 5. Full module suite → PASS. Commit per module: `perf(network): paginate connections`, `perf(messaging): paginate conversations`, etc.

### Task 20: Aggregate votes instead of loading every voter

**Files:** `src/Application/Governance/Queries/GetMotionHandler.php:50`, `GetMotionAdminHandler.php:35`, related views.

- [ ] **Step 1:** Replace the voter `get()` with a grouped count: `DB::table('motion_votes')->where('motion_id', $id)->selectRaw('choice, count(*) as total')->groupBy('choice')->pluck('total', 'choice')` (check the real table/column names in the migration), plus `->where('user_id', $viewer)->value('choice')` for "your vote". Admin view: paginate the non-anonymous voter list (25/page); for anonymous motions show counts only.
- [ ] **Step 2:** Add index `motion_votes (motion_id, choice)` in a migration if not present.
- [ ] **Step 3:** Tests: counts correct with 3 choices; anonymous motion admin view never contains voter names. Commit `perf(governance): aggregate votes`.

### Task 21: Message poll — no write on every poll, throttled, cacheable

**Files:** `app/Http/Controllers/MessagePollController.php`, `routes/web.php` (poll route), JS that polls (`grep -rn "poll" resources/js`).

- [ ] **Step 1:** Only dispatch `MarkConversationRead` when the poll returned new messages from the other party (or when the client sends `?seen=<lastId>` greater than the stored read pointer). Otherwise do a read-only query.
- [ ] **Step 2:** Add `->middleware('throttle:30,1')` to the poll route; set client interval to 5s visible / 30s when `document.hidden`, with backoff on 429.
- [ ] **Step 3:** Add an `?after=<lastMessageId>` param so the query is `where('id', '>', $after)` (index-friendly); return `204 No Content` when nothing new.
- [ ] **Step 4:** Tests: poll with no new messages makes no `UPDATE` (use `DB::listen` to collect queries and assert none start with `update`); 31st poll in a minute → 429. Commit `perf(messaging): cheap, throttled polling`.

### Task 22: Store emails lowercased; drop `LOWER()` lookups

**Files:** `app/Services/MembershipNotifier.php:46`, `src/Infrastructure/Persistence/Eloquent/Repositories/EloquentMembershipApplicationRepository.php:64`, `src/Application/Network/Support/DirectoryReadModel.php:114,142`, `app/Models/User.php`, membership application model; migration `2026_10_07_100003_lowercase_emails.php`.

- [ ] **Step 1:** Migration: `UPDATE users SET email = LOWER(email)` and same for `membership_applications.email` — first check for collisions: `select lower(email), count(*) from users group by lower(email) having count(*)>1` must return nothing; if it does, stop and report.
- [ ] **Step 2:** Add an Eloquent mutator on both models: `protected function email(): Attribute { return Attribute::make(set: fn (?string $v) => $v === null ? null : mb_strtolower(trim($v))); }`. Also lowercase in `LoginController` credentials and in `ForgotPassword`/`ResetPassword` controllers before lookup.
- [ ] **Step 3:** Replace every `whereRaw('lower(email) = ?', …)` with `where('email', mb_strtolower($email))`, and the `LOWER(ma.email)=LOWER(users.email)` join with plain equality.
- [ ] **Step 4:** Tests: register `Foo@Example.com` → stored `foo@example.com`; login with `FOO@example.com` works; `grep -rni "lower(.*email" src app` returns nothing. Commit `perf: normalise emails to lowercase`.

### Task 23: Redis for cache, sessions, rate limiter and queues; Horizon

**Files:** `composer.json` (add `laravel/horizon`), `config/horizon.php` (published), `config/queue.php`, `.env.example`, `.env.production.example`, `app/Providers/HorizonServiceProvider.php` (gate to admins).

- [ ] **Step 1:** `composer require laravel/horizon` then `$PHP artisan horizon:install`.
- [ ] **Step 2:** `config/queue.php`: set `'after_commit' => true` on `redis` and `database` connections. Horizon supervisors: `default` (notifications, mail; 10 procs), `outbox` (listeners; 10 procs), `webhooks` (5 procs). Route queued listeners/webhook jobs to those queues via `public $queue = '…'` / `onQueue`.
- [ ] **Step 3:** Horizon gate: only `is_admin` users with 2FA (`viewHorizon` gate in `HorizonServiceProvider`), route under `/admin/horizon`.
- [ ] **Step 4:** Local check: start Laragon Redis, set `.env` `CACHE_STORE=redis SESSION_DRIVER=redis QUEUE_CONNECTION=redis`, run `$PHP artisan horizon` in one terminal and click through login + send a connection request; mail appears in Mailpit. Revert local `.env` if desired. Tests remain on `array`/`sync`.
- [ ] **Step 5:** Commit `infra: redis + horizon for cache, sessions and queues`.

### Task 24: Production runtime — nginx + php-fpm, workers, scheduler, migrate job

**Files:** `Dockerfile`, `docker/entrypoint.sh`, create `docker/nginx.conf`, `docker/php-fpm.conf`, `docker/php.ini`, `docker-compose.yml`, `deploy/deploy.sh`, `README.md` (deployment section).

- [ ] **Step 1: Dockerfile** — base `php:8.3-fpm-alpine`; extensions `pdo_pgsql pdo_mysql bcmath intl zip opcache pcntl` + `pecl install redis`; `opcache.enable=1`, `opcache.validate_timestamps=0`, `opcache.memory_consumption=256`; `pm = dynamic`, `pm.max_children` from env (default 32). Build steps: `php artisan config:cache route:cache view:cache event:cache` run at **container start** (they need env), not build. Separate `nginx:alpine` service serving `public/` and proxying `*.php` to `app:9000`.
- [ ] **Step 2: entrypoint** — remove `php artisan migrate --force`. Wait for whichever DB is configured (`DB_CONNECTION` pgsql → port 5432). Run the cache commands. `exec "$@"`.
- [ ] **Step 3: compose services** — `nginx`, `app` (php-fpm), `horizon` (`php artisan horizon`), `outbox` (`php artisan outbox:relay --loop` in a `while true` shell loop), `scheduler` (`php artisan schedule:work`), `migrate` (one-shot `php artisan migrate --force`, `restart: "no"`, others `depends_on: migrate: condition: service_completed_successfully`), `redis:7-alpine`, `postgres:16-alpine` (Phase 4 replaces mysql — for now keep `mysql` and add postgres in Task 26).
- [ ] **Step 4:** Remove the `outbox:relay` everyMinute schedule only if the `outbox` service runs; keep it behind `config('outbox.schedule', true)` so local dev without the worker still works.
- [ ] **Step 5:** `docker compose build && docker compose up -d`; `curl -fsS localhost:8080/up` → 200. Commit `infra: fpm+nginx runtime, workers, scheduler and migrate job`.

### Task 25: Object storage for uploads

**Files:** `config/filesystems.php`, `src/Infrastructure/Persistence/Eloquent/Network/PublicDiskAvatarStore.php:21,26`, `src/Infrastructure/Verification/DiskDocumentVault.php:25`, `composer.json` (`league/flysystem-aws-s3-v3`).

- [ ] **Step 1:** `composer require league/flysystem-aws-s3-v3`. Add config keys `filesystems.avatars_disk` (env `AVATARS_DISK`, default `public`) and `filesystems.documents_disk` (env `DOCUMENTS_DISK`, default `local`). Add an `s3-private` disk (same bucket env, `visibility => private`).
- [ ] **Step 2:** Make both stores read the disk name from config instead of hard-coding. Avatar URLs via `Storage::disk($disk)->url()`; documents keep streaming through `VerificationFileController` (never public URLs).
- [ ] **Step 3:** Tests already use `Storage::fake('public'|'local')` — keep defaults so they pass; add one test that sets `filesystems.avatars_disk = 's3'`, fakes `s3`, uploads an avatar and asserts the file landed on `s3`.
- [ ] **Step 4:** Commit `infra: configurable object storage for avatars and documents`.

**Phase 3 gate:** full suite + pint.

---

## Phase 4 — PostgreSQL

### Task 26: PostgreSQL connection for local, Docker and CI

**Files:** `.env.example`, `docker-compose.yml`, `docker/entrypoint.sh`, `.github/workflows/ci.yml`, `phpunit.xml` (unchanged — sqlite stays for the fast suite), create `phpunit.pgsql.xml`.

- [ ] **Step 1: Local DB** — start Laragon's PostgreSQL 16; create role/db: `psql -U postgres -c "create role fecapme login password 'fecapme'"`, `createdb -U postgres -O fecapme fecapme`, `createdb -U postgres -O fecapme fecapme_test`. Enable extensions as superuser in both DBs: `create extension if not exists pg_trgm; create extension if not exists citext;`
- [ ] **Step 2:** `.env.example`: `DB_CONNECTION=pgsql`, `DB_PORT=5432`, `DB_DATABASE=fecapme`, `DB_USERNAME=fecapme`. In `config/database.php` pgsql connection set `'search_path' => 'public'`, `'sslmode' => env('DB_SSLMODE', 'prefer')`.
- [ ] **Step 3:** `phpunit.pgsql.xml` = copy of `phpunit.xml` with `DB_CONNECTION=pgsql`, `DB_DATABASE=fecapme_test`, `DB_HOST=127.0.0.1`, `DB_PORT=5432`, `DB_USERNAME=fecapme`, `DB_PASSWORD=fecapme`.
- [ ] **Step 4:** CI: add a `test-pgsql` job with `services: postgres: image: postgres:16` (env `POSTGRES_USER/PASSWORD/DB`, health check `pg_isready`), PHP extension `pdo_pgsql`, a step `psql … -c 'create extension if not exists pg_trgm; create extension if not exists citext;'`, then `php artisan test --configuration=phpunit.pgsql.xml`.
- [ ] **Step 5:** compose: replace `mysql` with `postgres:16-alpine` (volume `underground-pg-data`, healthcheck `pg_isready -U $DB_USERNAME`), app env `DB_CONNECTION=pgsql DB_HOST=postgres DB_PORT=5432`; entrypoint waits on 5432 when pgsql.
- [ ] **Step 6:** Commit `infra: postgresql connection for local, docker and ci`.

### Task 27: Make migrations and the suite green on PostgreSQL

- [ ] **Step 1:** `$PHP artisan migrate:fresh --env=testing --database=pgsql` with the pgsql test env (or set env vars inline) → fix every failing migration. Known risks: `storedAs` expressions (Tasks 2/4 — PG syntax `GENERATED ALWAYS AS (...) STORED` is what Laravel emits; the `CASE` expressions are valid PG), `unsignedBigInteger` (fine), `enum` columns (Laravel emits a CHECK constraint on PG — fine), string defaults.
- [ ] **Step 2:** `$PHP artisan test --configuration=phpunit.pgsql.xml` → record failures in a scratch list, group by cause. Expected categories and fixes:
  - **Case-sensitive LIKE** → Task 28.
  - **Numeric aggregates returned as strings** (`GetApiUsageHandler.php:28-52`, `UsageRollup.php:26`) → cast in PHP: `(int) $row->total`, `round((float) $row->avg_ms, 1)`.
  - **Ordering differences** (PG doesn't guarantee order without ORDER BY; ties) → add a tiebreak `->orderBy('id')` to the query, never to the test.
  - **`orderByRaw('last_message_at IS NULL')`** in `ListConversationsHandler.php:20` → replace with `->orderByRaw('last_message_at DESC NULLS LAST')` on pgsql (`DB::getDriverName()` branch) or Laravel's `->orderByDesc('last_message_at')` plus `whereNotNull` union if needed.
  - **Boolean comparisons** (`where('x', 1)` on boolean columns) → `where('x', true)`.
  - **JSON columns** compared as strings → use `whereJsonContains`.
  - **Group-by strictness** (selected non-aggregated columns must be in GROUP BY) → add them or aggregate.
- [ ] **Step 3:** Fix until `phpunit.pgsql.xml` is fully green **and** the default sqlite suite is still green. Commit in small commits per cause: `fix(pgsql): …`.

### Task 28: Case-insensitive search with trigram indexes

**Files:** `src/Application/Network/Support/DirectoryReadModel.php:67-70`, `src/Infrastructure/Verification/EloquentSubmissionRepository.php:117-120`, `src/Application/Governance/Support/MotionFilter.php:23`; create `src/Shared/Persistence/CaseInsensitiveLike.php`; migration `2026_10_07_100004_add_trigram_search_indexes.php`.

- [ ] **Step 1: Helper** used by all three call sites so sqlite/mysql/pgsql all behave the same:

```php
<?php

declare(strict_types=1);

namespace Shared\Persistence;

use Illuminate\Support\Facades\DB;

final class CaseInsensitiveLike
{
    /** 'ilike' on PostgreSQL; 'like' elsewhere (MySQL/SQLite LIKE is already case-insensitive for ASCII). */
    public static function operator(): string
    {
        return DB::getDriverName() === 'pgsql' ? 'ilike' : 'like';
    }

    public static function contains(string $term): string
    {
        return '%'.addcslashes($term, '%_\\').'%';
    }
}
```

- [ ] **Step 2:** Replace `->where('col', 'like', "%{$q}%")` in the three files with `->where('col', CaseInsensitiveLike::operator(), CaseInsensitiveLike::contains($q))` (MotionFilter already escapes — switch it to the helper).
- [ ] **Step 3: Migration** (pgsql only, no-op elsewhere): `CREATE INDEX CONCURRENTLY IF NOT EXISTS member_profiles_display_name_trgm ON member_profiles USING gin (display_name gin_trgm_ops)` and the same for `headline`, `organisation_name`, `users.name`, `motions.title`, and the verification search columns. `CONCURRENTLY` needs `public $withinTransaction = false;` on the migration class.
- [ ] **Step 4:** Test (runs on both configs): a profile named `Ama Mensah` is found by searching `ama` and `MENSAH`. Commit `feat(search): case-insensitive search with trigram indexes`.

### Task 29: Case-insensitive unique emails on PostgreSQL

- [ ] **Step 1:** Migration (pgsql only): `ALTER TABLE users ALTER COLUMN email TYPE citext;` same for `membership_applications.email`. Unique index on users.email is preserved and now case-insensitive. (Task 22 already lowercases on write; this is the safety net.)
- [ ] **Step 2:** Test on pgsql config: inserting `A@x.com` when `a@x.com` exists raises a unique violation; the registration form shows "email already taken". Commit `fix(pgsql): case-insensitive unique emails`.

### Task 30: Index foreign keys and JSON filters

- [ ] **Step 1:** Write a small artisan command `db:missing-fk-indexes` (pgsql only) that runs this query and prints results:

```sql
SELECT c.conrelid::regclass AS table_name, a.attname AS column_name
FROM pg_constraint c
JOIN pg_attribute a ON a.attrelid = c.conrelid AND a.attnum = c.conkey[1]
WHERE c.contype = 'f' AND array_length(c.conkey, 1) = 1
  AND NOT EXISTS (
    SELECT 1 FROM pg_index i
    WHERE i.indrelid = c.conrelid AND i.indkey[0] = c.conkey[1]);
```

- [ ] **Step 2:** For every row (at least `messages.sender_id`, `messages.reported_by`, `connections.blocked_by`), add `$table->index('<col>')` in migration `2026_10_07_100005_index_foreign_keys.php` (driver-agnostic; harmless on MySQL where it may already exist — guard with `Schema::hasIndex`).
- [ ] **Step 3:** Convert `member_profiles.languages`, `sectors`, `supply_chain_roles` to `jsonb` on pgsql (`ALTER TABLE … TYPE jsonb USING …::jsonb`) and add `GIN` indexes. Ensure directory filters use `whereJsonContains` (they become index-backed `@>` on PG).
- [ ] **Step 4:** Re-run the command → no rows. Test suite green on both configs. Commit `perf(pgsql): index foreign keys and JSON filters`.

### Task 31: Data migration from MySQL to PostgreSQL

**Files:** create `app/Console/Commands/CopyMysqlToPgsql.php`; add a `mysql_source` connection in `config/database.php` (env `SOURCE_DB_*`).

- [ ] **Step 1: Command** `db:copy-from-mysql {--chunk=1000} {--only=}`:
  1. Requires target schema already migrated (`migrate --force` on pgsql) and empty (abort if `users` has rows unless `--force`).
  2. `SET session_replication_role = replica;` on pgsql (disables FK triggers during load; needs superuser — document; fallback: copy in FK dependency order).
  3. For each table from `Schema::connection('mysql_source')->getTableListing()` except `migrations`, `cache`, `cache_locks`, `sessions`, `jobs`, `job_batches`, `failed_jobs`: stream `DB::connection('mysql_source')->table($t)->orderBy(<pk>)->lazy($chunk)` and `insert` chunks into pgsql. Convert MySQL `0000-00-00` dates to null, tinyint(1) booleans to bool for columns whose pgsql type is boolean (read types via `Schema::getColumns`), JSON strings passed as-is. Skip generated columns (`pair_low`, `pair_high`, `pending_user_id`).
  4. Reset sequences: for each table with `id`, `SELECT setval(pg_get_serial_sequence('<t>','id'), COALESCE(MAX(id),1)) FROM <t>`; same for `outbox_events.seq`.
  5. Verify: print a table of row counts source vs target; exit non-zero on any mismatch.
- [ ] **Step 2: Test** — a feature test is impractical across two engines; instead add a dry-run mode `--verify-only` and run the command against the local Laragon MySQL → local pgsql. Record counts in the commit message.
- [ ] **Step 3:** Commit `feat(db): mysql to postgresql copy command`.

### Task 32: Cutover runbook

**Files:** create `docs/runbooks/postgres-cutover.md`.

- [ ] **Step 1:** Write the runbook: (1) announce maintenance; (2) `php artisan down`; (3) final MySQL backup (`mysqldump --single-transaction`); (4) `migrate --force` on new PG; (5) `db:copy-from-mysql`; (6) row-count check passes; (7) switch env `DB_CONNECTION=pgsql`, `config:cache`; (8) restart app/horizon/outbox/scheduler; (9) smoke: login, directory search, send message, cast vote, API key call, admin verification approve; (10) `php artisan up`; rollback = point env back to MySQL (untouched) and restart. Keep MySQL read-only for 7 days.
- [ ] **Step 2:** Commit `docs: postgresql cutover runbook`.

### Task 33: Remove MySQL-only bits; make PostgreSQL the default

- [ ] **Step 1:** `grep -rn "mysql" config docker deploy .github README.md .env.example` → update defaults to pgsql; keep `mysql_source` connection for the copy command only. Dockerfile keeps `pdo_mysql` only while the copy command is needed (note it in the runbook).
- [ ] **Step 2:** Make the CI pgsql job required; keep sqlite job for speed.
- [ ] **Step 3:** Commit `chore: postgresql is the default database`.

### Task 34: PostgreSQL operational settings

- [ ] **Step 1:** Add `docker/pgbouncer` service to compose (transaction pooling, `pool_mode=transaction`, `default_pool_size=50`) and point the app at it (`DB_HOST=pgbouncer`, port 6432). Laravel works with transaction pooling as long as no session-level state is used; set `'options' => [PDO::ATTR_EMULATE_PREPARES => true]` for the pgsql connection when `DB_PGBOUNCER=true`.
- [ ] **Step 2:** Add a `pgsql_read` read-replica config (`'read' => ['host' => explode(',', env('DB_READ_HOSTS', env('DB_HOST')))]`, `'sticky' => true`).
- [ ] **Step 3:** Document recommended `postgresql.conf` starting values in the runbook (shared_buffers 25% RAM, effective_cache_size 70%, work_mem 16MB, max_connections 200 behind pgbouncer, `pg_stat_statements` enabled).
- [ ] **Step 4:** Commit `infra: pgbouncer and read replica config`.

---

## Phase 5 — Test coverage gaps

### Task 35: HTTP tests for untested routes

For each route group below, create one feature test file with at minimum: guest is redirected to login; a non-owner/non-admin gets 403/404; the happy path returns 2xx/redirect and changes the DB as expected; invalid input returns validation errors.

- [ ] `tests/Feature/Voting/VotePagesTest.php` — `votes.index`, `votes.show`, `votes.cast`, `votes.update`, `votes.publish`, `votes.cancel`
- [ ] `tests/Feature/Verification/VerificationPagesTest.php` — all `verification.identity.*`, `verification.company.*`, `verification.file` (owner can download; other member 404; admin 200)
- [ ] `tests/Feature/Network/NetworkPagesTest.php` — `network.index`, `network.show`, `network.matches` (block/unblock covered in Tasks 1, 6)
- [ ] `tests/Feature/Admin/AdminVerificationNotesTest.php`, `AdminMotionCancelTest.php`
- [ ] `tests/Feature/Admin/AdminContentCrudTest.php` — events, partners, portfolio, projects, team, settings, plans store/update + create/edit forms (data provider over the resource names)
- [ ] `tests/Feature/Account/TwoFactorCancelTest.php`, `tests/Feature/Content/SitemapTest.php` (XML, 200, contains home URL)

Get route names/params from `$PHP artisan route:list --name=<prefix>`. Commit per file: `test(<module>): cover <routes>`.

---

## Phase 6 — Final verification

### Task 36: Full verification and report

- [ ] `$PHP artisan test` (sqlite) → all pass, count ≥ 681 + new tests.
- [ ] `$PHP artisan test --configuration=phpunit.pgsql.xml` → all pass.
- [ ] `$PHP vendor/bin/pint --test` → clean.
- [ ] `composer audit` and `npm audit --omit=dev` → no high/critical.
- [ ] `docker compose up -d --build` → `/up` 200, Horizon dashboard loads for admin, `outbox` and `scheduler` containers running, a queued mail reaches the log/Mailpit.
- [ ] `db:missing-fk-indexes` → empty.
- [ ] Write `docs/superpowers/plans/2026-10-07-hardening-report.md`: what changed per task, test counts on both engines, anything deferred. Deferred, with separate plans: Reverb websockets for messaging; Meilisearch/Scout if trigram search isn't enough; k6 load test at 50k concurrent against staging; nonce-based full CSP; external penetration test.
- [ ] Use superpowers:finishing-a-development-branch.

<?php

declare(strict_types=1);

namespace Tests\Feature\Verification;

use App\Models\CompanyVerification;
use App\Models\IdentityVerification;
use App\Models\User;
use Application\Verification\Commands\ApproveVerification;
use Application\Verification\Commands\MarkVerificationInReview;
use Application\Verification\Commands\RejectVerification;
use Application\Verification\Commands\RequestVerificationInfo;
use Application\Verification\Commands\WithdrawVerification;
use Domain\Verification\Exceptions\RuleViolated;
use Domain\Verification\Repositories\SubmissionRepository;
use Domain\Verification\VerificationKind;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Notification;
use Infrastructure\Verification\EloquentSubmissionRepository;
use Shared\Bus\CommandBus;
use Tests\TestCase;

/** Status-changing handlers read the submission with a row lock, then re-check it. */
final class ReviewDecisionRaceTest extends TestCase
{
    use RefreshDatabase;

    /** @var list<string> */
    private array $locked = [];

    protected function setUp(): void
    {
        parent::setUp();
        Notification::fake();

        $locked = &$this->locked;
        $this->app->instance(SubmissionRepository::class, new class(new EloquentSubmissionRepository, $locked) implements SubmissionRepository
        {
            public function __construct(private SubmissionRepository $inner, private array &$locked) {}

            public function emailVerified(int $userId): bool
            {
                return $this->inner->emailVerified($userId);
            }

            public function isAdmin(int $userId): bool
            {
                return $this->inner->isAdmin($userId);
            }

            public function find(VerificationKind $kind, int $id, bool $excludeDrafts = false, bool $forUpdate = false): IdentityVerification|CompanyVerification|null
            {
                if ($forUpdate) {
                    $this->locked[] = 'find';
                }

                return $this->inner->find($kind, $id, $excludeDrafts, $forUpdate);
            }

            public function latest(int $userId, VerificationKind $kind): IdentityVerification|CompanyVerification|null
            {
                return $this->inner->latest($userId, $kind);
            }

            public function active(int $userId, VerificationKind $kind, bool $forUpdate = false): IdentityVerification|CompanyVerification|null
            {
                if ($forUpdate) {
                    $this->locked[] = 'active';
                }

                return $this->inner->active($userId, $kind, $forUpdate);
            }

            public function currentApprovalExpiry(int $userId, VerificationKind $kind): ?\DateTimeInterface
            {
                return $this->inner->currentApprovalExpiry($userId, $kind);
            }

            public function history(int $userId, VerificationKind $kind): array
            {
                return $this->inner->history($userId, $kind);
            }

            public function createDraft(int $userId, VerificationKind $kind): IdentityVerification|CompanyVerification
            {
                return $this->inner->createDraft($userId, $kind);
            }

            public function update(IdentityVerification|CompanyVerification $row, array $attributes): void
            {
                $this->inner->update($row, $attributes);
            }

            public function deleteDraft(IdentityVerification|CompanyVerification $row): void
            {
                $this->inner->deleteDraft($row);
            }

            public function recordEvent(IdentityVerification|CompanyVerification $row, string $event, ?int $actorId = null, ?string $note = null, array $meta = []): void
            {
                $this->inner->recordEvent($row, $event, $actorId, $note, $meta);
            }

            public function queue(?VerificationKind $type, string $status, string $search): Collection
            {
                return $this->inner->queue($type, $status, $search);
            }

            public function lapsedApprovals(VerificationKind $kind): iterable
            {
                return $this->inner->lapsedApprovals($kind);
            }

            public function purgeable(VerificationKind $kind, \DateTimeInterface $cutoff): iterable
            {
                return $this->inner->purgeable($kind, $cutoff);
            }

            public function strippable(VerificationKind $kind, \DateTimeInterface $before): iterable
            {
                return $this->inner->strippable($kind, $before);
            }
        });
    }

    private function bus(): CommandBus
    {
        return $this->app->make(CommandBus::class);
    }

    private function admin(): User
    {
        return User::factory()->create(['is_admin' => true]);
    }

    public function test_every_review_decision_locks_the_submission(): void
    {
        $admin = $this->admin();

        $this->bus()->dispatch(new MarkVerificationInReview(VerificationKind::Identity, IdentityVerification::factory()->submitted()->create()->id, $admin->id));
        $this->bus()->dispatch(new RequestVerificationInfo(VerificationKind::Identity, IdentityVerification::factory()->submitted()->create()->id, $admin->id, 'Please send a clearer scan'));
        $this->bus()->dispatch(new ApproveVerification(VerificationKind::Identity, IdentityVerification::factory()->submitted()->create()->id, $admin->id));
        $this->bus()->dispatch(new RejectVerification(VerificationKind::Identity, IdentityVerification::factory()->submitted()->create()->id, $admin->id, 'other'));

        $this->assertSame(['find', 'find', 'find', 'find'], $this->locked);
    }

    public function test_withdrawing_locks_the_open_submission(): void
    {
        $row = IdentityVerification::factory()->submitted()->create();

        $this->bus()->dispatch(new WithdrawVerification((int) $row->user_id, VerificationKind::Identity));

        $this->assertSame(['active'], $this->locked);
    }

    public function test_a_decision_on_an_already_decided_submission_is_rejected(): void
    {
        $admin = $this->admin();
        $row = IdentityVerification::factory()->submitted()->create();
        $this->bus()->dispatch(new ApproveVerification(VerificationKind::Identity, $row->id, $admin->id));

        try {
            $this->bus()->dispatch(new RejectVerification(VerificationKind::Identity, $row->id, $admin->id, 'other'));
            $this->fail('expected a violation');
        } catch (RuleViolated) {
            $this->assertSame('approved', $row->refresh()->status);
        }
    }
}

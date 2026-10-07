<?php

declare(strict_types=1);

namespace Tests\Feature\Verification;

use App\Models\CompanyVerification;
use App\Models\IdentityVerification;
use App\Models\User;
use App\Notifications\VerificationDecisionNotification;
use Application\Verification\Commands\ApproveVerification;
use Application\Verification\Commands\PurgeExpiredVerifications;
use Application\Verification\Commands\RejectVerification;
use Application\Verification\Commands\RequestVerificationInfo;
use Application\Verification\Commands\SaveVerificationDetails;
use Application\Verification\Commands\StartVerification;
use Application\Verification\Commands\SubmitVerification;
use Application\Verification\Commands\UploadVerificationFiles;
use Application\Verification\Commands\WithdrawVerification;
use Application\Verification\Queries\GetVerificationDocument;
use Application\Verification\Queries\GetVerificationStatus;
use Domain\Verification\Exceptions\NotPermitted;
use Domain\Verification\Exceptions\RuleViolated;
use Domain\Verification\Exceptions\SubmissionNotFound;
use Domain\Verification\VerificationKind;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Shared\Bus\CommandBus;
use Shared\Bus\QueryBus;
use Shared\Events\DomainEvent;
use Shared\Outbox\Outbox;
use Tests\TestCase;

/** Handler-level tests: the Verification rules and the events they raise, without HTTP. */
final class VerificationHandlersTest extends TestCase
{
    use RefreshDatabase;

    /** @var list<DomainEvent> */
    private array $events = [];

    protected function setUp(): void
    {
        parent::setUp();
        Notification::fake();
        Storage::fake('local');

        $events = &$this->events;
        $this->app->instance(Outbox::class, new class($events) extends Outbox
        {
            public function __construct(private array &$sink) {}

            public function record(DomainEvent ...$events): void
            {
                array_push($this->sink, ...$events);
            }
        });
    }

    private function bus(): CommandBus
    {
        return $this->app->make(CommandBus::class);
    }

    private function member(): User
    {
        return User::factory()->create(['email_verified_at' => now()]);
    }

    private function admin(): User
    {
        return User::factory()->create(['is_admin' => true]);
    }

    /** @return list<string> */
    private function eventTypes(): array
    {
        return array_map(fn (DomainEvent $e) => $e->type(), $this->events);
    }

    public function test_full_identity_flow_raises_submitted_then_verified(): void
    {
        $user = $this->member();
        $this->bus()->dispatch(new StartVerification($user->id, VerificationKind::Identity));
        $row = IdentityVerification::query()->where('user_id', $user->id)->firstOrFail();
        $row->forceFill(['consent_at' => now()])->save();

        $this->bus()->dispatch(new SaveVerificationDetails($user->id, VerificationKind::Identity, [
            'document_type' => 'passport', 'document_country' => 'GB', 'full_name_on_document' => $user->name,
            'date_of_birth' => '1985-04-12', 'document_expiry' => now()->addYears(3)->toDateString(), 'document_number_last4' => 'ab 1234',
        ]));
        $missing = $this->bus()->dispatch(new UploadVerificationFiles($user->id, VerificationKind::Identity, [
            'front' => UploadedFile::fake()->image('front.jpg', 900, 900),
        ]));
        $this->assertSame([], $missing);
        $this->assertSame('1234', $row->refresh()->document_number_last4);

        $this->bus()->dispatch(new SubmitVerification($user->id, VerificationKind::Identity));
        $this->assertSame('submitted', $row->refresh()->status);

        $admin = $this->admin();
        $this->bus()->dispatch(new ApproveVerification(VerificationKind::Identity, $row->id, $admin->id, 'Looks fine'));

        $this->assertSame(['verification.submitted.v1', 'verification.identity.verified.v1'], $this->eventTypes());
        $verified = $this->events[1];
        $this->assertSame((string) $row->id, $verified->aggregateId());
        $this->assertSame((string) $admin->id, $verified->actorId());
        $this->assertSame($user->id, $verified->payload()['member_id']);
        $this->assertArrayNotHasKey('full_name_on_document', $verified->payload(), 'events never carry personal data');
        $this->assertTrue($row->refresh()->isApproved());
        Notification::assertSentTo($user, VerificationDecisionNotification::class);
    }

    public function test_incomplete_drafts_cannot_be_submitted(): void
    {
        $user = $this->member();
        IdentityVerification::factory()->create(['user_id' => $user->id, 'status' => 'draft']);

        $this->expectException(RuleViolated::class);
        try {
            $this->bus()->dispatch(new SubmitVerification($user->id, VerificationKind::Identity));
        } finally {
            $this->assertSame([], $this->events);
        }
    }

    public function test_unverified_email_cannot_start(): void
    {
        $user = User::factory()->create(['email_verified_at' => null]);

        $this->expectException(NotPermitted::class);
        $this->bus()->dispatch(new StartVerification($user->id, VerificationKind::Company));
    }

    public function test_approving_a_company_raises_the_company_event(): void
    {
        $row = CompanyVerification::factory()->submitted()->create();
        $this->bus()->dispatch(new ApproveVerification(VerificationKind::Company, $row->id, $this->admin()->id));

        $this->assertSame(['verification.company.verified.v1'], $this->eventTypes());
    }

    public function test_rejection_records_reason_and_event(): void
    {
        $row = IdentityVerification::factory()->submitted()->create();
        $this->bus()->dispatch(new RejectVerification(VerificationKind::Identity, $row->id, $this->admin()->id, 'unreadable', 'Please rescan'));

        $this->assertSame(['verification.rejected.v1'], $this->eventTypes());
        $this->assertSame('unreadable', $this->events[0]->payload()['reason']);
        $this->assertStringContainsString('Please rescan', (string) $row->refresh()->rejection_reason);
        $this->assertSame('rejected', $row->status);
    }

    public function test_reviewers_cannot_review_their_own_or_as_non_admins_or_twice(): void
    {
        $admin = $this->admin();
        $own = IdentityVerification::factory()->submitted()->create(['user_id' => $admin->id]);
        $other = IdentityVerification::factory()->submitted()->create();

        try {
            $this->bus()->dispatch(new ApproveVerification(VerificationKind::Identity, $own->id, $admin->id));
            $this->fail('own submission');
        } catch (NotPermitted) {
            $this->assertSame('submitted', $own->refresh()->status);
        }

        try {
            $this->bus()->dispatch(new RejectVerification(VerificationKind::Identity, $other->id, $this->member()->id, 'other'));
            $this->fail('non admin');
        } catch (NotPermitted) {
            $this->assertSame('submitted', $other->refresh()->status);
        }

        $this->bus()->dispatch(new ApproveVerification(VerificationKind::Identity, $other->id, $admin->id));
        $this->expectException(RuleViolated::class);
        $this->bus()->dispatch(new ApproveVerification(VerificationKind::Identity, $other->id, $admin->id));
    }

    public function test_request_info_keeps_it_in_review_and_raises_no_event(): void
    {
        $row = IdentityVerification::factory()->submitted()->create();
        $this->bus()->dispatch(new RequestVerificationInfo(VerificationKind::Identity, $row->id, $this->admin()->id, 'Add the back side'));

        $this->assertSame('in_review', $row->refresh()->status);
        $this->assertSame('Add the back side', $row->info_request);
        $this->assertSame([], $this->events);
    }

    public function test_status_query_summarises_each_kind(): void
    {
        $user = $this->member();
        IdentityVerification::factory()->approved()->create(['user_id' => $user->id]);
        CompanyVerification::factory()->inReview()->create(['user_id' => $user->id]);

        $status = $this->app->make(QueryBus::class)->ask(new GetVerificationStatus($user->id));

        $this->assertSame('approved', $status->identity);
        $this->assertSame('in_review', $status->company);
        $this->assertNotNull($status->identityExpiresAt);
        $this->assertNull($status->companyExpiresAt);
        $this->assertSame(['status' => 'in_review', 'verified' => false, 'expires_at' => null], $status->toApi()['company']);
    }

    public function test_documents_are_served_to_the_owner_and_staff_only(): void
    {
        $owner = $this->member();
        $row = IdentityVerification::factory()->submitted()->create([
            'user_id' => $owner->id,
            'files' => ['front' => ['path' => 'verification/'.$owner->id.'/f.png', 'name' => 'f.png', 'mime' => 'image/png', 'size' => 3]],
        ]);
        Storage::disk('local')->put('verification/'.$owner->id.'/f.png', 'png');
        $ask = fn (int $who) => $this->app->make(QueryBus::class)->ask(new GetVerificationDocument(VerificationKind::Identity, $row->id, 'front', $who));

        $this->assertSame('png', $ask($owner->id)->contents);
        $this->assertSame('png', $ask($this->admin()->id)->contents);
        $this->expectException(SubmissionNotFound::class);
        $ask($this->member()->id);
    }

    public function test_withdrawing_deletes_files_and_personal_data(): void
    {
        $user = $this->member();
        Storage::disk('local')->put('verification/1/doc.png', 'x');
        $row = IdentityVerification::factory()->submitted()->create([
            'user_id' => $user->id,
            'files' => ['front' => ['path' => 'verification/1/doc.png', 'name' => 'doc.png', 'mime' => 'image/png', 'size' => 1]],
        ]);

        $this->bus()->dispatch(new WithdrawVerification($user->id, VerificationKind::Identity));

        Storage::disk('local')->assertMissing('verification/1/doc.png');
        $row->refresh();
        $this->assertSame('withdrawn', $row->status);
        $this->assertNull($row->date_of_birth_encrypted);
        $this->assertNotNull($row->files_purged_at);
    }

    public function test_retention_job_expires_lapsed_approvals_and_purges_old_rejections(): void
    {
        Storage::disk('local')->put('verification/9/old.png', 'x');
        $old = IdentityVerification::factory()->rejected()->create([
            'reviewed_at' => now()->subDays(45),
            'files' => ['front' => ['path' => 'verification/9/old.png', 'name' => 'old.png', 'mime' => 'image/png', 'size' => 1]],
        ]);
        $lapsed = CompanyVerification::factory()->approved()->create(['expires_at' => now()->subDay()]);

        $result = $this->bus()->dispatch(new PurgeExpiredVerifications);

        $this->assertSame(1, $result['expired']);
        $this->assertSame(1, $result['purged']);
        $this->assertSame('expired', $lapsed->refresh()->status);
        Storage::disk('local')->assertMissing('verification/9/old.png');
        $this->assertNotNull($old->refresh()->files_purged_at);
    }
}

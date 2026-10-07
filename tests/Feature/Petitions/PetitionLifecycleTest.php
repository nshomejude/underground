<?php

declare(strict_types=1);

namespace Tests\Feature\Petitions;

use App\Models\User;
use Application\Petitions\Commands\DeliverPetition;
use Application\Petitions\Commands\IssueSignatoryCertificate;
use Application\Petitions\Commands\ModeratePetition;
use Application\Petitions\Commands\RevokeSignature;
use Application\Petitions\Commands\SignPetition;
use Application\Petitions\Support\PetitionCertificates;
use Domain\Shared\Contracts\CompanyStanding;
use Domain\Shared\Exceptions\RuleViolation;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Infrastructure\Petitions\Models\PetitionCertificateModel;
use Infrastructure\Petitions\Models\PetitionSignatureModel;
use Shared\Certificates\CertificateIssuer;

final class PetitionLifecycleTest extends PetitionsTestCase
{
    public function test_a_member_in_good_standing_submits_a_draft_and_an_event_is_recorded(): void
    {
        $author = $this->voter('Author Person');
        $petition = $this->draft($author);

        $this->assertSame('draft', $petition->status);
        $this->assertSame($author->id, $petition->created_by);
        $this->assertCount(1, $this->recordedEvents('petitions.petition.submitted.v1'));
        $this->assertSame(1, DB::table('petition_history')->where('petition_id', $petition->id)->count());
    }

    public function test_members_not_in_good_standing_cannot_start_or_sign(): void
    {
        $outsider = User::factory()->create();

        try {
            $this->draft($outsider);
            $this->fail('Expected a violation');
        } catch (RuleViolation $e) {
            $this->assertSame(403, $e->status());
        }

        $petition = $this->openPetition();
        $this->expectException(RuleViolation::class);
        $this->bus()->dispatch(new SignPetition($petition->id, $outsider->id));
    }

    public function test_approval_opens_the_petition_with_an_audit_trail(): void
    {
        $petition = $this->openPetition();

        $this->assertSame('open', $petition->status);
        $this->assertNotNull($petition->opened_at);
        $event = $this->recordedEvents('petitions.petition.opened.v1')[0];
        $this->assertSame((string) $petition->id, $event['payload']['petition_id']);
        $this->assertSame($petition->created_by, $event['payload']['member_id']);
        $this->assertTrue(DB::table('petition_history')->where('petition_id', $petition->id)->where('action', 'approved')->exists());
    }

    public function test_rejection_needs_a_reason(): void
    {
        $petition = $this->draft();

        try {
            $this->bus()->dispatch(new ModeratePetition($petition->id, $this->admin()->id, false));
            $this->fail('Expected a violation');
        } catch (RuleViolation $e) {
            $this->assertSame('note', $e->field());
        }

        $this->bus()->dispatch(new ModeratePetition($petition->id, $this->admin()->id, false, 'Duplicate of an open petition'));
        $this->assertSame('rejected', $petition->refresh()->status);
        $this->assertCount(1, $this->recordedEvents('petitions.petition.rejected.v1'));
    }

    public function test_a_member_signs_once_and_can_withdraw_and_resign(): void
    {
        $petition = $this->openPetition();
        $signer = $this->voter('Signer One');

        $this->bus()->dispatch(new SignPetition($petition->id, $signer->id, 'CEO', 'Long overdue', '10.0.0.1'));
        $this->assertSame(1, $petition->refresh()->signatures_count);
        $row = PetitionSignatureModel::query()->firstOrFail();
        $this->assertNotSame('10.0.0.1', $row->ip_hash);
        $this->assertSame(['petition_id' => (string) $petition->id, 'member_id' => $signer->id], $this->recordedEvents('petitions.petition.signed.v1')[0]['payload']);

        try {
            $this->bus()->dispatch(new SignPetition($petition->id, $signer->id));
            $this->fail('Expected a conflict');
        } catch (RuleViolation $e) {
            $this->assertSame(409, $e->status());
        }

        $this->bus()->dispatch(new RevokeSignature($petition->id, $signer->id));
        $this->assertSame(0, $petition->refresh()->signatures_count);

        $this->bus()->dispatch(new SignPetition($petition->id, $signer->id));
        $this->assertSame(1, $petition->refresh()->signatures_count);
        $this->assertSame(1, PetitionSignatureModel::query()->count());
    }

    public function test_the_unique_index_blocks_a_double_signature_race(): void
    {
        $petition = $this->openPetition();
        $signer = $this->voter('Racer');
        $this->bus()->dispatch(new SignPetition($petition->id, $signer->id));

        $this->expectException(UniqueConstraintViolationException::class);
        PetitionSignatureModel::query()->create([
            'petition_id' => $petition->id, 'user_id' => $signer->id, 'signer_name' => 'Racer', 'signed_at' => now(),
        ]);
    }

    public function test_drafts_cannot_be_signed(): void
    {
        $petition = $this->draft();

        $this->expectException(RuleViolation::class);
        $this->bus()->dispatch(new SignPetition($petition->id, $this->voter('Early')->id));
    }

    public function test_a_successful_close_issues_a_hashed_signed_record_certificate(): void
    {
        $petition = $this->closedPetition([$this->voter('Ada Obi'), $this->voter('Ben Eze')]);

        $this->assertSame('closed', $petition->status);
        $this->assertSame('succeeded', $petition->outcome);
        $closed = $this->recordedEvents('petitions.petition.closed.v1')[0]['payload'];
        $this->assertSame(['petition_id' => (string) $petition->id, 'signatures' => 2, 'outcome' => 'succeeded'], $closed);

        $certificate = PetitionCertificateModel::query()->where('kind', 'petition_record')->firstOrFail();
        $this->assertMatchesRegularExpression('/^PET-\d{4}-\d{6}$/', (string) $certificate->serial);
        $this->assertSame(2, $certificate->signatures_count);
        $this->assertTrue(CertificateIssuer::looksLikeToken($certificate->verify_token));
        Storage::disk('local')->assertExists((string) $certificate->pdf_path);
        $this->assertSame(hash('sha256', Storage::disk('local')->get((string) $certificate->pdf_path)), $certificate->pdf_sha256);
        $this->assertSame(hash_hmac('sha256', (string) $certificate->pdf_sha256, 'test-key'), $certificate->signature);

        $issued = $this->recordedEvents('petitions.certificate.issued.v1')[0]['payload'];
        $this->assertSame((string) $certificate->id, $issued['certificate_id']);
        $this->assertSame($certificate->verify_token, $issued['verify_token']);
    }

    public function test_the_record_hash_is_stable_for_the_same_content(): void
    {
        $petition = $this->closedPetition([$this->voter('Ada Obi'), $this->voter('Ben Eze')]);
        $certificate = PetitionCertificateModel::query()->firstOrFail();

        $again = $this->app->make(CertificateIssuer::class)->contentHash(PetitionCertificates::canonical($petition));
        $this->assertSame($certificate->content_hash, $again);
    }

    public function test_a_failed_close_issues_no_certificate_and_cannot_be_delivered(): void
    {
        $petition = $this->closedPetition([$this->voter('Lonely')], goal: 5);

        $this->assertSame('failed', $petition->outcome);
        $this->assertSame(0, PetitionCertificateModel::query()->count());

        $this->expectException(RuleViolation::class);
        $this->bus()->dispatch(new DeliverPetition($petition->id, $this->admin()->id, 'Handed over'));
    }

    public function test_delivery_is_recorded_and_signers_get_participation_certificates_once(): void
    {
        $ada = $this->voter('Ada Obi');
        $petition = $this->closedPetition([$ada, $this->voter('Ben Eze')]);

        $this->bus()->dispatch(new DeliverPetition($petition->id, $this->admin()->id, 'Delivered to the Minister on 3 Nov'));
        $this->assertSame('delivered', $petition->refresh()->status);
        $this->assertCount(1, $this->recordedEvents('petitions.petition.delivered.v1'));
        $this->assertSame(1, PetitionCertificateModel::query()->where('kind', 'petition_record')->count());

        $first = $this->bus()->dispatch(new IssueSignatoryCertificate($petition->id, $ada->id));
        $second = $this->bus()->dispatch(new IssueSignatoryCertificate($petition->id, $ada->id));
        $this->assertSame($first, $second);
        $this->assertMatchesRegularExpression('/^PES-/', (string) PetitionCertificateModel::query()->findOrFail($first)->serial);

        $this->expectException(RuleViolation::class);
        $this->bus()->dispatch(new IssueSignatoryCertificate($petition->id, $this->voter('Never Signed')->id));
    }

    public function test_the_scheduler_closes_only_due_petitions(): void
    {
        $due = $this->openPetition();
        $notDue = $this->openPetition();
        $this->bus()->dispatch(new SignPetition($due->id, $this->voter('S1')->id));
        $this->bus()->dispatch(new SignPetition($due->id, $this->voter('S2')->id));

        $this->travel(11)->days();

        $notDue->forceFill(['closes_at' => now()->addDay()])->save();

        $this->artisan('petitions:close-expired')->assertSuccessful();

        $this->assertSame('closed', $due->refresh()->status);
        $this->assertSame('succeeded', $due->outcome);
        $this->assertSame('open', $notDue->refresh()->status);
        $this->assertSame(1, PetitionCertificateModel::query()->count());
    }

    public function test_the_standing_contract_is_respected(): void
    {
        $petition = $this->openPetition();
        $signer = $this->voter('Lapsed Member');

        $this->app->bind(CompanyStanding::class, fn () => new class implements CompanyStanding
        {
            public function isInGoodStanding(int $userId): bool
            {
                return false;
            }
        });

        $this->expectException(RuleViolation::class);
        $this->bus()->dispatch(new SignPetition($petition->id, $signer->id));
    }
}

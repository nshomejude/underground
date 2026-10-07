<?php

declare(strict_types=1);

namespace Tests\Feature\Petitions;

use App\Services\Verification\MembershipCertificateResolver;
use Application\Petitions\Commands\IssueSignatoryCertificate;
use Application\Petitions\Commands\RevokePetitionCertificate;
use Infrastructure\Petitions\Models\PetitionCertificateModel;
use Infrastructure\Petitions\PetitionCertificateResolver;
use Shared\Verification\VerifiableResolver;

final class PetitionVerifyTest extends PetitionsTestCase
{
    public function test_membership_is_the_first_resolver_and_petitions_are_on_the_chain(): void
    {
        $resolvers = iterator_to_array($this->app->tagged(VerifiableResolver::TAG), false);
        $classes = array_map(static fn (object $r) => $r::class, $resolvers);

        $this->assertSame(MembershipCertificateResolver::class, $classes[0]);
        $this->assertContains(PetitionCertificateResolver::class, $classes);
    }

    public function test_a_record_certificate_verifies_with_public_facts(): void
    {
        $petition = $this->closedPetition([$this->voter('Ada Obi'), $this->voter('Ben Eze')]);
        $certificate = PetitionCertificateModel::query()->firstOrFail();

        $this->get(route('verify.show', $certificate->verify_token))
            ->assertOk()
            ->assertSee('Credential verified')
            ->assertSee('Petition record certificate')
            ->assertSee($petition->title)
            ->assertSee((string) $certificate->serial)
            ->assertSee($certificate->content_hash)
            ->assertDontSee('Ada Obi');
    }

    public function test_a_participation_certificate_shows_a_masked_signer(): void
    {
        $ada = $this->voter('Ada Obiora');
        $petition = $this->closedPetition([$ada, $this->voter('Ben Eze')]);
        $id = $this->bus()->dispatch(new IssueSignatoryCertificate($petition->id, $ada->id));
        $certificate = PetitionCertificateModel::query()->findOrFail($id);

        $this->get(route('verify.show', $certificate->verify_token))
            ->assertOk()
            ->assertSee('Petition participation certificate')
            ->assertSee('Ada O.')
            ->assertDontSee('Obiora');
    }

    public function test_a_revoked_certificate_is_flagged(): void
    {
        $this->closedPetition([$this->voter('Ada Obi'), $this->voter('Ben Eze')]);
        $certificate = PetitionCertificateModel::query()->firstOrFail();

        $this->bus()->dispatch(new RevokePetitionCertificate($certificate->id, $this->admin()->id, 'Issued in error'));

        $this->get(route('verify.show', $certificate->verify_token))
            ->assertOk()
            ->assertSee('Credential revoked');
        $this->assertCount(1, $this->recordedEvents('petitions.certificate.revoked.v1'));
    }

    public function test_unknown_petition_tokens_are_404(): void
    {
        $this->get(route('verify.show', str_repeat('A', 32)))->assertNotFound()->assertSee('No matching credential');
    }
}

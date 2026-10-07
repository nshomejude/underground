<?php

declare(strict_types=1);

namespace Tests\Feature\Petitions;

use App\Models\User;
use Application\Petitions\Commands\ClosePetition;
use Application\Petitions\Commands\CreatePetition;
use Application\Petitions\Commands\ModeratePetition;
use Application\Petitions\Commands\SignPetition;
use Illuminate\Support\Facades\Storage;
use Infrastructure\Petitions\Models\PetitionModel;
use Shared\Bus\CommandBus;
use Tests\Feature\Governance\GovernanceTestCase;

abstract class PetitionsTestCase extends GovernanceTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('local');
        config(['certificates.disk' => null, 'filesystems.documents_disk' => 'local', 'certificates.signing_key' => 'test-key']);
    }

    protected function bus(): CommandBus
    {
        return $this->app->make(CommandBus::class);
    }

    /** @return array<string, mixed> */
    protected function payload(array $over = []): array
    {
        return $over + [
            'title' => 'Lower the port handling fees for SMEs',
            'summary' => 'Port fees cost small exporters twice what large firms pay.',
            'demands' => 'Align SME port handling fees with the published large-shipper tariff by next quarter.',
            'target_authority' => 'Ministry of Transport',
            'signature_goal' => 2,
            'closes_at' => now()->addDays(10)->toIso8601String(),
        ];
    }

    protected function draft(?User $author = null, array $over = []): PetitionModel
    {
        $author ??= $this->voter('Author Person');
        $p = $this->payload($over);

        $id = $this->bus()->dispatch(new CreatePetition(
            $author->id, $p['title'], $p['summary'], $p['demands'], $p['target_authority'], $p['category'] ?? null, (int) $p['signature_goal'], $p['closes_at'],
        ));

        return PetitionModel::query()->findOrFail($id);
    }

    protected function openPetition(?User $author = null, array $over = []): PetitionModel
    {
        $petition = $this->draft($author, $over);
        $this->bus()->dispatch(new ModeratePetition($petition->id, $this->admin()->id, true));

        return $petition->refresh();
    }

    /** An open petition with the given signers, then closed (succeeded when signers >= goal). */
    protected function closedPetition(array $signers, int $goal = 2): PetitionModel
    {
        $petition = $this->openPetition(null, ['signature_goal' => $goal]);

        foreach ($signers as $signer) {
            $this->bus()->dispatch(new SignPetition($petition->id, $signer->id, 'Director'));
        }

        $this->bus()->dispatch(new ClosePetition($petition->id, null));

        return $petition->refresh();
    }
}

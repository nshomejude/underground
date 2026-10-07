<?php

declare(strict_types=1);

namespace Tests\Feature\Proposals;

use App\Models\User;
use Application\Governance\Proposals\Commands\CreateProposal;
use Application\Governance\Proposals\Commands\SupportProposal;
use Shared\Bus\CommandBus;
use Tests\Feature\Governance\GovernanceTestCase;

abstract class ProposalTestCase extends GovernanceTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        config(['proposals.support_threshold' => 2]);
    }

    protected function bus(): CommandBus
    {
        return $this->app->make(CommandBus::class);
    }

    protected function staff(): User
    {
        $admin = $this->admin();
        $admin->forceFill(['two_factor_secret' => 'secret', 'two_factor_confirmed_at' => now()])->save();

        return $admin;
    }

    /** @return array<string, mixed> */
    protected function payload(array $over = []): array
    {
        return $over + [
            'title' => 'Lower port handling fees for SMEs',
            'problem' => 'Port handling fees make small exporters uncompetitive in the region.',
            'proposed_change' => 'Advocate a reduced fee band for members exporting under 10 containers a month.',
            'rationale' => 'Comparable ports already offer such bands.',
            'category' => 'advocacy',
            'sector' => 'Logistics',
            'attachments' => [['name' => 'Fee study', 'url' => 'https://example.org/study.pdf']],
        ];
    }

    protected function submittedProposal(?User $author = null): int
    {
        $author ??= $this->voter('Author');

        return (int) $this->bus()->dispatch(new CreateProposal($author->id, $this->payload(), submit: true));
    }

    protected function support(int $proposalId, User ...$members): void
    {
        foreach ($members as $m) {
            $this->bus()->dispatch(new SupportProposal($proposalId, $m->id));
        }
    }
}

<?php

declare(strict_types=1);

namespace Tests\Unit\Governance;

use Domain\Governance\Policies\VotingPolicy;
use Domain\Governance\ValueObjects\MemberStanding;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class VotingPolicyTest extends TestCase
{
    private function member(int $rank, bool $verified = true, bool $admin = false, bool $network = true): MemberStanding
    {
        return new MemberStanding(1, $admin, $rank, $verified, $network);
    }

    /** @return array<string, array{int, bool, bool, int, bool}> rank, verified, admin, minRank, expected */
    public static function voteCases(): array
    {
        return [
            'sovereign on rank 3' => [3, true, false, 3, true],
            'principal on rank 3' => [2, true, false, 3, false],
            'principal on rank 2' => [2, true, false, 2, true],
            'affiliate on rank 1' => [1, true, false, 1, true],
            'affiliate on rank 2' => [1, true, false, 2, false],
            'unverified sovereign' => [3, false, false, 1, false],
            'non member' => [0, true, false, 1, false],
            'admin always' => [0, false, true, 3, true],
        ];
    }

    #[DataProvider('voteCases')]
    public function test_can_vote(int $rank, bool $verified, bool $admin, int $minRank, bool $expected): void
    {
        $this->assertSame($expected, (new VotingPolicy)->canVote($this->member($rank, $verified, $admin), $minRank));
    }

    public function test_voting_on_a_motion_also_needs_network_access(): void
    {
        $policy = new VotingPolicy;

        $this->assertTrue($policy->canVoteOnMotion($this->member(2), 2));
        $this->assertFalse($policy->canVoteOnMotion($this->member(2, network: false), 2));
        $this->assertFalse($policy->canVoteOnMotion($this->member(0, admin: true, network: false), 1));
    }

    public function test_creating_motions_needs_the_creator_rank_and_identity_or_staff(): void
    {
        $policy = new VotingPolicy(3);

        $this->assertTrue($policy->canCreateMotion($this->member(3)));
        $this->assertFalse($policy->canCreateMotion($this->member(2)));
        $this->assertFalse($policy->canCreateMotion($this->member(3, verified: false)));
        $this->assertTrue($policy->canCreateMotion($this->member(0, verified: false, admin: true)));
        $this->assertTrue((new VotingPolicy(2))->canCreateMotion($this->member(2)));
    }
}

<?php

declare(strict_types=1);

namespace Tests\Unit\Governance;

use Domain\Governance\Services\MotionNarrative;
use Domain\Governance\Services\TallyCalculator;
use Domain\Governance\ValueObjects\MotionSnapshot;
use PHPUnit\Framework\TestCase;

final class TallyCalculatorTest extends TestCase
{
    /** @param list<string> $choices */
    private function motion(string $kind = 'decision', int $quorum = 1, float $threshold = 50.0, bool $weighted = false, array $choices = ['For', 'Against', 'Abstain']): MotionSnapshot
    {
        return new MotionSnapshot(1, 1, 'M', 'open', $kind, 1, $choices, $quorum, $threshold, false, true, $weighted, 'after_close', null, null, null, false);
    }

    /** @return list<array{choice: string, weight: int}> */
    private function ballots(string ...$choices): array
    {
        return array_map(fn (string $c) => ['choice' => $c, 'weight' => 1], $choices);
    }

    public function test_a_decision_passes_at_exactly_the_threshold(): void
    {
        $t = (new TallyCalculator)->tally($this->motion(threshold: 60.0), $this->ballots('For', 'For', 'For', 'Against', 'Against'));

        $this->assertSame('passed', $t['outcome']);
        $this->assertSame(60.0, $t['for_share']);
    }

    public function test_a_decision_is_rejected_below_the_threshold_and_abstentions_do_not_count(): void
    {
        $t = (new TallyCalculator)->tally($this->motion(threshold: 60.0), $this->ballots('For', 'For', 'Against', 'Against', 'Abstain', 'Abstain'));

        $this->assertSame('rejected', $t['outcome']);
        $this->assertSame(6, $t['voters']);
    }

    public function test_no_quorum_wins_over_everything(): void
    {
        $t = (new TallyCalculator)->tally($this->motion(quorum: 3), $this->ballots('For', 'For'));

        $this->assertSame('no_quorum', $t['outcome']);
        $this->assertFalse($t['quorum_met']);
    }

    public function test_elections_pick_a_single_leader_or_report_a_tie(): void
    {
        $election = $this->motion('election', choices: ['Ada', 'Bo']);

        $decided = (new TallyCalculator)->tally($election, $this->ballots('Ada', 'Ada', 'Bo'));
        $tied = (new TallyCalculator)->tally($election, $this->ballots('Ada', 'Bo'));

        $this->assertSame('decided', $decided['outcome']);
        $this->assertSame(['Ada'], $decided['winners']);
        $this->assertSame('tied', $tied['outcome']);
    }

    public function test_weights_scale_the_counts_but_not_the_number_of_voters(): void
    {
        $t = (new TallyCalculator)->tally($this->motion(weighted: true), [
            ['choice' => 'For', 'weight' => 3], ['choice' => 'Against', 'weight' => 1],
        ]);

        $this->assertSame(['For' => 3, 'Against' => 1, 'Abstain' => 0], $t['counts']);
        $this->assertSame(2, $t['voters']);
        $this->assertSame(75.0, $t['percentages']['For']);
    }

    public function test_the_statement_and_rules_read_in_plain_language(): void
    {
        $t = (new TallyCalculator)->tally($this->motion(quorum: 2), $this->ballots('For', 'For'));

        $this->assertStringContainsString('The motion passed', MotionNarrative::statement($t));
        $this->assertSame(
            'Passes if at least 66.67% of For and Against votes are For and at least 10 members vote. Votes are weighted by membership tier.',
            MotionNarrative::rules(10, true, true, 66.67),
        );
        $this->assertSame('Valid if at least 1 member votes; the choice with the most votes wins.', MotionNarrative::rules(1, false, false, 50));
    }

    public function test_body_blocks_split_headings_lists_and_paragraphs(): void
    {
        $blocks = MotionNarrative::bodyBlocks("# Title\n\n- a\n- b\n\n1. one\n2. two\n\nPlain text");

        $this->assertSame(['heading', 'ul', 'ol', 'p'], array_column($blocks, 'type'));
    }
}

<?php

declare(strict_types=1);

namespace Tests\Unit\Network;

use DateTimeImmutable;
use Domain\Network\Matching\MatchProfile;
use Domain\Network\Matching\MatchScorer;
use Domain\Network\Opportunities\DealStage;
use Domain\Network\Opportunities\OpportunityMatcher;
use Domain\Network\Opportunities\OpportunityRules;
use Domain\Network\Opportunities\OpportunityType;
use Domain\Network\Opportunities\ScoreBand;
use Domain\Shared\Exceptions\RuleViolation;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class OpportunitiesDomainTest extends TestCase
{
    /** @return iterable<string, array{0: ?int, 1: string}> */
    public static function bands(): iterable
    {
        yield 'null' => [null, 'none'];
        yield 'zero' => [0, 'none'];
        yield 'one' => [1, 'low'];
        yield 'just below medium' => [39, 'low'];
        yield 'medium lower bound' => [40, 'medium'];
        yield 'just below high' => [69, 'medium'];
        yield 'high lower bound' => [70, 'high'];
        yield 'max' => [100, 'high'];
    }

    #[DataProvider('bands')]
    public function test_score_band_boundaries(?int $score, string $band): void
    {
        $this->assertSame($band, (new ScoreBand(['high' => 70, 'medium' => 40]))->of($score));
    }

    public function test_score_band_bounds_are_configurable(): void
    {
        $bands = new ScoreBand(['high' => 50, 'medium' => 20]);

        $this->assertSame('high', $bands->of(50));
        $this->assertSame('medium', $bands->of(20));
        $this->assertSame('low', $bands->of(19));
    }

    public function test_deal_stages_move_forward_and_closed_stages_are_final(): void
    {
        $this->assertTrue(DealStage::Lead->canMoveTo(DealStage::Contacted));
        $this->assertTrue(DealStage::Lead->canMoveTo(DealStage::Negotiating));
        $this->assertTrue(DealStage::Lead->canMoveTo(DealStage::Won));
        $this->assertTrue(DealStage::Negotiating->canMoveTo(DealStage::Lost));
        $this->assertFalse(DealStage::Negotiating->canMoveTo(DealStage::Contacted));
        $this->assertFalse(DealStage::Lead->canMoveTo(DealStage::Lead));
        $this->assertFalse(DealStage::Won->canMoveTo(DealStage::Lost));
        $this->assertFalse(DealStage::Lost->canMoveTo(DealStage::Negotiating));
    }

    public function test_a_won_deal_needs_a_positive_value_and_a_lost_deal_a_reason(): void
    {
        DealStage::Negotiating->assertCanMoveTo(DealStage::Won, 5000, null);
        DealStage::Negotiating->assertCanMoveTo(DealStage::Lost, null, 'Price');

        foreach ([[DealStage::Won, null, null, 'value_minor'], [DealStage::Won, 0, null, 'value_minor'], [DealStage::Lost, null, '  ', 'lost_reason']] as [$to, $value, $reason, $field]) {
            try {
                DealStage::Negotiating->assertCanMoveTo($to, $value, $reason);
                $this->fail('Expected a rule violation.');
            } catch (RuleViolation $e) {
                $this->assertSame($field, $e->field());
                $this->assertSame(422, $e->status());
            }
        }

        $this->expectExceptionObject(RuleViolation::conflict('A deal cannot move from won to lost.', 'stage'));
        DealStage::Won->assertCanMoveTo(DealStage::Lost, null, 'x');
    }

    public function test_value_range_and_deadline_rules(): void
    {
        $rules = new OpportunityRules;
        $rules->assertValueRange(null, null);
        $rules->assertValueRange(100, 100);
        $rules->assertDeadline(new DateTimeImmutable('2026-10-07'), new DateTimeImmutable('2026-10-07 18:00'));

        foreach ([fn () => $rules->assertValueRange(-1, null), fn () => $rules->assertValueRange(10, 5),
            fn () => $rules->assertDeadline(new DateTimeImmutable('2026-10-06'), new DateTimeImmutable('2026-10-07'))] as $broken) {
            try {
                $broken();
                $this->fail('Expected a rule violation.');
            } catch (RuleViolation $e) {
                $this->assertSame(422, $e->status());
            }
        }
    }

    public function test_visibility_respects_blocks_status_and_connections(): void
    {
        $r = new OpportunityRules;

        $this->assertTrue($r->canView(1, 1, 'withdrawn', 'connections', false, false, false), 'owner always sees');
        $this->assertTrue($r->canView(1, 2, 'open', 'members', false, false, false));
        $this->assertFalse($r->canView(1, 2, 'open', 'members', true, true, true), 'blocks win over everything');
        $this->assertFalse($r->canView(1, 2, 'open', 'connections', false, false, false));
        $this->assertTrue($r->canView(1, 2, 'open', 'connections', false, true, false));
        $this->assertFalse($r->canView(1, 2, 'closed', 'members', false, true, false));
        $this->assertTrue($r->canView(1, 2, 'closed', 'members', false, false, true), 'responders keep access to what they answered');
    }

    public function test_responding_rules(): void
    {
        $r = new OpportunityRules;
        $now = new DateTimeImmutable('2026-10-07');
        $r->assertCanRespond(1, 2, 'open', null, $now, false);

        foreach ([[1, 1, 'open', null, false, 422], [1, 2, 'closed', null, false, 409], [1, 2, 'open', new DateTimeImmutable('2026-10-01'), false, 409], [1, 2, 'open', null, true, 409]] as [$owner, $viewer, $status, $deadline, $already, $code]) {
            try {
                $r->assertCanRespond($owner, $viewer, $status, $deadline, $now, $already);
                $this->fail('Expected a rule violation.');
            } catch (RuleViolation $e) {
                $this->assertSame($code, $e->status());
            }
        }
    }

    public function test_opportunity_matcher_explains_every_point(): void
    {
        $matcher = new OpportunityMatcher(['energy-natural-resources' => 'Energy'], ['producer' => 'Producer / Supplier']);
        $company = new MatchProfile(sectors: ['energy-natural-resources'], supplyChainRoles: ['producer'], country: 'Cameroon', openToCollaboration: true);

        $m = $matcher->score(OpportunityType::Buy, ['energy-natural-resources'], ['producer'], 'cameroon ', $company);

        $this->assertSame(20 + 25 + 15 + 12 + 8, $m['score']);
        $this->assertSame([
            'Works in Energy',
            'Holds a role you asked for: Producer / Supplier',
            'Can supply what you want to buy',
            'Based in cameroon',
            'Open to collaboration',
        ], $m['reasons']);
    }

    public function test_opportunity_matcher_gives_nothing_without_a_fit_and_honours_weights(): void
    {
        $company = new MatchProfile(sectors: ['finance-investments'], supplyChainRoles: ['financier'], openToCollaboration: true);

        $this->assertSame(['score' => 0, 'reasons' => []], (new OpportunityMatcher)->score(OpportunityType::Sell, ['agriculture-food'], [], null, $company));

        $partner = (new OpportunityMatcher(weights: ['type_fit' => 50]))->score(OpportunityType::Partner, [], [], null, $company);
        $this->assertSame(50, $partner['score']);
        $this->assertSame(['Is looking for partners'], $partner['reasons']);
    }

    public function test_member_scorer_defaults_are_unchanged_and_weights_are_tunable(): void
    {
        $a = new MatchProfile(sectors: ['energy'], country: 'Nigeria', openToCollaboration: true);
        $b = new MatchProfile(sectors: ['energy'], country: 'Nigeria', openToCollaboration: true);

        $default = new MatchScorer([], [], [], []);
        $this->assertSame(24 + 8 + 7, $default->score($a, $b)['score']);
        $this->assertSame(MatchScorer::DEFAULT_WEIGHTS, $default->weights());

        $tuned = new MatchScorer([], [], [], [], ['one_shared_sector' => 50, 'both_open' => 0]);
        $this->assertSame(50 + 8, $tuned->score($a, $b)['score']);
    }
}

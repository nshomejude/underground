<?php

declare(strict_types=1);

namespace Tests\Unit\Network;

use DateTimeImmutable;
use Domain\Network\Access\MemberStanding;
use Domain\Network\Connections\Connection;
use Domain\Network\Connections\ConnectionPolicy;
use Domain\Network\Events\ConnectionAccepted;
use Domain\Network\Events\ConnectionRequested;
use Domain\Network\Events\ConnectionWithdrawn;
use Domain\Network\Matching\MatchProfile;
use Domain\Network\Matching\MatchScorer;
use Domain\Network\Policies\NetworkAccessPolicy;
use Domain\Network\Profile\MemberProfile;
use Domain\Network\Profile\ProfileCompleteness;
use Domain\Shared\Exceptions\RuleViolation;
use PHPUnit\Framework\TestCase;

final class NetworkDomainTest extends TestCase
{
    private function standing(int $id, ?string $tier = 'standard-company', bool $verified = true, bool $email = true, string $visibility = 'members', bool $admin = false): MemberStanding
    {
        return new MemberStanding($id, "User {$id}", "u{$id}@example.com", $admin, $email, $tier, $tier === null ? 0 : 2, $verified, $visibility);
    }

    public function test_access_policy_rules(): void
    {
        $p = new NetworkAccessPolicy;

        $this->assertTrue($p->canUseNetwork($this->standing(1)));
        $this->assertFalse($p->canUseNetwork($this->standing(1, email: false)));
        $this->assertFalse($p->canUseNetwork($this->standing(1, tier: null)));
        $this->assertTrue($p->canBeListed($this->standing(1)));
        $this->assertFalse($p->canBeListed($this->standing(1, verified: false)));
        $this->assertFalse($p->canBeListed($this->standing(1, visibility: 'hidden')));
        $this->assertTrue($p->canUseNetwork($this->standing(1, verified: false)));
        $this->assertFalse($p->canConnect($this->standing(1, verified: false)));
        $this->assertTrue($p->canVote($this->standing(1), 2));
        $this->assertFalse($p->canVote($this->standing(1), 3));
        $this->assertTrue($p->canVote($this->standing(1, tier: null, admin: true), 3));
        $this->assertFalse($p->canCreateMotion($this->standing(1), 3));
        $this->assertTrue($p->canCreateMotion($this->standing(1, admin: true), 3));
    }

    public function test_request_policy_orders_its_reasons(): void
    {
        $policy = new ConnectionPolicy(new NetworkAccessPolicy);
        $now = new DateTimeImmutable('2026-10-02');
        $check = fn (MemberStanding $from, MemberStanding $to, ?Connection $existing = null, int $pending = 0, bool $limited = false, string $kind = 'connect', bool $blocked = false) => $policy->assertCanRequest($from, $to, $kind, $blocked, $existing, $pending, $limited, $now);

        $expect = function (callable $call, int $status, string $needle) {
            try {
                $call();
                $this->fail('expected a violation: '.$needle);
            } catch (RuleViolation $e) {
                $this->assertSame($status, $e->status());
                $this->assertStringContainsString($needle, $e->getMessage());
            }
        };

        $a = $this->standing(1);
        $b = $this->standing(2);

        $check($a, $b);
        $expect(fn () => $check($a, $b, kind: 'spam'), 422, 'Unknown request type');
        $expect(fn () => $check($a, $a), 422, 'yourself');
        $expect(fn () => $check($this->standing(1, verified: false), $b), 403, 'Verify your identity');
        $expect(fn () => $check($a, $this->standing(2, visibility: 'hidden')), 404, 'not available');
        $expect(fn () => $check($a, $b, blocked: true), 404, 'not available');
        $expect(fn () => $check($a, $b, pending: 20), 429, '20 requests');
        $expect(fn () => $check($a, $b, limited: true), 429, 'too quickly');

        $accepted = new Connection(1, 1, 2, 'connect', 'accepted');
        $expect(fn () => $check($a, $b, $accepted), 409, 'already connected');

        $declined = new Connection(1, 1, 2, 'connect', 'declined', respondedAt: $now->modify('-3 days'));
        $expect(fn () => $check($a, $b, $declined), 409, 'declined your last request');

        $old = new Connection(1, 1, 2, 'connect', 'declined', respondedAt: $now->modify('-31 days'));
        $check($a, $b, $old);
    }

    public function test_connection_lifecycle_records_events(): void
    {
        $now = new DateTimeImmutable;
        $c = Connection::request(1, 2, 'collaborate', 'Hello there, long enough', 'JV', ['finance'], 55);
        $c->assignId(10);
        $events = $c->releaseEvents();
        $this->assertCount(1, $events);
        $this->assertInstanceOf(ConnectionRequested::class, $events[0]);
        $this->assertSame('network.connection.requested.v1', $events[0]->type());
        $this->assertSame('10', $events[0]->aggregateId());
        $this->assertSame('1', $events[0]->actorId());
        $this->assertSame([], $c->releaseEvents(), 'events are released once');

        try {
            $c->respond(3, true, true, $now);
            $this->fail('only the addressee answers');
        } catch (RuleViolation $e) {
            $this->assertSame(403, $e->status());
        }
        try {
            $c->respond(2, true, false, $now);
            $this->fail('accepting needs identity verification');
        } catch (RuleViolation $e) {
            $this->assertStringContainsString('Verify your identity', $e->getMessage());
        }

        $c->respond(2, true, true, $now);
        $this->assertSame('accepted', $c->status());
        $this->assertInstanceOf(ConnectionAccepted::class, $c->releaseEvents()[0]);

        $pending = new Connection(11, 1, 2, 'connect', 'pending');
        $pending->withdraw(1);
        $this->assertInstanceOf(ConnectionWithdrawn::class, $pending->releaseEvents()[0]);

        $declinedRow = new Connection(12, 1, 2, 'connect', 'pending');
        $declinedRow->respond(2, false, false, $now);
        $this->assertSame('declined', $declinedRow->status());
        $this->assertSame([], $declinedRow->releaseEvents(), 'declines are silent');
    }

    public function test_block_reuses_the_pair_row_and_only_the_blocker_owns_it(): void
    {
        $now = new DateTimeImmutable;
        $existing = new Connection(5, 2, 1, 'connect', 'accepted');
        $blocked = Connection::block(1, 2, $existing, $now);

        $this->assertSame(5, $blocked->id());
        $this->assertTrue($blocked->isBlockedBy(1));
        $this->assertFalse($blocked->isBlockedBy(2));
        $this->expectException(RuleViolation::class);
        Connection::block(1, 1, null, $now);
    }

    public function test_events_carry_versioned_types_and_identifiers(): void
    {
        $profile = MemberProfile::start(7, 'a-slug', 'Ada', null, null, new DateTimeImmutable);
        $profile->assignId(3);
        $profile->update(['headline' => 'Hi', 'unknown_field' => 'x'], new DateTimeImmutable, 7);

        [$event] = $profile->releaseEvents();
        $this->assertSame('network.profile.updated.v1', $event->type());
        $this->assertSame(['headline'], $event->payload()['changed_fields']);
        $this->assertArrayNotHasKey('headline', array_diff_key($event->payload(), ['changed_fields' => 1]), 'values are never in the payload');
        $this->assertMatchesRegularExpression('/^[0-9a-f-]{36}$/', $event->uuid());

        $profile->update(['headline' => 'Hi'], new DateTimeImmutable, 7);
        $this->assertSame([], $profile->releaseEvents(), 'no change, no event');
    }

    public function test_completeness_weights_and_threshold(): void
    {
        $this->assertSame(5, ProfileCompleteness::score(['display_name' => 'Ada']));

        $profile = MemberProfile::start(1, 's', 'Ada', 'Nigeria', 'Org', new DateTimeImmutable);
        $this->assertSame(13, $profile->completeness());
        $this->assertNull($profile->completedAt());
    }

    public function test_match_scoring(): void
    {
        $scorer = new MatchScorer(['finance' => 'Finance'], ['producer' => 'Producer / Supplier', 'buyer' => 'Buyer / Off-taker'], ['supplier' => 'Suppliers'], ['producer' => ['buyer'], 'buyer' => ['producer']]);
        $a = new MatchProfile(['finance'], ['producer'], ['buyer'], 'Nigeria', 'Lagos', true);
        $b = new MatchProfile(['finance'], ['buyer'], [], 'Nigeria', 'Lagos', true);

        $result = $scorer->score($a, $b, 2, 2);

        $this->assertSame(24 + 20 + 15 + 8 + 3 + 7 + 5, $result['score']);
        $this->assertContains('You both work in Finance', $result['reasons']);
        $this->assertContains('You hold the same membership tier', $result['reasons']);
        $this->assertSame(['finance'], $scorer->sharedSectors($a, $b));
        $this->assertSame(0, $scorer->score(new MatchProfile, new MatchProfile)['score']);
    }
}

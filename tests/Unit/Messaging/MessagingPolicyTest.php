<?php

declare(strict_types=1);

namespace Tests\Unit\Messaging;

use Domain\Messaging\Exceptions\MessagingRuleViolation;
use Domain\Messaging\Policies\MessagingPolicy;
use Domain\Messaging\ValueObjects\ConversationRef;
use PHPUnit\Framework\TestCase;

final class MessagingPolicyTest extends TestCase
{
    private function ref(string $status = 'accepted'): ConversationRef
    {
        return new ConversationRef(id: 1, connectionId: 5, requesterId: 10, addresseeId: 20, connectionStatus: $status);
    }

    private function assertViolation(int $status, callable $act): void
    {
        try {
            $act();
        } catch (MessagingRuleViolation $e) {
            $this->assertSame($status, $e->status());

            return;
        }

        $this->fail('Expected a MessagingRuleViolation.');
    }

    public function test_only_the_two_parties_of_an_accepted_connection_may_talk(): void
    {
        $policy = new MessagingPolicy;

        $policy->assertCanAccess($this->ref(), 10);
        $policy->assertCanAccess($this->ref(), 20);

        $this->assertViolation(404, fn () => $policy->assertCanAccess($this->ref(), 30));
        foreach (['pending', 'declined', 'blocked', 'withdrawn'] as $status) {
            $this->assertViolation(403, fn () => $policy->assertCanAccess($this->ref($status), 10));
            $this->assertViolation(422, fn () => $policy->assertCanSend($this->ref($status), 10));
        }
    }

    public function test_the_other_party_is_the_recipient(): void
    {
        $this->assertSame(20, $this->ref()->otherParty(10));
        $this->assertSame(10, $this->ref()->otherParty(20));
    }

    public function test_bodies_are_trimmed_and_bounded(): void
    {
        $policy = new MessagingPolicy;

        $this->assertSame("a\nb", $policy->normaliseBody("  a\r\nb  "));
        $this->assertSame(MessagingPolicy::MAX_LENGTH, mb_strlen($policy->normaliseBody(str_repeat('é', MessagingPolicy::MAX_LENGTH))));
        $this->assertViolation(422, fn () => $policy->normaliseBody("   \n "));
        $this->assertViolation(422, fn () => $policy->normaliseBody(str_repeat('x', MessagingPolicy::MAX_LENGTH + 1)));
    }

    public function test_the_same_text_may_be_sent_twice_in_the_window_but_not_three_times(): void
    {
        $policy = new MessagingPolicy;

        $policy->assertNotRepeated(0);
        $policy->assertNotRepeated(1);
        $this->assertViolation(422, fn () => $policy->assertNotRepeated(2));
    }

    public function test_members_cannot_report_their_own_messages(): void
    {
        $policy = new MessagingPolicy;

        $policy->assertCanReport(reporterId: 10, messageSenderId: 20);
        $this->assertViolation(403, fn () => $policy->assertCanReport(10, 10));
        $this->assertNull($policy->cleanReason('   '));
        $this->assertSame(500, mb_strlen((string) $policy->cleanReason(str_repeat('r', 800))));
    }
}

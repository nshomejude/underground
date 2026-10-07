<?php

declare(strict_types=1);

namespace Tests\Unit\Payments;

use DateTimeImmutable;
use Domain\Payments\ChannelResolver;
use Domain\Payments\Msisdn;
use Domain\Payments\PaymentIntent;
use Domain\Payments\PaymentStatus;
use Domain\Shared\Exceptions\RuleViolation;
use PHPUnit\Framework\TestCase;

final class PaymentIntentTest extends TestCase
{
    private function intent(): PaymentIntent
    {
        return PaymentIntent::open(
            id: '01J00000000000000000000000',
            purpose: 'dues',
            payableType: 'dues_invoice',
            payableId: '7',
            payerUserId: 3,
            amountMinor: 5000,
            currency: 'XAF',
            channel: 'mtn_momo',
            provider: 'fake',
            msisdn: Msisdn::parse('677123456'),
            msisdnHash: 'h',
            idempotencyKey: 'k1',
            description: 'Dues 2026',
            expiresAt: new DateTimeImmutable('+30 minutes'),
        );
    }

    public function test_a_new_intent_is_pending_and_records_initiated(): void
    {
        $intent = $this->intent();

        $this->assertSame(PaymentStatus::Pending, $intent->status());
        $events = $intent->releaseEvents();
        $this->assertCount(1, $events);
        $this->assertSame('payments.payment.initiated.v1', $events[0]->type());
        $this->assertSame([
            'intent_id' => '01J00000000000000000000000', 'purpose' => 'dues', 'payable_type' => 'dues_invoice',
            'payable_id' => '7', 'member_id' => 3, 'amount_minor' => 5000, 'currency' => 'XAF',
            'channel' => 'mtn_momo', 'provider' => 'fake',
        ], $events[0]->payload());
    }

    public function test_happy_path_pending_processing_succeeded_refunded(): void
    {
        $intent = $this->intent();
        $intent->releaseEvents();

        $intent->markProcessing('ref-1');
        $intent->succeed('tx-9', new DateTimeImmutable('2026-10-07T10:00:00+00:00'));
        $succeeded = $intent->releaseEvents();
        $this->assertSame('payments.payment.succeeded.v1', $succeeded[0]->type());
        $this->assertSame('tx-9', $succeeded[0]->payload()['provider_transaction_id']);
        $this->assertSame('2026-10-07T10:00:00+00:00', $succeeded[0]->payload()['succeeded_at']);

        $intent->refund(5000, new DateTimeImmutable('2026-10-08T10:00:00+00:00'), 'duplicate');
        $refunded = $intent->releaseEvents()[0];
        $this->assertSame('payments.payment.refunded.v1', $refunded->type());
        $this->assertSame(5000, $refunded->payload()['refunded_amount_minor']);
        $this->assertSame(PaymentStatus::Refunded, $intent->status());
        $this->assertSame(['>pending', 'pending>processing', 'processing>succeeded', 'succeeded>refunded'], array_map(
            fn (array $t) => $t['from'].'>'.$t['to'], $intent->releaseTransitions(),
        ));
    }

    public function test_failure_carries_a_reason(): void
    {
        $intent = $this->intent();
        $intent->releaseEvents();
        $intent->fail('payer declined');

        $event = $intent->releaseEvents()[0];
        $this->assertSame('payments.payment.failed.v1', $event->type());
        $this->assertSame('payer declined', $event->payload()['reason']);
    }

    public function test_illegal_transitions_are_refused(): void
    {
        $intent = $this->intent();
        $intent->fail('x');

        $this->expectException(RuleViolation::class);
        $intent->succeed('tx', new DateTimeImmutable);
    }

    public function test_refund_cannot_exceed_the_amount(): void
    {
        $intent = $this->intent();
        $intent->succeed('tx', new DateTimeImmutable);

        $this->expectException(RuleViolation::class);
        $intent->refund(5001, new DateTimeImmutable, 'x');
    }

    public function test_expired_and_failed_are_terminal(): void
    {
        $this->assertTrue(PaymentStatus::Expired->isTerminal());
        $this->assertTrue(PaymentStatus::Failed->isTerminal());
        $this->assertFalse(PaymentStatus::Processing->isTerminal());
        $this->assertFalse(PaymentStatus::Expired->canTransitionTo(PaymentStatus::Succeeded));
    }

    public function test_msisdn_normalises_and_masks(): void
    {
        $this->assertSame('237677123456', Msisdn::parse('+237 677 12 34 56')->digits);
        $this->assertSame('237677123456', Msisdn::parse('677123456')->digits);
        $this->assertSame('237677123456', Msisdn::parse('00237677123456')->digits);
        $this->assertSame('+237 6** *** 456', Msisdn::parse('677123456')->masked());
        $this->assertSame('677123456', Msisdn::parse('677123456')->national());
    }

    public function test_invalid_msisdn_is_rejected(): void
    {
        $this->expectException(RuleViolation::class);
        Msisdn::parse('12345');
    }

    public function test_channel_is_resolved_by_the_longest_prefix(): void
    {
        $resolver = new ChannelResolver([
            'mtn_momo' => ['650', '67', '680'],
            'orange_money' => ['655', '69', '685'],
        ]);

        $this->assertSame('mtn_momo', $resolver->resolve(Msisdn::parse('677000000')));
        $this->assertSame('orange_money', $resolver->resolve(Msisdn::parse('655000000')));
        $this->assertSame('orange_money', $resolver->resolve(Msisdn::parse('699000000')));
        $this->assertSame('mtn_momo', $resolver->resolve(Msisdn::parse('680000000')));
        $this->assertNull($resolver->resolve(Msisdn::parse('620000000')));
    }
}

<?php

declare(strict_types=1);

namespace Tests\Unit\Fees;

use Domain\Fees\FeeCode;
use Domain\Fees\PrintDocument;
use Domain\Fees\PrintRequestStatus;
use Domain\Shared\Exceptions\RuleViolation;
use PHPUnit\Framework\TestCase;

final class FeeCatalogueTest extends TestCase
{
    public function test_fee_codes_map_to_the_agreed_payment_purposes(): void
    {
        $this->assertSame(['registration_fee', 'membership_fee', 'certificate_print_security_paper', 'certificate_print_framed', 'card_print'], FeeCode::ALL);
        $this->assertSame('registration', FeeCode::purposeFor('registration_fee'));
        $this->assertSame('dues', FeeCode::purposeFor('membership_fee'));
        $this->assertSame('certificate_printing', FeeCode::purposeFor('certificate_print_security_paper'));
        $this->assertSame('certificate_printing', FeeCode::purposeFor('certificate_print_framed'));
        $this->assertSame('card_printing', FeeCode::purposeFor('card_print'));

        $this->expectException(RuleViolation::class);
        FeeCode::purposeFor('donation');
    }

    public function test_each_document_offers_only_its_printing_options(): void
    {
        $this->assertTrue(PrintDocument::MembershipCertificate->allows('certificate_print_framed'));
        $this->assertTrue(PrintDocument::PetitionCertificate->allows('certificate_print_security_paper'));
        $this->assertFalse(PrintDocument::MembershipCertificate->allows('card_print'));
        $this->assertSame(['card_print'], PrintDocument::MembershipCard->options());
        $this->assertTrue(PrintDocument::PetitionCertificate->needsReference());
        $this->assertFalse(PrintDocument::MembershipCard->needsReference());
    }

    public function test_fulfilment_lifecycle_rules(): void
    {
        $this->assertTrue(PrintRequestStatus::PendingPayment->canBecome(PrintRequestStatus::Paid));
        $this->assertTrue(PrintRequestStatus::PendingPayment->canBecome(PrintRequestStatus::Cancelled));
        $this->assertFalse(PrintRequestStatus::PendingPayment->canBecome(PrintRequestStatus::Printing));
        $this->assertTrue(PrintRequestStatus::Paid->canBecome(PrintRequestStatus::Printing));
        $this->assertFalse(PrintRequestStatus::Paid->canBecome(PrintRequestStatus::Cancelled), 'paid requests are refunded, not cancelled');
        $this->assertTrue(PrintRequestStatus::Ready->canBecome(PrintRequestStatus::Collected));
        $this->assertTrue(PrintRequestStatus::Ready->canBecome(PrintRequestStatus::Refunded));
        $this->assertTrue(PrintRequestStatus::Collected->isFinal());
        $this->assertFalse(PrintRequestStatus::Delivered->canBecome(PrintRequestStatus::Refunded));
        $this->assertTrue(PrintRequestStatus::Printing->isPaid());
        $this->assertFalse(PrintRequestStatus::Refunded->isPaid());

        $this->expectException(RuleViolation::class);
        PrintRequestStatus::Collected->assertCanBecome(PrintRequestStatus::Printing);
    }
}

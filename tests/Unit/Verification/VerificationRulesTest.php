<?php

declare(strict_types=1);

namespace Tests\Unit\Verification;

use Domain\Verification\Exceptions\NotPermitted;
use Domain\Verification\Exceptions\RuleViolated;
use Domain\Verification\VerificationRules;
use PHPUnit\Framework\TestCase;

final class VerificationRulesTest extends TestCase
{
    public function test_passports_need_one_side_and_cards_two(): void
    {
        $this->assertSame(['front'], VerificationRules::identitySlots('passport'));
        $this->assertSame(['front', 'back'], VerificationRules::identitySlots('national_id'));
        $this->assertSame(['back'], VerificationRules::missingIdentityFiles('national_id', ['front' => ['path' => 'a']]));
        $this->assertSame([], VerificationRules::missingIdentityFiles('passport', ['front' => ['path' => 'a']]));
    }

    public function test_company_needs_certificate_and_proof_of_address(): void
    {
        $this->assertSame(['registration_certificate', 'proof_of_address'], VerificationRules::missingCompanyDocuments([]));
        $this->assertSame(['proof_of_address'], VerificationRules::missingCompanyDocuments(['registration_certificate' => ['path' => 'x']]));
    }

    public function test_summary(): void
    {
        $this->assertSame('none', VerificationRules::summarise([]));
        $this->assertSame('none', VerificationRules::summarise([['status' => 'withdrawn', 'current_approval' => false]]));
        $this->assertSame('in_review', VerificationRules::summarise([['status' => 'in_review', 'current_approval' => false]]));
        $this->assertSame('expired', VerificationRules::summarise([['status' => 'approved', 'current_approval' => false]]));
        $this->assertSame('approved', VerificationRules::summarise([
            ['status' => 'submitted', 'current_approval' => false],
            ['status' => 'approved', 'current_approval' => true],
        ]));
    }

    public function test_can_start(): void
    {
        $now = new \DateTimeImmutable('2026-10-02');
        $this->assertTrue(VerificationRules::canStart(false, null, $now));
        $this->assertFalse(VerificationRules::canStart(true, null, $now));
        $this->assertFalse(VerificationRules::canStart(false, new \DateTimeImmutable('2027-10-02'), $now), 'a long-lived approval blocks a new submission');
        $this->assertTrue(VerificationRules::canStart(false, new \DateTimeImmutable('2026-11-01'), $now), 'renewal opens 60 days before expiry');
    }

    public function test_reviewer_rules(): void
    {
        VerificationRules::assertReviewable(1, 2, true, 'submitted');
        $this->addToAssertionCount(1);

        $this->expectException(NotPermitted::class);
        VerificationRules::assertReviewable(1, 1, true, 'submitted');
    }

    public function test_non_admins_cannot_review(): void
    {
        $this->expectException(NotPermitted::class);
        VerificationRules::assertReviewable(1, 2, false, 'submitted');
    }

    public function test_only_open_submissions_can_be_reviewed(): void
    {
        $this->expectException(RuleViolated::class);
        VerificationRules::assertReviewable(1, 2, true, 'approved');
    }
}

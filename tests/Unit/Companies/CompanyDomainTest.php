<?php

declare(strict_types=1);

namespace Tests\Unit\Companies;

use Domain\Companies\Events\CompanyRegistered;
use Domain\Companies\Policies\CompanyAccessPolicy;
use Domain\Companies\ValueObjects\CompanyRole;
use Domain\Companies\ValueObjects\CompanyStatus;
use Domain\Companies\ValueObjects\DocumentStatus;
use Domain\Companies\ValueObjects\TaxId;
use Domain\Shared\Exceptions\RuleViolation;
use PHPUnit\Framework\TestCase;

final class CompanyDomainTest extends TestCase
{
    public function test_tax_id_is_normalised_and_masked(): void
    {
        $id = TaxId::fromString(' m0412-0001 2345a ');

        $this->assertSame('M041200012345A', $id->value);
        $this->assertSame('345A', $id->last4());
    }

    public function test_malformed_tax_id_is_rejected_on_its_field(): void
    {
        try {
            TaxId::fromString('12345');
            $this->fail('expected a violation');
        } catch (RuleViolation $e) {
            $this->assertSame('tax_id', $e->field());
            $this->assertSame(422, $e->status());
        }
    }

    public function test_status_transitions(): void
    {
        $this->assertTrue(CompanyStatus::Active->canMoveTo(CompanyStatus::Suspended));
        $this->assertTrue(CompanyStatus::Exited->canMoveTo(CompanyStatus::Prospect));
        $this->assertFalse(CompanyStatus::Exited->canMoveTo(CompanyStatus::Active));
        $this->assertFalse(CompanyStatus::Active->canMoveTo(CompanyStatus::Active));
        $this->assertTrue(CompanyStatus::Active->isListed());
        $this->assertFalse(CompanyStatus::Suspended->isListed());

        $this->expectException(RuleViolation::class);
        CompanyStatus::Exited->assertCanMoveTo(CompanyStatus::Active);
    }

    public function test_role_matrix(): void
    {
        $this->assertTrue(CompanyRole::Owner->canManageMembers());
        $this->assertFalse(CompanyRole::Admin->canManageMembers());
        $this->assertTrue(CompanyRole::Admin->canManageProfile());
        $this->assertFalse(CompanyRole::Staff->canManageProfile());
    }

    public function test_policy_hides_companies_from_outsiders_and_forbids_staff_edits(): void
    {
        CompanyAccessPolicy::assertCanManage(null, true);
        CompanyAccessPolicy::assertCanManage(CompanyRole::Admin, false);
        CompanyAccessPolicy::assertCanView(CompanyRole::Staff, false);

        try {
            CompanyAccessPolicy::assertCanView(null, false);
            $this->fail('expected 404');
        } catch (RuleViolation $e) {
            $this->assertSame(404, $e->status());
        }

        try {
            CompanyAccessPolicy::assertCanManage(CompanyRole::Staff, false);
            $this->fail('expected 403');
        } catch (RuleViolation $e) {
            $this->assertSame(403, $e->status());
        }

        $this->expectException(RuleViolation::class);
        CompanyAccessPolicy::assertCanManageMembers(CompanyRole::Admin, false);
    }

    public function test_a_document_is_reviewed_once(): void
    {
        DocumentStatus::Pending->assertReviewable();

        $this->expectException(RuleViolation::class);
        DocumentStatus::Accepted->assertReviewable();
    }

    public function test_registered_event_matches_the_contract(): void
    {
        $event = new CompanyRegistered(7, 3, 'Acme SARL', ['agriculture'], 'littoral');

        $this->assertSame('companies.company.registered.v1', $event->type());
        $this->assertSame(
            ['company_id' => 7, 'member_id' => 3, 'name' => 'Acme SARL', 'sector_slugs' => ['agriculture'], 'region' => 'littoral'],
            $event->payload(),
        );
    }
}

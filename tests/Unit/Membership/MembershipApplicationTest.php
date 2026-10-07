<?php

declare(strict_types=1);

namespace Tests\Unit\Membership;

use Domain\Membership\Entities\MembershipApplication;
use Domain\Membership\Exceptions\IllegalMembershipTransition;
use Domain\Membership\ValueObjects\MemberId;
use Domain\Membership\ValueObjects\MembershipApplicationStatus;
use Domain\Shared\Exceptions\DomainException;
use Domain\Shared\ValueObjects\EmailAddress;
use Domain\Shared\ValueObjects\Slug;
use Tests\TestCase;

final class MembershipApplicationTest extends TestCase
{
    public function test_submit_creates_an_application_in_submitted_status(): void
    {
        $application = MembershipApplication::submit(
            tier: Slug::fromString('institutional-partner'),
            name: 'Jordan Achebe',
            organisation: 'Achebe Holdings',
            email: EmailAddress::fromString('jordan@achebe-holdings.example'),
            phone: '+1 202 555 0100',
            country: 'Nigeria',
            statement: 'We represent a sovereign mandate seeking a discreet, long-term advisory relationship.',
        );

        $this->assertSame(MembershipApplicationStatus::Submitted, $application->status());
        $this->assertSame('institutional-partner', $application->tier->value);
        $this->assertStringStartsWith('FCP-', $application->reference->value);
    }

    public function test_submit_rejects_a_blank_name(): void
    {
        $this->expectException(DomainException::class);

        MembershipApplication::submit(
            tier: Slug::fromString('institutional-partner'),
            name: '   ',
            organisation: null,
            email: EmailAddress::fromString('jordan@achebe-holdings.example'),
            phone: null,
            country: null,
            statement: 'We represent a sovereign mandate seeking a discreet, long-term advisory relationship.',
        );
    }

    public function test_submit_rejects_a_statement_below_the_minimum_length(): void
    {
        $this->expectException(DomainException::class);

        MembershipApplication::submit(
            tier: Slug::fromString('institutional-partner'),
            name: 'Jordan Achebe',
            organisation: null,
            email: EmailAddress::fromString('jordan@achebe-holdings.example'),
            phone: null,
            country: null,
            statement: 'Too short.',
        );
    }

    public function test_transition_to_follows_the_allowed_status_machine(): void
    {
        $application = MembershipApplication::submit(
            tier: Slug::fromString('standard-company'),
            name: 'Amara Diallo',
            organisation: null,
            email: EmailAddress::fromString('amara@diallo.example'),
            phone: null,
            country: null,
            statement: 'Requesting consideration for a principal-level advisory relationship with FECAPME.',
        );

        $application->transitionTo(MembershipApplicationStatus::UnderReview);
        $this->assertSame(MembershipApplicationStatus::UnderReview, $application->status());

        $application->transitionTo(MembershipApplicationStatus::Approved);
        $this->assertSame(MembershipApplicationStatus::Approved, $application->status());
    }

    public function test_transition_to_rejects_an_illegal_move(): void
    {
        $application = MembershipApplication::submit(
            tier: Slug::fromString('micro-small-enterprise'),
            name: 'Amara Diallo',
            organisation: 'Diallo Group',
            email: EmailAddress::fromString('amara@diallo.example'),
            phone: null,
            country: null,
            statement: 'Requesting consideration for a standard company membership with FECAPME.',
        );

        $this->expectException(IllegalMembershipTransition::class);

        $application->transitionTo(MembershipApplicationStatus::Approved);
    }

    public function test_approve_transitions_from_under_review_and_assigns_a_member_id(): void
    {
        $application = MembershipApplication::submit(
            tier: Slug::fromString('standard-company'),
            name: 'Amara Diallo',
            organisation: null,
            email: EmailAddress::fromString('amara@diallo.example'),
            phone: null,
            country: null,
            statement: 'Requesting consideration for a principal-level advisory relationship with FECAPME.',
        );

        $application->transitionTo(MembershipApplicationStatus::UnderReview);

        $this->assertNull($application->memberId());

        $memberId = MemberId::assign(2026, 1);
        $application->approve($memberId);

        $this->assertSame(MembershipApplicationStatus::Approved, $application->status());
        $this->assertSame($memberId, $application->memberId());
    }

    public function test_approve_is_idempotent_and_keeps_the_first_assigned_member_id(): void
    {
        $application = MembershipApplication::submit(
            tier: Slug::fromString('standard-company'),
            name: 'Amara Diallo',
            organisation: null,
            email: EmailAddress::fromString('amara@diallo.example'),
            phone: null,
            country: null,
            statement: 'Requesting consideration for a principal-level advisory relationship with FECAPME.',
        );

        $application->transitionTo(MembershipApplicationStatus::UnderReview);

        $firstMemberId = MemberId::assign(2026, 1);
        $application->approve($firstMemberId);

        $secondMemberId = MemberId::assign(2027, 999);
        $application->approve($secondMemberId);

        $this->assertSame(MembershipApplicationStatus::Approved, $application->status());
        $this->assertSame($firstMemberId, $application->memberId());
    }

    public function test_approve_rejects_an_illegal_move_from_submitted(): void
    {
        $application = MembershipApplication::submit(
            tier: Slug::fromString('standard-company'),
            name: 'Amara Diallo',
            organisation: null,
            email: EmailAddress::fromString('amara@diallo.example'),
            phone: null,
            country: null,
            statement: 'Requesting consideration for a principal-level advisory relationship with FECAPME.',
        );

        $this->expectException(IllegalMembershipTransition::class);

        $application->approve(MemberId::assign(2026, 1));
    }

    public function test_to_array_exposes_the_expected_shape(): void
    {
        $application = MembershipApplication::submit(
            tier: Slug::fromString('micro-small-enterprise'),
            name: 'Amara Diallo',
            organisation: 'Diallo Group',
            email: EmailAddress::fromString('amara@diallo.example'),
            phone: null,
            country: null,
            statement: 'Requesting consideration for a standard company membership with FECAPME.',
        );

        $data = $application->toArray();

        $this->assertSame('micro-small-enterprise', $data['tier']);
        $this->assertSame('Amara Diallo', $data['name']);
        $this->assertSame('submitted', $data['status']);
        $this->assertSame('Submitted', $data['status_label']);
        $this->assertArrayHasKey('reference', $data);
        $this->assertArrayHasKey('submitted_at', $data);
        $this->assertNull($data['member_id']);
    }
}

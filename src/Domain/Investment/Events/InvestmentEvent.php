<?php

declare(strict_types=1);

namespace Domain\Investment\Events;

use DateTimeImmutable;
use Illuminate\Support\Str;
use Shared\Events\DomainEvent;

/**
 * The Investment context's outbox events. Contract types (docs/contracts/erp-contracts.md section 4):
 * investment.opportunity.published.v1, investment.interest.expressed.v1, investment.access.granted.v1,
 * companies.financials.submitted.v1. Admin audit events: investment.opportunity.moderated.v1,
 * investment.investor.reviewed.v1, companies.financials.reviewed.v1.
 */
final class InvestmentEvent implements DomainEvent
{
    private readonly string $uuid;

    private readonly DateTimeImmutable $occurredAt;

    /** @param array<string, mixed> $payload */
    private function __construct(
        private readonly string $type,
        private readonly string $aggregateType,
        private readonly string $aggregateId,
        private readonly array $payload,
        private readonly ?int $actorId,
    ) {
        $this->uuid = (string) Str::uuid();
        $this->occurredAt = new DateTimeImmutable;
    }

    public static function opportunityPublished(int $opportunityId, int $companyId, ?int $memberId, string $instrument, int $amountMinor, string $currency, ?int $actorId): self
    {
        return new self('investment.opportunity.published.v1', 'investment_opportunity', (string) $opportunityId, [
            'opportunity_id' => (string) $opportunityId, 'company_id' => $companyId, 'member_id' => $memberId,
            'instrument' => $instrument, 'amount_sought_minor' => $amountMinor, 'currency' => $currency,
        ], $actorId);
    }

    public static function interestExpressed(int $interestId, int $opportunityId, int $companyId, int $investorId, bool $wantsDocuments): self
    {
        return new self('investment.interest.expressed.v1', 'investment_interest', (string) $interestId, [
            'interest_id' => (string) $interestId, 'opportunity_id' => (string) $opportunityId, 'company_id' => $companyId,
            'member_id' => $investorId, 'wants_documents' => $wantsDocuments,
        ], $investorId);
    }

    public static function accessGranted(int $interestId, int $opportunityId, int $companyId, int $investorId, int $actorId): self
    {
        return new self('investment.access.granted.v1', 'investment_interest', (string) $interestId, [
            'interest_id' => (string) $interestId, 'opportunity_id' => (string) $opportunityId, 'company_id' => $companyId,
            'member_id' => $investorId,
        ], $actorId);
    }

    public static function financialsSubmitted(int $reportId, int $companyId, ?int $memberId, int $fiscalYear, ?int $revenueMinor, ?int $netProfitMinor, string $currency, int $revision, int $actorId): self
    {
        return new self('companies.financials.submitted.v1', 'company_financial_report', (string) $reportId, [
            'company_id' => $companyId, 'member_id' => $memberId, 'fiscal_year' => $fiscalYear,
            'revenue_minor' => $revenueMinor, 'net_profit_minor' => $netProfitMinor, 'currency' => $currency,
            'revision' => $revision,
        ], $actorId);
    }

    public static function financialsReviewed(int $reportId, int $companyId, int $fiscalYear, string $status, int $actorId): self
    {
        return new self('companies.financials.reviewed.v1', 'company_financial_report', (string) $reportId, [
            'company_id' => $companyId, 'fiscal_year' => $fiscalYear, 'status' => $status,
        ], $actorId);
    }

    public static function opportunityModerated(int $opportunityId, int $companyId, bool $hidden, int $actorId): self
    {
        return new self('investment.opportunity.moderated.v1', 'investment_opportunity', (string) $opportunityId, [
            'opportunity_id' => (string) $opportunityId, 'company_id' => $companyId, 'hidden' => $hidden,
        ], $actorId);
    }

    public static function investorReviewed(int $userId, string $status, int $actorId): self
    {
        return new self('investment.investor.reviewed.v1', 'investor_profile', (string) $userId, [
            'member_id' => $userId, 'status' => $status,
        ], $actorId);
    }

    public function uuid(): string
    {
        return $this->uuid;
    }

    public function type(): string
    {
        return $this->type;
    }

    public function occurredAt(): DateTimeImmutable
    {
        return $this->occurredAt;
    }

    public function aggregateType(): string
    {
        return $this->aggregateType;
    }

    public function aggregateId(): string
    {
        return $this->aggregateId;
    }

    public function actorId(): ?string
    {
        return $this->actorId === null ? null : (string) $this->actorId;
    }

    /** @return array<string, mixed> */
    public function payload(): array
    {
        return $this->payload;
    }
}

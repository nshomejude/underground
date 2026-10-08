<?php

declare(strict_types=1);

namespace Domain\Accounting\Posting;

use DateTimeImmutable;
use Domain\Accounting\Entries\EntryDraft;
use Domain\Accounting\Entries\EntryLine;
use Throwable;

/**
 * Turns another context's integration event (type + payload, see
 * docs/contracts/erp-contracts.md section 4) into a balanced entry on LOGICAL
 * accounts. Pure: it reads the payload only, never another context's tables.
 *
 *   payments.payment.succeeded.v1    Dr <provider clearing>       / Cr payments_suspense
 *   payments.payment.refunded.v1     Dr refunds                   / Cr <provider clearing>
 *     (duplicate_of set)             Dr payments_suspense         / Cr <provider clearing>
 *       A duplicate settlement (payable already paid) never meets a business leg: its credit
 *       stays in payments_suspense as a refund liability until the refund clears it.
 *   dues.invoice.issued.v1           Dr member_receivables        / Cr dues_revenue        (accrual)
 *   dues.invoice.paid.v1             Dr payments_suspense         / Cr member_receivables
 *   plans.subscription.activated.v1  Dr payments_suspense (or 411) / Cr subscription_revenue
 *   projects.contribution.confirmed  Dr payments_suspense         / Cr project_restricted_funds [project]
 *   projects.expense.recorded.v1     Dr project_expenses [project] / Cr suppliers
 *                                    Dr project_restricted_funds [project] / Cr restricted_funds_released [project]
 *
 * The cash leg (payment) and the business leg (dues/plan/project) meet in the
 * payments_suspense account, which nets to zero once both have been posted.
 */
final class PostingRules
{
    public const TYPES = [
        'payments.payment.succeeded.v1',
        'payments.payment.refunded.v1',
        'dues.invoice.issued.v1',
        'dues.invoice.paid.v1',
        'plans.subscription.activated.v1',
        'projects.contribution.confirmed.v1',
        'projects.expense.recorded.v1',
    ];

    /** @param array<string, array{account: string, journal: string}> $providers */
    public function __construct(private readonly array $providers, private readonly string $defaultCurrency = 'XAF') {}

    public function handles(string $type): bool
    {
        return in_array($type, self::TYPES, true);
    }

    /** @param array<string, mixed> $p */
    public function draftFor(string $type, array $p, DateTimeImmutable $occurredAt): ?EntryDraft
    {
        $currency = strtoupper((string) ($p['currency'] ?? $this->defaultCurrency));
        $amount = (int) ($p['amount_minor'] ?? 0);
        $member = isset($p['member_id']) ? (int) $p['member_id'] : null;

        if ($amount <= 0 && $type !== 'payments.payment.refunded.v1') {
            return null; // nothing to post (free plan, zero invoice)
        }

        return match ($type) {
            'payments.payment.succeeded.v1' => new EntryDraft(
                $this->provider($p)['journal'],
                $this->date($p['succeeded_at'] ?? null, $occurredAt),
                sprintf('Paiement %s (%s) - %s', $p['intent_id'] ?? '', $p['provider'] ?? '', $p['purpose'] ?? ''),
                [
                    EntryLine::debit($this->provider($p)['account'], $amount, memberId: $member),
                    EntryLine::credit('payments_suspense', $amount, memberId: $member),
                ],
                $currency, $type, (string) $p['intent_id'], $this->ref($p),
            ),
            'payments.payment.refunded.v1' => ($refund = (int) ($p['refunded_amount_minor'] ?? 0)) <= 0 ? null : new EntryDraft(
                $this->provider($p)['journal'],
                $this->date($p['refunded_at'] ?? null, $occurredAt),
                sprintf('Remboursement %s (%s)', $p['intent_id'] ?? '', $p['provider'] ?? ''),
                [
                    // A duplicate settlement sat in suspense as a refund liability: the refund clears it.
                    EntryLine::debit(empty($p['duplicate_of']) ? 'refunds' : 'payments_suspense', $refund, memberId: $member),
                    EntryLine::credit($this->provider($p)['account'], $refund, memberId: $member),
                ],
                $currency, $type, $p['intent_id'].'@'.($p['refunded_at'] ?? $occurredAt->format(DATE_ATOM)), $this->ref($p),
            ),
            'dues.invoice.issued.v1' => new EntryDraft(
                'VT',
                $this->date($p['issued_at'] ?? null, $occurredAt),
                sprintf('Cotisation %s - facture %s', $p['year'] ?? '', $p['invoice_id']),
                [
                    EntryLine::debit('member_receivables', $amount, memberId: $member),
                    EntryLine::credit('dues_revenue', $amount, memberId: $member),
                ],
                $currency, $type, (string) $p['invoice_id'],
            ),
            'dues.invoice.paid.v1' => new EntryDraft(
                'OD',
                $this->date($p['paid_at'] ?? null, $occurredAt),
                sprintf('Règlement cotisation - facture %s', $p['invoice_id']),
                [
                    EntryLine::debit('payments_suspense', $amount, memberId: $member),
                    EntryLine::credit('member_receivables', $amount, memberId: $member),
                ],
                $currency, $type, (string) $p['invoice_id'], isset($p['intent_id']) ? (string) $p['intent_id'] : null,
            ),
            'plans.subscription.activated.v1' => new EntryDraft(
                empty($p['intent_id']) ? 'VT' : 'OD',
                $this->date($p['period_start'] ?? null, $occurredAt),
                sprintf('Abonnement formule %s (%s → %s)', $p['plan_id'] ?? '', $p['period_start'] ?? '', $p['period_end'] ?? ''),
                [
                    EntryLine::debit(empty($p['intent_id']) ? 'member_receivables' : 'payments_suspense', $amount, memberId: $member),
                    EntryLine::credit('subscription_revenue', $amount, memberId: $member),
                ],
                $currency, $type, (string) $p['subscription_id'], isset($p['intent_id']) ? (string) $p['intent_id'] : null,
            ),
            'projects.contribution.confirmed.v1' => new EntryDraft(
                'OD',
                $this->date($p['confirmed_at'] ?? null, $occurredAt),
                sprintf('Contribution projet %s', $p['project_id']),
                [
                    EntryLine::debit('payments_suspense', $amount, (int) $p['project_id'], $member),
                    EntryLine::credit('project_restricted_funds', $amount, (int) $p['project_id'], $member),
                ],
                $currency, $type, (string) $p['contribution_id'], isset($p['intent_id']) ? (string) $p['intent_id'] : null,
            ),
            'projects.expense.recorded.v1' => new EntryDraft(
                'OD',
                $this->date($p['recorded_at'] ?? null, $occurredAt),
                sprintf('Dépense projet %s - %s', $p['project_id'], $p['category'] ?? ''),
                [
                    EntryLine::debit('project_expenses', $amount, (int) $p['project_id']),
                    EntryLine::credit('suppliers', $amount, (int) $p['project_id']),
                    EntryLine::debit('project_restricted_funds', $amount, (int) $p['project_id']),
                    EntryLine::credit('restricted_funds_released', $amount, (int) $p['project_id']),
                ],
                $currency, $type, (string) $p['expense_id'],
            ),
            default => null,
        };
    }

    /** Which numbered document the event produces, if any. */
    public function documentFor(string $type): ?string
    {
        return match ($type) {
            'dues.invoice.issued.v1' => 'invoice',
            'dues.invoice.paid.v1', 'plans.subscription.activated.v1', 'projects.contribution.confirmed.v1' => 'receipt',
            default => null,
        };
    }

    /** @return array{account: string, journal: string} */
    private function provider(array $p): array
    {
        return $this->providers[(string) ($p['provider'] ?? '')] ?? $this->providers['*'] ?? ['account' => 'bank', 'journal' => 'BQ'];
    }

    private function ref(array $p): ?string
    {
        return isset($p['provider_transaction_id']) ? (string) $p['provider_transaction_id'] : null;
    }

    private function date(mixed $value, DateTimeImmutable $fallback): DateTimeImmutable
    {
        if (is_string($value) && $value !== '') {
            try {
                return new DateTimeImmutable($value);
            } catch (Throwable) {
                // fall through
            }
        }

        return $fallback;
    }
}

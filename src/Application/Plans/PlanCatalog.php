<?php

declare(strict_types=1);

namespace Application\Plans;

use App\Models\MembershipPlan;
use Application\Membership\Queries\ListMembershipTiers;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * How plans are presented: relative upgrade/downgrade labels, the feature
 * comparison matrix and the illustrative membership card previews. Pure
 * presentation; the rules for changing plan live in the Plans domain.
 */
final class PlanCatalog
{
    public const FORUM_LABELS = [
        'none' => 'Not included',
        'selected' => 'Selected forums by invitation',
        'all' => 'Standing access',
    ];

    public const RESPONSE_LABELS = [
        'standard' => 'Standard',
        'priority' => 'Priority',
        'dedicated' => 'Priority, named partner',
    ];

    public const VOTE_LABELS = [
        1 => 'Affiliate-level motions',
        2 => 'Up to Principal-level motions',
        3 => 'Every motion',
    ];

    public function __construct(private readonly ListMembershipTiers $tiers) {}

    /** 'current' | 'upgrade' | 'downgrade' | 'none' (no membership) for a plan. */
    public function relation(MembershipPlan $plan, int $currentRank): string
    {
        if ($currentRank === 0) {
            return 'none';
        }

        return match (true) {
            $plan->rank() === $currentRank => 'current',
            $plan->rank() > $currentRank => 'upgrade',
            default => 'downgrade',
        };
    }

    /** Props for a sample <x-membership-card> of the given tier (illustrative data only). */
    public function sampleCard(string $tierSlug): ?array
    {
        $tier = $this->tiers->bySlug($tierSlug);

        if ($tier === null) {
            return null;
        }

        $samples = [
            'sovereign-partner' => [
                'variant' => 'organisation',
                'name' => 'Republic of Valcoria — Ministry of Finance',
                'representative' => 'Dr. Amara N. Osei',
                'representativeTitle' => 'Permanent Secretary',
                'memberId' => 'UG · 2018 · 000012',
                'issuedOn' => Carbon::parse('2024-01-15'),
                'validThrough' => Carbon::parse('2029-01-14'),
            ],
            'principal-circle' => [
                'variant' => 'individual',
                'name' => 'Isabelle Fontaine-Whitmore',
                'representative' => null,
                'representativeTitle' => null,
                'memberId' => 'UG · 2023 · 004821',
                'issuedOn' => Carbon::parse('2026-06-01'),
                'validThrough' => Carbon::parse('2031-05-31'),
            ],
            'corporate-affiliate' => [
                'variant' => 'organisation',
                'name' => 'Castellane Atlantic Holdings',
                'representative' => 'Marcus Reyes',
                'representativeTitle' => 'Chief Strategy Officer',
                'memberId' => 'UG · 2021 · 001147',
                'issuedOn' => Carbon::parse('2025-03-01'),
                'validThrough' => Carbon::parse('2030-02-28'),
            ],
        ];

        return isset($samples[$tierSlug]) ? ['tier' => $tier] + $samples[$tierSlug] : null;
    }

    /**
     * Feature comparison rows: [label, [planId => string|bool]].
     *
     * @param  Collection<int, MembershipPlan>  $plans
     * @return list<array{0: string, 1: array<int, string|bool>}>
     */
    public function matrix(Collection $plans): array
    {
        $row = static function (string $label, callable $cell) use ($plans): array {
            return [$label, $plans->mapWithKeys(fn (MembershipPlan $p) => [$p->id => $cell($p->limits ?? [])])->all()];
        };

        return [
            ['Membership card and certificate', $plans->mapWithKeys(fn (MembershipPlan $p) => [$p->id => true])->all()],
            ['Member directory listing', $plans->mapWithKeys(fn (MembershipPlan $p) => [$p->id => true])->all()],
            $row('Connection requests per month', fn (array $l) => array_key_exists('connection_requests_per_month', $l) && $l['connection_requests_per_month'] !== null
                ? (string) $l['connection_requests_per_month']
                : 'Unlimited'),
            ['Private messaging with connections', $plans->mapWithKeys(fn (MembershipPlan $p) => [$p->id => true])->all()],
            $row('Votes on', fn (array $l) => self::VOTE_LABELS[(int) ($l['vote_rank'] ?? 1)] ?? self::VOTE_LABELS[1]),
            $row('Open motions for a vote', fn (array $l) => (bool) ($l['can_create_motions'] ?? false)),
            $row('Invitation-only forums', fn (array $l) => self::FORUM_LABELS[$l['forum_access'] ?? 'none'] ?? self::FORUM_LABELS['none']),
            $row('Inquiry response', fn (array $l) => self::RESPONSE_LABELS[$l['inquiry_response'] ?? 'standard'] ?? self::RESPONSE_LABELS['standard']),
            ['Verified identity and company badges', $plans->mapWithKeys(fn (MembershipPlan $p) => [$p->id => true])->all()],
        ];
    }
}

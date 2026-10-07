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
        1 => 'Motions open to all members',
        2 => 'Up to level 2 motions',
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
            'micro-small-enterprise' => ['organisation', 'Atelier Ndjock Couture', 'Esther Ndjock', 'Founder', 'UG · 2026 · 000318', '2026-02-01'],
            'startup' => ['organisation', 'Kmer Agritech Labs', 'Boris Tchoumi', 'Chief Executive Officer', 'UG · 2026 · 000207', '2026-01-12'],
            'standard-company' => ['organisation', 'Sanaga Logistics SA', 'Marie-Claire Abena', 'Managing Director', 'UG · 2025 · 000114', '2025-03-01'],
            'cooperative-association' => ['organisation', 'Coopérative des Planteurs du Moungo', 'Joseph Ebongue', 'President', 'UG · 2025 · 000096', '2025-06-15'],
            'institutional-partner' => ['organisation', 'Chambre Régionale des Métiers', 'Dr. Aïcha Bello', 'Secretary General', 'UG · 2024 · 000012', '2024-01-15'],
            'honorary-special' => ['individual', 'Pr. Emmanuel Nkoulou', null, null, 'UG · 2024 · 000003', '2024-05-20'],
        ];

        if (! isset($samples[$tierSlug])) {
            return null;
        }

        [$variant, $name, $representative, $title, $memberId, $issued] = $samples[$tierSlug];
        $issuedOn = Carbon::parse($issued);

        return [
            'tier' => $tier,
            'variant' => $variant,
            'name' => $name,
            'representative' => $representative,
            'representativeTitle' => $title,
            'memberId' => $memberId,
            'issuedOn' => $issuedOn,
            'validThrough' => $issuedOn->copy()->addYears(5)->subDay(),
        ];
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

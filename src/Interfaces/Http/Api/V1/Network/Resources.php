<?php

declare(strict_types=1);

namespace Interfaces\Http\Api\V1\Network;

use App\Models\Connection;
use App\Models\MembershipPlan;
use App\Models\PlanChangeRequest;
use App\Models\User;

/** JSON shapes for the Plans and Network endpoints. Fields are additive-only within v1. */
final class Resources
{
    /**
     * @param  array<string, mixed>  $payload  ProfilePresenter::publicPayload()
     * @return array<string, mixed>
     */
    public static function member(array $payload): array
    {
        return $payload;
    }

    /** @return array<string, mixed> */
    public static function connection(Connection $c, User $viewer): array
    {
        $other = $c->otherParty($viewer);

        return [
            'id' => $c->id,
            'kind' => $c->kind,
            'status' => $c->status,
            'direction' => match (true) {
                $c->status === 'blocked' => 'blocked',
                $c->requester_id === $viewer->id => 'sent',
                default => 'received',
            },
            'message' => $c->message,
            'topic' => $c->topic,
            'shared_sectors' => $c->shared_sectors ?? [],
            'match_score' => $c->match_score,
            'responded_at' => $c->responded_at?->toIso8601String(),
            'created_at' => $c->created_at?->toIso8601String(),
            'conversation_id' => $c->status === 'accepted' ? $c->conversation?->id : null,
            'member' => [
                'slug' => $other->profile?->slug,
                'name' => $other->profile?->display_name ?: $other->name,
                'headline' => $other->profile?->headline,
                'avatar_url' => $other->profile?->avatarUrl(),
            ],
        ];
    }

    /** @return array<string, mixed> */
    public static function plan(MembershipPlan $p): array
    {
        return [
            'id' => $p->id,
            'slug' => $p->slug,
            'name' => $p->name,
            'tier_slug' => $p->tier_slug,
            'rank' => $p->rank(),
            'tagline' => $p->tagline,
            'price_cents' => $p->price_cents,
            'price_max_cents' => $p->maxCents(),
            'currency' => $p->currency,
            'billing_interval' => $p->billing_interval,
            'features' => $p->features ?? [],
            'limits' => $p->limits ?? [],
            'is_featured' => (bool) $p->is_featured,
        ];
    }

    /** @return array<string, mixed> */
    public static function planRequest(PlanChangeRequest $r): array
    {
        return [
            'id' => $r->id,
            'status' => $r->status,
            'from_plan_id' => $r->from_plan_id,
            'to_plan_id' => $r->to_plan_id,
            'amount_cents' => $r->amount_cents,
            'note' => $r->note,
            'response_note' => $r->response_note,
            'reviewed_at' => $r->reviewed_at?->toIso8601String(),
            'created_at' => $r->created_at?->toIso8601String(),
        ];
    }
}

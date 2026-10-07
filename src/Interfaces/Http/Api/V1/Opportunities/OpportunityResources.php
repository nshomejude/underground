<?php

declare(strict_types=1);

namespace Interfaces\Http\Api\V1\Opportunities;

use App\Models\User;
use Infrastructure\Persistence\Eloquent\Network\Opportunities\DealRecord;
use Infrastructure\Persistence\Eloquent\Network\Opportunities\DealStageChangeRecord;
use Infrastructure\Persistence\Eloquent\Network\Opportunities\OpportunityRecord;
use Infrastructure\Persistence\Eloquent\Network\Opportunities\OpportunityResponseRecord;

/** JSON shapes for opportunities, responses and deals. Fields are additive-only within v1; no emails, ever. */
final class OpportunityResources
{
    /** @return array<string, mixed> */
    public static function opportunity(OpportunityRecord $o, int $viewerId): array
    {
        return [
            'id' => $o->id,
            'type' => $o->type,
            'title' => $o->title,
            'description' => $o->description,
            'sectors' => array_values((array) $o->sectors),
            'wanted_roles' => array_values((array) ($o->wanted_roles ?? [])),
            'region' => $o->region,
            'value' => [
                'min_minor' => $o->value_min_minor,
                'max_minor' => $o->value_max_minor,
                'currency' => $o->currency,
            ],
            'deadline' => $o->deadline?->toDateString(),
            'visibility' => $o->visibility,
            'status' => $o->status,
            'is_mine' => (int) $o->member_id === $viewerId,
            'member' => self::member($o->owner),
            'created_at' => $o->created_at?->toIso8601String(),
            'updated_at' => $o->updated_at?->toIso8601String(),
        ];
    }

    /** @return array<string, mixed> */
    public static function response(OpportunityResponseRecord $r): array
    {
        return [
            'id' => $r->id,
            'opportunity_id' => $r->opportunity_id,
            'message' => $r->message,
            'status' => $r->status,
            'match_score' => $r->match_score,
            'decided_at' => $r->decided_at?->toIso8601String(),
            'created_at' => $r->created_at?->toIso8601String(),
            'member' => self::member($r->responder),
        ];
    }

    /** @return array<string, mixed> */
    public static function deal(DealRecord $d, int $viewerId): array
    {
        $other = (int) $d->owner_id === $viewerId ? $d->counterparty : $d->owner;

        return [
            'id' => $d->id,
            'title' => $d->title,
            'stage' => $d->stage,
            'value' => ['minor' => $d->value_minor, 'currency' => $d->currency],
            'lost_reason' => $d->lost_reason,
            'opportunity_id' => $d->opportunity_id,
            'connection_id' => $d->connection_id,
            'role' => (int) $d->owner_id === $viewerId ? 'owner' : 'counterparty',
            'counterparty' => self::member($other),
            'closed_at' => $d->closed_at?->toIso8601String(),
            'created_at' => $d->created_at?->toIso8601String(),
            'updated_at' => $d->updated_at?->toIso8601String(),
        ];
    }

    /** @return array<string, mixed> */
    public static function stageChange(DealStageChangeRecord $c): array
    {
        return [
            'from' => $c->from_stage,
            'to' => $c->to_stage,
            'value' => ['minor' => $c->value_minor, 'currency' => $c->currency],
            'changed_at' => $c->changed_at?->toIso8601String(),
        ];
    }

    /** @return array{slug: ?string, name: ?string, headline: ?string}|null */
    public static function member(?User $user): ?array
    {
        if ($user === null) {
            return null;
        }

        return [
            'slug' => $user->profile?->slug,
            'name' => $user->profile?->display_name ?: $user->name,
            'headline' => $user->profile?->headline,
        ];
    }
}

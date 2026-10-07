<?php

declare(strict_types=1);

namespace Application\Governance\Proposals\Support;

use App\Models\User;
use Infrastructure\Governance\Proposals\Models\ProposalCommentRecord;
use Infrastructure\Governance\Proposals\Models\ProposalRecord;

/** The public shape of proposals and comments, shared by the API and the web pages. Never exposes emails. */
final class ProposalPresenter
{
    /** @return array<string, mixed> */
    public static function summary(ProposalRecord $p): array
    {
        $status = $p->statusEnum();

        return [
            'id' => (int) $p->id,
            'title' => $p->title,
            'category' => $p->category,
            'sector' => $p->sector,
            'status' => $status->value,
            'status_label' => $status->label(),
            'supporters_count' => (int) $p->supporters_count,
            'author' => ['id' => (int) $p->author_id, 'name' => $p->author?->name],
            'motion_id' => $p->motion_id === null ? null : (int) $p->motion_id,
            'submitted_at' => $p->submitted_at?->toIso8601String(),
            'created_at' => $p->created_at?->toIso8601String(),
        ];
    }

    /** @return array<string, mixed> */
    public static function detail(ProposalRecord $p, User $viewer, bool $supported, int $threshold): array
    {
        $domain = $p->toDomain();
        $isAuthor = (int) $p->author_id === (int) $viewer->id;

        return self::summary($p) + [
            'problem' => $p->problem,
            'proposed_change' => $p->proposed_change,
            'rationale' => $p->rationale,
            'attachments' => array_values((array) ($p->attachments ?? [])),
            'support_threshold' => $threshold,
            'review' => $p->reviewed_at === null ? null : [
                'note' => $p->review_note,
                'reviewed_at' => $p->reviewed_at->toIso8601String(),
            ],
            'promoted_at' => $p->promoted_at?->toIso8601String(),
            'viewer' => [
                'is_author' => $isAuthor,
                'supported' => $supported,
                'can_edit' => $isAuthor && $domain->isEditable(),
                'can_submit' => $isAuthor && $domain->isEditable(),
                'can_support' => ! $isAuthor && ! $supported && $domain->acceptsSupport(),
                'can_withdraw_support' => $supported && $p->status === 'submitted',
                'can_comment' => $domain->acceptsComments(),
            ],
        ];
    }

    /** @return array<string, mixed> */
    public static function comment(ProposalCommentRecord $c, User $viewer): array
    {
        $hidden = $c->isHidden();
        $showBody = ! $hidden || (bool) $viewer->is_admin;

        return [
            'id' => (int) $c->id,
            'parent_id' => $c->parent_id === null ? null : (int) $c->parent_id,
            'author' => ['id' => (int) $c->user_id, 'name' => $c->user?->name],
            'body' => $showBody ? $c->body : null,
            'hidden' => $hidden,
            'mine' => (int) $c->user_id === (int) $viewer->id,
            'created_at' => $c->created_at?->toIso8601String(),
        ] + ($viewer->is_admin ? ['reports_count' => (int) $c->reports_count, 'hidden_reason' => $c->hidden_reason] : []);
    }
}

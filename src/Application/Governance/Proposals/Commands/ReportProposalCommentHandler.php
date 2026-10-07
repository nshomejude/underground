<?php

declare(strict_types=1);

namespace Application\Governance\Proposals\Commands;

use Application\Governance\Proposals\Support\ProposalStore;
use Domain\Governance\Proposals\ProposalRuleViolation;
use Illuminate\Support\Facades\DB;
use Infrastructure\Governance\Proposals\Models\ProposalCommentRecord;

final readonly class ReportProposalCommentHandler
{
    public function __construct(private ProposalStore $store) {}

    public function __invoke(ReportProposalComment $command): void
    {
        $actor = $this->store->actor($command->actorId);
        $record = $this->store->visibleForUpdate($command->proposalId, $actor);

        $comment = ProposalCommentRecord::query()->where('proposal_id', $record->id)->lockForUpdate()->find($command->commentId);

        if ($comment === null || ($comment->isHidden() && ! $actor->is_admin)) {
            throw ProposalRuleViolation::notFound('Comment');
        }

        if ((int) $comment->user_id === (int) $actor->id) {
            throw ProposalRuleViolation::conflict('You cannot report your own comment.', 'proposal-comment-own-report');
        }

        $inserted = DB::table('proposal_comment_reports')->insertOrIgnore([
            'comment_id' => $comment->id, 'user_id' => $actor->id,
            'reason' => $command->reason === null ? null : mb_substr(trim($command->reason), 0, 500), 'created_at' => now(),
        ]);

        if ($inserted === 0) {
            return;
        }

        $reports = DB::table('proposal_comment_reports')->where('comment_id', $comment->id)->count();
        $autoHide = (int) config('proposals.auto_hide_reports', 3);
        $updates = ['reports_count' => $reports];

        if (! $comment->isHidden() && $autoHide > 0 && $reports >= $autoHide) {
            $updates += ['hidden_at' => now(), 'hidden_reason' => 'Hidden automatically after member reports, pending moderation.'];
        }

        $comment->forceFill($updates)->save();
        $this->store->log((int) $record->id, 'comment_reported', (int) $actor->id, "Comment #{$comment->id}");
    }
}

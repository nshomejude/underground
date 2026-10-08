<?php

declare(strict_types=1);

namespace Application\Membership\Commands;

use Application\Membership\Actions\AssignMembershipTier;
use Domain\Membership\Events\MemberAdministered;
use Domain\Membership\Repositories\MembershipApplicationRepository;
use Domain\Membership\ValueObjects\MembershipReference;
use Domain\Shared\Exceptions\RuleViolation;
use Domain\Shared\ValueObjects\Slug;
use Shared\Outbox\Outbox;

final class ChangeMemberCategoryHandler
{
    public const EVENT = 'membership.member.category_changed.v1';

    public function __construct(
        private readonly MembershipApplicationRepository $applications,
        private readonly AssignMembershipTier $assignTier,
        private readonly Outbox $outbox,
    ) {}

    public function __invoke(ChangeMemberCategory $command): void
    {
        MemberRow::lock($command->reference);
        $application = $this->applications->findByReference(MembershipReference::fromString($command->reference))
            ?? throw RuleViolation::notFound('Member not found.');
        $from = $application->tier->value;

        ($this->assignTier)($application, Slug::fromString($command->tierSlug));

        if ($from !== $command->tierSlug) {
            $this->outbox->record(new MemberAdministered(self::EVENT, $command->reference, (string) $command->adminId, ['from' => $from, 'to' => $command->tierSlug]));
        }
    }
}

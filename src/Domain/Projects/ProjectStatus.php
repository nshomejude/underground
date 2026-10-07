<?php

declare(strict_types=1);

namespace Domain\Projects;

use Domain\Shared\Exceptions\RuleViolation;

/** Lifecycle: draft → fundraising → funded → in_progress → completed, or cancelled from any open state. */
enum ProjectStatus: string
{
    case Draft = 'draft';
    case Fundraising = 'fundraising';
    case Funded = 'funded';
    case InProgress = 'in_progress';
    case Completed = 'completed';
    case Cancelled = 'cancelled';

    /** @return list<self> */
    public function next(): array
    {
        return match ($this) {
            self::Draft => [self::Fundraising, self::Cancelled],
            self::Fundraising => [self::Funded, self::InProgress, self::Cancelled],
            self::Funded => [self::InProgress, self::Cancelled],
            self::InProgress => [self::Completed, self::Cancelled],
            self::Completed, self::Cancelled => [],
        };
    }

    public function canTransitionTo(self $to): bool
    {
        return in_array($to, $this->next(), true);
    }

    public function assertCanTransitionTo(self $to): void
    {
        if (! $this->canTransitionTo($to)) {
            throw RuleViolation::conflict(sprintf('A %s project cannot move to %s.', $this->value, $to->value), 'status');
        }
    }

    public function acceptsContributions(): bool
    {
        return in_array($this, [self::Fundraising, self::Funded, self::InProgress], true);
    }

    public function isPubliclyVisible(): bool
    {
        return $this !== self::Draft;
    }

    public function label(): string
    {
        return ucfirst(str_replace('_', ' ', $this->value));
    }
}

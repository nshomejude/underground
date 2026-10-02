<?php

declare(strict_types=1);

namespace Application\Governance\Commands;

/**
 * Scheduled sweep for the time-driven part of a motion's life: announce motions whose opening time has
 * arrived, flag those closing within 24 hours, and announce outcomes that were never announced.
 * Each step records an outbox event (listeners send the emails) and stamps the motion so it never repeats.
 * Returns array{opened: int, reminders: int, outcomes: int}.
 */
final readonly class AnnounceMotionLifecycle {}

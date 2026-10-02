<?php

declare(strict_types=1);

namespace Application\Verification\Commands;

/**
 * Retention job: purge old rejected/expired/withdrawn files, mark lapsed approvals as expired,
 * optionally strip approved images. Handler returns array{purged:int, expired:int, stripped:int}.
 */
final readonly class PurgeExpiredVerifications {}

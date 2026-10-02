<?php

declare(strict_types=1);

namespace Application\Governance\Commands;

/** Close every open motion past its closing time. Idempotent. Returns how many were closed now. */
final readonly class CloseDueMotions {}

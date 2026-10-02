<?php

declare(strict_types=1);

namespace Application\Network\Commands;

/** A member asks another (by profile slug) to connect or collaborate. Handler returns the connection id. */
final readonly class RequestConnection
{
    /**
     * @param  'connect'|'collaborate'  $kind
     * @param  list<string>  $sectors  sectors in common to highlight on a collaboration request
     */
    public function __construct(
        public int $fromUserId,
        public string $toSlug,
        public string $kind,
        public string $message,
        public ?string $topic = null,
        public array $sectors = [],
    ) {}
}

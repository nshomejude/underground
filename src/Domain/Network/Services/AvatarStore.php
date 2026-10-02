<?php

declare(strict_types=1);

namespace Domain\Network\Services;

/** Where profile photos live. */
interface AvatarStore
{
    /** Stores a processed (square, 512px) copy of the image at `$localPath` and returns its storage path. */
    public function store(string $localPath, string $extension): string;

    /** Removes a previously stored photo (ignores paths this store did not create). */
    public function delete(?string $path): void;
}

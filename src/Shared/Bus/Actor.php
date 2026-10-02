<?php

declare(strict_types=1);

namespace Shared\Bus;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

/** The acting user of the current request/session, as a string id, or null (console, guest). */
final class Actor
{
    public static function id(): ?string
    {
        $request = app()->bound('request') ? app('request') : null;
        $user = $request instanceof Request ? $request->user() : null;
        $user ??= Auth::user();

        $id = $user?->getAuthIdentifier();

        return $id === null ? null : (string) $id;
    }
}

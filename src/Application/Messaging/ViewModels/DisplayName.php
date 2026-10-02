<?php

declare(strict_types=1);

namespace Application\Messaging\ViewModels;

use App\Models\User;

final class DisplayName
{
    /** The profile's display name when set, else the account name. */
    public static function of(User $user): string
    {
        return $user->profile?->display_name ?: $user->name;
    }

    public static function initials(string $name): string
    {
        return collect(preg_split('/\s+/', trim($name)))->filter()->take(2)
            ->map(fn ($p) => mb_strtoupper(mb_substr($p, 0, 1)))->implode('') ?: 'U';
    }
}

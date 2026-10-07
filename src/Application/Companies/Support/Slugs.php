<?php

declare(strict_types=1);

namespace Application\Companies\Support;

use Illuminate\Support\Str;
use Infrastructure\Companies\Models\Company;

final class Slugs
{
    /** A URL slug for the name, suffixed until it is unique among companies (soft-deleted included). */
    public static function unique(string $name): string
    {
        $base = Str::limit(Str::slug($name), 80, '') ?: 'company';
        $base = ctype_digit($base) || $base === 'me' ? 'company-'.$base : $base; // ids and /companies/me stay unambiguous
        $slug = $base;

        for ($i = 2; Company::withTrashed()->where('slug', $slug)->exists(); $i++) {
            $slug = $base.'-'.$i;
        }

        return $slug;
    }
}

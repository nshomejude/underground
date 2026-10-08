<?php

declare(strict_types=1);

/*
|--------------------------------------------------------------------------
| FECAPME public marketing figures
|--------------------------------------------------------------------------
| Headline numbers shown on public pages (homepage stats strip). They are
| editorial claims maintained by the federation, not live counts, so they
| live in config rather than in templates. Labels come from lang/<locale>/home.php.
*/

return [
    'stats' => [
        ['key' => 'members', 'value' => env('FECAPME_STAT_MEMBERS', '2 500+'), 'icon' => 'users'],
        ['key' => 'regions', 'value' => env('FECAPME_STAT_REGIONS', '10'), 'icon' => 'map'],
        ['key' => 'sectors', 'value' => env('FECAPME_STAT_SECTORS', '25+'), 'icon' => 'cog'],
        ['key' => 'programmes', 'value' => env('FECAPME_STAT_PROGRAMMES', '100+'), 'icon' => 'trending-up'],
        ['key' => 'partnerships', 'value' => env('FECAPME_STAT_PARTNERSHIPS', '30+'), 'icon' => 'handshake'],
        ['key' => 'years', 'value' => env('FECAPME_STAT_YEARS', '20+'), 'icon' => 'calendar'],
    ],
];

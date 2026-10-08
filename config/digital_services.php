<?php

declare(strict_types=1);

/*
|--------------------------------------------------------------------------
| Services numériques (/services-digitaux)
|--------------------------------------------------------------------------
| Each card links to a REAL named route (resolved with Route::has; a card whose
| route is not registered is hidden). `category` drives the client-side filter
| tabs. Titles and texts come from lang/<locale>/programmes.php
| (programmes.services.items.<key>.title|text). `tone` = brand (green) or gold.
*/

return [
    'categories' => ['adhesion', 'annuaire', 'formations', 'financement', 'conseil', 'evenements'],

    'services' => [
        ['key' => 'membership', 'category' => 'adhesion', 'icon' => 'user-plus', 'tone' => 'brand', 'route' => 'membership.index'],
        ['key' => 'directory', 'category' => 'annuaire', 'icon' => 'search', 'tone' => 'gold', 'route' => 'companies.index'],
        ['key' => 'training', 'category' => 'formations', 'icon' => 'graduation-cap', 'tone' => 'gold', 'route' => 'events'],
        ['key' => 'financing', 'category' => 'financement', 'icon' => 'coins', 'tone' => 'gold', 'route' => 'projects'],
        ['key' => 'support', 'category' => 'conseil', 'icon' => 'message-circle', 'tone' => 'gold', 'route' => 'contact'],
        ['key' => 'events', 'category' => 'evenements', 'icon' => 'calendar', 'tone' => 'gold', 'route' => 'events'],
        ['key' => 'library', 'category' => 'conseil', 'icon' => 'file-text', 'tone' => 'gold', 'route' => 'pages.documents'],
        ['key' => 'portal', 'category' => 'adhesion', 'icon' => 'monitor', 'tone' => 'gold', 'route' => 'account.show'],
        ['key' => 'news', 'category' => 'evenements', 'icon' => 'megaphone', 'tone' => 'gold', 'route' => 'insights.index'],
    ],

    /*
    | Stats row of the bottom CTA band. `members` reuses the federation's
    | editorial figure (config/fecapme.php stats.members); `services` is the
    | number of cards above. The two below are EDITORIAL CLAIMS maintained by
    | the federation (not measured by the app); override them via .env.
    */
    'satisfaction' => env('FECAPME_STAT_SATISFACTION', '95 %'),
    'secure' => env('FECAPME_STAT_SECURE', '100 %'),
];

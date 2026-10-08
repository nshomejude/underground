<?php

declare(strict_types=1);

/*
|--------------------------------------------------------------------------
| Media library slots
|--------------------------------------------------------------------------
| Named photo slots of the public pages. Each falls back to the INTERIM file
| (public/images/fx/..., see docs/design/photo-credits.md) until an admin uploads
| a licensed replacement under Admin > Content > Media library.
| slot => [label, group, fallback path relative to public/].
*/

$slots = [
    'home-hero' => ['Homepage hero', 'Homepage', 'images/fx/home/hero-reunification.webp'],
    'adhesion-hero' => ['Adhésion hero', 'Adhésion', 'images/fx/portal/hero-monument.webp'],
    'adhesion-advisor' => ['Adhésion advisor (contact card)', 'Adhésion', 'images/fx/adhesion/conseillere.webp'],
    'membership-hero' => ['Membership page hero', 'Adhésion', 'images/fx/pages/monument-yaounde.webp'],
    'services-hero' => ['Digital services hero', 'Services', 'images/fx/programmes/services-hero.webp'],
    'services-cta' => ['Digital services call-to-action person', 'Services', 'images/fx/programmes/services-cta-person.webp'],
    'programme-hero' => ['Programme page hero', 'Programmes', 'images/fx/programmes/programme-hero.webp'],
    'programme-video' => ['Programme video poster (default)', 'Programmes', 'images/fx/programmes/programme-video.webp'],
];

$benefits = ['representation', 'formation', 'reseau', 'intelligence', 'conseil', 'marches', 'numerique', 'financement', 'visibilite'];
foreach ($benefits as $i => $file) {
    $slots['benefit-'.($i + 1)] = ['Benefit card '.($i + 1).' ('.$file.')', 'Adhésion benefits', 'images/fx/adhesion/'.$file.'.webp'];
}

$homeProgrammes = ['digitalisation', 'comptabilite', 'capacites', 'entrepreneuriat', 'marches', 'femmes-jeunes'];
foreach ($homeProgrammes as $i => $file) {
    $slots['home-programme-'.($i + 1)] = ['Homepage programme card '.($i + 1).' ('.$file.')', 'Homepage', 'images/fx/home/prog-'.$file.'.webp'];
}

for ($i = 1; $i <= 6; $i++) {
    $slots['programme-card-'.$i] = ['Programme list card '.$i, 'Programmes', 'images/fx/directory/programme-'.$i.'.webp'];
}

return [
    'disk' => env('MEDIA_DISK', 'public'),
    'max_kb' => 8192,
    'max_width' => 1920,
    'slots' => $slots,
];

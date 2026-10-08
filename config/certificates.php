<?php

return [
    // Disk for issued certificate PDFs (keep it private). Empty = filesystems.documents_disk.
    'disk' => env('CERTIFICATES_DISK'),

    // Key for the application-level signature (HMAC-SHA256 of each PDF's SHA-256).
    // Empty = hashes are stored unsigned. Changing it invalidates earlier signatures.
    'signing_key' => env('CERTIFICATE_SIGNING_KEY', ''),

    // Place printed on the "Fait à ..., le ..." line.
    'place' => env('CERTIFICATE_PLACE', 'Yaoundé'),

    // Signatories. `image` is a path (absolute, or relative to the project root) to a transparent
    // PNG of the handwritten signature; when absent the certificate prints a blank signing line.
    'signatories' => [
        'president' => [
            'name' => env('CERTIFICATE_PRESIDENT_NAME'),
            'image' => env('CERTIFICATE_PRESIDENT_SIGNATURE'),
        ],
        'secretary' => [
            'name' => env('CERTIFICATE_SECRETARY_NAME'),
            'image' => env('CERTIFICATE_SECRETARY_SIGNATURE'),
        ],
    ],

    // Membership tier slug => design variant. Covers the current tiers and the legacy ones so the
    // template works on both sides of the tier migration. Unknown slugs fall back to `default`.
    'default_variant' => 'standard',
    'tiers' => [
        'micro-small-enterprise' => 'micro',
        'startup' => 'startup',
        'standard-company' => 'standard',
        'cooperative-association' => 'cooperative',
        'institutional-partner' => 'institutional',
        'honorary-special' => 'honorary',
        // legacy tiers
        'corporate-affiliate' => 'standard',
        'sovereign-partner' => 'institutional',
        'principal-circle' => 'honorary',
    ],

    /*
     * Design variants. `layout` picks the frame (classic = green guilloche, institutional = gold
     * art-deco). `code` goes into the displayed membership number (FEC/{code}/{year}/{seq}).
     * `title_*` is the category plate; `entity_*` names the holder in the certification text.
     * micro and startup have no approved mockup: they derive from standard with their own accent.
     */
    'variants' => [
        'standard' => [
            'layout' => 'classic', 'code' => 'MBR', 'accent' => '#003726', 'plate' => false,
            'title_fr' => 'Membre Entreprise', 'title_en' => 'Company Member',
            'entity_fr' => "l'entreprise", 'entity_en' => 'the company',
            'registration_fr' => 'RCCM', 'registration_en' => 'Trade Register No.',
        ],
        'micro' => [
            'layout' => 'classic', 'code' => 'MPE', 'accent' => '#1F6B3A', 'plate' => true,
            'title_fr' => 'Micro / Petite Entreprise', 'title_en' => 'Micro / Small Enterprise Member',
            'entity_fr' => "l'entreprise", 'entity_en' => 'the enterprise',
            'registration_fr' => 'RCCM', 'registration_en' => 'Trade Register No.',
        ],
        'startup' => [
            'layout' => 'classic', 'code' => 'STP', 'accent' => '#0B5C6B', 'plate' => true,
            'title_fr' => 'Start-up', 'title_en' => 'Start-up Member',
            'entity_fr' => 'la start-up', 'entity_en' => 'the start-up',
            'registration_fr' => 'RCCM', 'registration_en' => 'Trade Register No.',
        ],
        'cooperative' => [
            'layout' => 'classic', 'code' => 'COP', 'accent' => '#003726', 'plate' => true,
            'title_fr' => 'Coopérative / Association', 'title_en' => 'Cooperative / Association Member',
            'entity_fr' => 'la coopérative / association', 'entity_en' => 'the cooperative / association',
            'registration_fr' => "N° d'Enregistrement", 'registration_en' => 'Registration No.',
        ],
        'institutional' => [
            'layout' => 'institutional', 'code' => 'PART', 'accent' => '#0B2A4A', 'plate' => true,
            'title_fr' => 'Partenaire Institutionnel / Corporate', 'title_en' => 'Institutional / Corporate Partner Member',
            'entity_fr' => "l'institution", 'entity_en' => 'the institution',
            'registration_fr' => 'RCCM', 'registration_en' => 'Trade Register No.',
        ],
        'honorary' => [
            'layout' => 'classic', 'code' => 'MHS', 'accent' => '#003726', 'plate' => true,
            'title_fr' => 'Membre Honoraire / Spécial', 'title_en' => 'Honorary / Special Member',
            'entity_fr' => "l'entité", 'entity_en' => 'the entity',
            'registration_fr' => "N° d'Enregistrement", 'registration_en' => 'Registration No.',
        ],
    ],

    // Membership card (CR80) settings. Site settings hold no postal address, so the
    // card's contact footer reads it from here.
    'card' => [
        'address' => env('CARD_CONTACT_ADDRESS', 'Bonanjo, Douala, Cameroun'),
    ],
];

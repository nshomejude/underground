<?php

declare(strict_types=1);

/*
|--------------------------------------------------------------------------
| Companies context (member company registry)
|--------------------------------------------------------------------------
*/

return [
    // Cameroon's ten administrative regions: slug => display name.
    'regions' => [
        'adamawa' => 'Adamawa',
        'centre' => 'Centre',
        'east' => 'East',
        'far-north' => 'Far North',
        'littoral' => 'Littoral',
        'north' => 'North',
        'northwest' => 'Northwest',
        'south' => 'South',
        'southwest' => 'Southwest',
        'west' => 'West',
    ],

    // OHADA legal forms commonly used in Cameroon.
    'legal_forms' => [
        'sa' => 'Société Anonyme (SA)',
        'sarl' => 'Société à Responsabilité Limitée (SARL)',
        'sas' => 'Société par Actions Simplifiée (SAS)',
        'snc' => 'Société en Nom Collectif (SNC)',
        'gie' => "Groupement d'Intérêt Économique (GIE)",
        'ets' => 'Établissement / sole proprietorship',
        'coop' => 'Cooperative',
        'other' => 'Other',
    ],

    'size_bands' => [
        'micro' => 'Micro (1-5)',
        'small' => 'Small (6-20)',
        'medium' => 'Medium (21-100)',
        'large' => 'Large (101-500)',
        'enterprise' => 'Enterprise (500+)',
    ],

    'document_types' => [
        'rccm' => 'RCCM extract',
        'niu' => 'NIU certificate',
        'statutes' => 'Statutes',
        'tax_clearance' => 'Tax clearance (ANR)',
        'cnps' => 'CNPS certificate',
        'other' => 'Other',
    ],

    // Private disk for company documents (defaults to the verification documents disk).
    'documents_disk' => env('COMPANIES_DOCUMENTS_DISK', env('DOCUMENTS_DISK', 'local')),
    'documents_path' => 'companies',
    'documents_max_kb' => (int) env('COMPANIES_DOCUMENTS_MAX_KB', 10240),

    // Public disk for logos.
    'logos_disk' => env('COMPANIES_LOGOS_DISK', 'public'),
];

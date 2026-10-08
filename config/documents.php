<?php

declare(strict_types=1);

/*
|--------------------------------------------------------------------------
| Official stationery (letterhead, emails, printables)
|--------------------------------------------------------------------------
| Identity block printed in letter/email/document footers. Values come from
| the environment so the real office details are set at deployment.
*/

return [
    'legal_name' => env('DOCUMENTS_LEGAL_NAME', 'Fédération Camerounaise des Petites et Moyennes Entreprises'),
    'short_name' => 'FECAPME',
    'address' => env('DOCUMENTS_ADDRESS', 'Yaoundé, Cameroun'),
    'email' => env('DOCUMENTS_EMAIL', 'info@fecapme.example'),
    'phone' => env('DOCUMENTS_PHONE'),
    'website' => env('DOCUMENTS_WEBSITE', 'fecapme.example'),
];

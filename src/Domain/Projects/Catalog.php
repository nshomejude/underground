<?php

declare(strict_types=1);

namespace Domain\Projects;

/** Closed vocabularies of the Projects context. */
final class Catalog
{
    public const BENEFICIARY_CATEGORIES = [
        'smes' => 'SMEs supported',
        'jobs' => 'Jobs created',
        'women_led' => 'Women-led businesses',
        'youth_led' => 'Youth-led businesses',
        'region' => 'Region',
    ];

    public const EXPENSE_CATEGORIES = [
        'equipment' => 'Equipment',
        'training' => 'Training',
        'personnel' => 'Personnel',
        'travel' => 'Travel & logistics',
        'grants' => 'Grants to beneficiaries',
        'services' => 'Professional services',
        'communication' => 'Communication',
        'administration' => 'Administration',
        'other' => 'Other',
    ];

    public const CONTRIBUTION_SOURCES = ['online', 'manual', 'grant'];
}

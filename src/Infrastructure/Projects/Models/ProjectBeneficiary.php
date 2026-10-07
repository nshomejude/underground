<?php

declare(strict_types=1);

namespace Infrastructure\Projects\Models;

use Illuminate\Database\Eloquent\Model;

final class ProjectBeneficiary extends Model
{
    protected $table = 'project_beneficiaries';

    protected $guarded = [];

    protected function casts(): array
    {
        return ['consent_public' => 'boolean', 'company_id' => 'integer'];
    }
}

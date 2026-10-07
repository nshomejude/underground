<?php

declare(strict_types=1);

namespace Infrastructure\Projects\Models;

use Illuminate\Database\Eloquent\Model;

final class ProjectBeneficiaryReport extends Model
{
    protected $table = 'project_beneficiary_reports';

    protected $guarded = [];

    protected function casts(): array
    {
        return ['planned' => 'integer', 'actual' => 'integer'];
    }
}

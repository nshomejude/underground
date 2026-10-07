<?php

declare(strict_types=1);

namespace Application\Projects\Queries;

use Illuminate\Support\Facades\DB;

final class ProjectHasFinancialRecordsHandler
{
    public function __invoke(ProjectHasFinancialRecords $query): bool
    {
        $id = DB::table('projects')->where('slug', $query->slug)->value('id');
        if ($id === null) {
            return false;
        }

        return DB::table('project_contributions')->where('project_id', $id)->exists()
            || DB::table('project_expenses')->where('project_id', $id)->exists();
    }
}

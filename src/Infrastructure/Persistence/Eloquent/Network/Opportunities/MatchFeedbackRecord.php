<?php

declare(strict_types=1);

namespace Infrastructure\Persistence\Eloquent\Network\Opportunities;

use Illuminate\Database\Eloquent\Model;

final class MatchFeedbackRecord extends Model
{
    protected $table = 'match_feedback';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['useful' => 'boolean', 'reasons' => 'array', 'score' => 'integer'];
    }
}

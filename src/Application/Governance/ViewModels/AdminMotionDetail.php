<?php

declare(strict_types=1);

namespace Application\Governance\ViewModels;

use App\Models\Motion;
use App\Models\MotionEvent;
use App\Models\Vote;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;

/** The staff view of a motion: result, audit trail and (non-anonymous only) who voted what. */
final readonly class AdminMotionDetail
{
    /**
     * @param  array<string, mixed>|null  $tally
     * @param  Collection<int, MotionEvent>  $events
     * @param  LengthAwarePaginator<int, Vote>  $voters
     */
    public function __construct(
        public Motion $motion,
        public ?array $tally,
        public Collection $events,
        public LengthAwarePaginator $voters,
        public string $rules,
        public bool $canCancel,
        public bool $canClose,
    ) {}

    /** @return array<string, mixed> */
    public function toViewData(): array
    {
        return [
            'motion' => $this->motion,
            'tally' => $this->tally,
            'events' => $this->events,
            'voters' => $this->voters,
            'rules' => $this->rules,
            'canCancel' => $this->canCancel,
            'canClose' => $this->canClose,
        ];
    }
}

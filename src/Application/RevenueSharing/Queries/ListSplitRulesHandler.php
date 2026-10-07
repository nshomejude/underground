<?php

declare(strict_types=1);

namespace Application\RevenueSharing\Queries;

use Application\RevenueSharing\Services\RevenueShareAccess;
use Application\RevenueSharing\Services\SplitRules;
use DateTimeImmutable;

final class ListSplitRulesHandler
{
    public function __construct(private readonly RevenueShareAccess $access, private readonly SplitRules $rules) {}

    /** @return array{beneficiaries: list<array<string, mixed>>, rules: list<array<string, mixed>>} */
    public function __invoke(ListSplitRules $query): array
    {
        $this->access->viewer($query->actorId);
        $today = new DateTimeImmutable(now()->format('Y-m-d'));
        $rules = [];

        foreach ($this->rules->all() as $rule) {
            $current = $this->rules->effective($rule['purpose'], $today);
            $rules[] = $rule + [
                'status' => $rule['effective_from'] > $today->format('Y-m-d') ? 'scheduled' : (($current['id'] ?? null) === $rule['id'] ? 'current' : 'superseded'),
            ];
        }

        return ['beneficiaries' => $this->rules->beneficiaries(), 'rules' => $rules];
    }
}

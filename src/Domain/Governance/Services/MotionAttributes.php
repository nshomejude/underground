<?php

declare(strict_types=1);

namespace Domain\Governance\Services;

/** Normalises the editable fields of a motion into the stored attributes. */
final class MotionAttributes
{
    public const DEFAULT_CHOICES = ['For', 'Against', 'Abstain'];

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public static function from(array $data): array
    {
        $kind = (string) $data['kind'];

        return [
            'title' => $data['title'],
            'summary' => $data['summary'] ?? null,
            'body' => $data['body'] ?? null,
            'kind' => $kind,
            'min_tier_rank' => (int) $data['min_tier_rank'],
            'choices' => $kind === 'decision' ? self::DEFAULT_CHOICES : array_values($data['choices']),
            'quorum' => (int) $data['quorum'],
            'pass_threshold' => $kind === 'decision' ? (float) ($data['pass_threshold'] ?? 50) : 50,
            'anonymous' => (bool) ($data['anonymous'] ?? false),
            'allow_change' => (bool) ($data['allow_change'] ?? true),
            'weighted' => (bool) ($data['weighted'] ?? false),
            'show_results' => $data['show_results'] ?? 'after_close',
            'opens_at' => $data['opens_at'] ?? null,
            'closes_at' => $data['closes_at'],
        ];
    }
}

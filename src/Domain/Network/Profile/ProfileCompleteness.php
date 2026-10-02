<?php

declare(strict_types=1);

namespace Domain\Network\Profile;

/** The weighted checklist behind a member profile's completeness score. */
final class ProfileCompleteness
{
    public const COMPLETE_THRESHOLD = 80;

    /**
     * The checklist behind the score: key, label, weight, done, and the
     * form section (anchor) where it is fixed.
     *
     * @param  array<string, mixed>  $p  profile attributes (casts applied)
     * @return list<array{key: string, label: string, weight: int, done: bool, section: string}>
     */
    public static function checklist(array $p): array
    {
        $filled = static fn (mixed $v): bool => is_string($v) ? trim($v) !== '' : ! empty($v);
        $rows = static fn (mixed $v): int => is_array($v) ? count($v) : 0;
        $get = static fn (string $key): mixed => $p[$key] ?? null;

        return [
            ['key' => 'display_name', 'label' => 'Add your display name', 'weight' => 5, 'done' => $filled($get('display_name')), 'section' => 'identity'],
            ['key' => 'headline', 'label' => 'Write a one-line headline', 'weight' => 6, 'done' => $filled($get('headline')), 'section' => 'identity'],
            ['key' => 'bio', 'label' => 'Write a bio of at least 120 characters', 'weight' => 10, 'done' => mb_strlen(trim((string) $get('bio'))) >= 120, 'section' => 'about'],
            ['key' => 'location', 'label' => 'Add your city and country', 'weight' => 6, 'done' => $filled($get('city')) && $filled($get('country')), 'section' => 'location'],
            ['key' => 'avatar', 'label' => 'Upload a profile photo', 'weight' => 5, 'done' => $filled($get('avatar_path')), 'section' => 'identity'],
            ['key' => 'organisation_name', 'label' => 'Name your organisation', 'weight' => 8, 'done' => $filled($get('organisation_name')), 'section' => 'organisation'],
            ['key' => 'organisation_role', 'label' => 'State your role there', 'weight' => 4, 'done' => $filled($get('organisation_role')), 'section' => 'organisation'],
            ['key' => 'sectors', 'label' => 'Pick at least one sector', 'weight' => 8, 'done' => $rows($get('sectors')) >= 1, 'section' => 'focus'],
            ['key' => 'supply_chain_roles', 'label' => 'Pick your supply-chain role', 'weight' => 7, 'done' => $rows($get('supply_chain_roles')) >= 1, 'section' => 'focus'],
            ['key' => 'services', 'label' => 'List at least one service', 'weight' => 9, 'done' => $rows($get('services')) >= 1, 'section' => 'services'],
            ['key' => 'portfolio', 'label' => 'Add a portfolio item', 'weight' => 8, 'done' => $rows($get('portfolio')) >= 1, 'section' => 'portfolio'],
            ['key' => 'languages', 'label' => 'Add the languages you work in', 'weight' => 4, 'done' => $rows($get('languages')) >= 1, 'section' => 'location'],
            ['key' => 'seeking_kinds', 'label' => 'Say what kind of partners you seek', 'weight' => 4, 'done' => $rows($get('seeking_kinds')) >= 1, 'section' => 'seeking'],
            ['key' => 'seeking_summary', 'label' => 'Describe what you are looking for', 'weight' => 4, 'done' => $filled($get('seeking_summary')), 'section' => 'seeking'],
            ['key' => 'offering_summary', 'label' => 'Describe what you offer', 'weight' => 6, 'done' => $filled($get('offering_summary')), 'section' => 'seeking'],
            ['key' => 'links', 'label' => 'Add a website or LinkedIn link', 'weight' => 6, 'done' => $filled($get('website')) || $filled($get('linkedin_url')), 'section' => 'links'],
        ];
    }

    /**
     * 0..100, weighted.
     *
     * @param  array<string, mixed>  $profile
     */
    public static function score(array $profile): int
    {
        $score = 0;

        foreach (self::checklist($profile) as $item) {
            if ($item['done']) {
                $score += $item['weight'];
            }
        }

        return min(100, $score);
    }
}

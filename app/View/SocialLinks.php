<?php

declare(strict_types=1);

namespace App\View;

/**
 * Maps the site settings' social links ({label, url}) onto shell icons.
 */
final class SocialLinks
{
    private const ICONS = [
        'linkedin' => 'linkedin',
        'facebook' => 'facebook',
        'youtube' => 'youtube',
        'instagram' => 'instagram',
        'twitter' => 'twitter',
        'x.com' => 'twitter',
    ];

    /**
     * @param  list<array{label?:string, url?:string}>  $links
     * @return list<array{label:string, url:string, icon:string}>
     */
    public static function from(array $links): array
    {
        $out = [];

        foreach ($links as $link) {
            $url = (string) ($link['url'] ?? '');
            $label = (string) ($link['label'] ?? '');

            if ($url === '') {
                continue;
            }

            $haystack = strtolower($label.' '.$url);
            $icon = 'external-link';

            foreach (self::ICONS as $needle => $name) {
                if (str_contains($haystack, $needle)) {
                    $icon = $name;
                    break;
                }
            }

            $out[] = ['label' => $label !== '' ? $label : $url, 'url' => $url, 'icon' => $icon];
        }

        return $out;
    }
}

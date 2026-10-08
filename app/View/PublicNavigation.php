<?php

declare(strict_types=1);

namespace App\View;

use Illuminate\Support\Facades\Route;

/**
 * Single source of truth for the public shell's navigation (top bar, primary
 * nav + mega menus, mobile drawer, footer). Every link resolves to an existing
 * named route; links whose route isn't registered are dropped, so the menu
 * never renders a dead href.
 */
final class PublicNavigation
{
    /**
     * Primary navigation. Each item: key, label, icon, href (direct link) and
     * optional mega-menu columns: list of {title, icon, links: list of {label, icon, href}}
     * plus an optional `feature` card {image, title, caption, href}.
     *
     * @return list<array<string, mixed>>
     */
    public static function primary(): array
    {
        $items = [
            ['key' => 'home', 'icon' => 'home', 'route' => 'home'],
            ['key' => 'about', 'icon' => 'users', 'route' => 'about', 'columns' => [
                ['key' => 'about_fecapme', 'links' => [
                    ['who', 'users', 'about'],
                    ['impact', 'chart-column', 'projects'],
                    ['portfolio', 'briefcase', 'portfolio'],
                    ['partners', 'handshake', 'partners'],
                    ['collaboration', 'network', 'collaboration'],
                ]],
                ['key' => 'governance', 'links' => [
                    ['executive', 'landmark', 'team'],
                    ['transparency', 'scale', 'transparency'],
                    ['petitions', 'file-signature', 'petitions.index'],
                    ['proposals', 'file-text', 'proposals.index'],
                ]],
                ['key' => 'territory', 'map' => true, 'links' => [
                    ['regions', 'map-pin', 'global-reach'],
                    ['contact_regional', 'phone', 'contact'],
                ], 'feature' => ['image' => 'images/fx/shell/monument-reunification.webp', 'title' => 'feature_monument', 'caption' => 'feature_yaounde', 'route' => 'global-reach']],
                ['key' => 'documents', 'links' => [
                    ['reports', 'file-text', 'transparency'],
                    ['terms', 'file-text', 'terms'],
                    ['privacy', 'file-text', 'privacy'],
                ]],
            ]],
            ['key' => 'membership', 'icon' => 'clipboard-list', 'route' => 'adhesion.index', 'columns' => [
                ['key' => 'join', 'links' => [
                    ['why_join', 'badge-check', 'adhesion.index'],
                    ['benefits_link', 'gift', 'adhesion.benefits'],
                    ['categories_link', 'clipboard-list', 'membership.index'],
                    ['cards', 'id-card', 'membership.cards'],
                    ['track', 'search', 'membership.track'],
                    ['register', 'user-plus', 'register'],
                ]],
                ['key' => 'member_benefits', 'links' => [
                    ['benefits', 'gift', 'benefits.index'],
                    ['plans', 'layers', 'plans.index'],
                    ['dues', 'credit-card', 'account.dues.index'],
                ]],
            ]],
            ['key' => 'directory', 'icon' => 'building-2', 'route' => 'network.index', 'columns' => [
                ['key' => 'directory_col', 'links' => [
                    ['companies', 'building-2', 'network.index'],
                    ['sectors', 'factory', 'sectors.index'],
                    ['matches', 'handshake', 'network.matches'],
                    ['opportunities', 'trending-up', 'opportunities.index'],
                ]],
            ]],
            ['key' => 'programmes', 'icon' => 'settings', 'route' => 'capabilities.index', 'columns' => [
                ['key' => 'our_programmes', 'links' => [
                    ['capabilities', 'target', 'capabilities.index'],
                    ['engagement', 'compass', 'engagement-models.index'],
                    ['projects', 'chart-column', 'projects'],
                    ['investments', 'trending-up', 'investments.index'],
                ]],
                ['key' => 'our_services', 'links' => [
                    ['support', 'message-square', 'inquiries.create'],
                    ['benefits', 'gift', 'benefits.index'],
                    ['events', 'calendar', 'events'],
                    ['opportunities', 'briefcase', 'opportunities.index'],
                ]],
                ['key' => 'feature', 'links' => [], 'feature' => ['image' => 'images/fx/shell/pagode-douala.webp', 'title' => 'feature_pagode', 'caption' => 'feature_douala', 'route' => 'projects']],
            ]],
            ['key' => 'digital', 'icon' => 'monitor', 'route' => 'account.show', 'columns' => [
                ['key' => 'digital_col', 'links' => [
                    ['member_area', 'user', 'account.show'],
                    ['messages', 'message-square', 'messages.index'],
                    ['votes', 'vote', 'votes.index'],
                    ['developers', 'code', 'developers'],
                ]],
            ]],
            ['key' => 'news', 'icon' => 'newspaper', 'route' => 'insights.index', 'columns' => [
                ['key' => 'news_col', 'links' => [
                    ['insights', 'newspaper', 'insights.index'],
                    ['events', 'calendar', 'events'],
                    ['global_reach', 'globe', 'global-reach'],
                    ['careers', 'briefcase', 'careers'],
                ]],
            ]],
            ['key' => 'leadership', 'icon' => 'users-round', 'route' => 'team', 'columns' => [
                ['key' => 'leadership_col', 'links' => [
                    ['executive', 'landmark', 'team'],
                    ['partners', 'handshake', 'partners'],
                    ['collaboration', 'network', 'collaboration'],
                ]],
            ]],
            ['key' => 'contact', 'icon' => 'mail', 'route' => 'contact'],
        ];

        $out = [];

        foreach ($items as $item) {
            $href = self::url($item['route']);

            if ($href === null) {
                continue;
            }

            $columns = [];

            foreach ($item['columns'] ?? [] as $column) {
                $links = [];

                foreach ($column['links'] as [$key, $icon, $route]) {
                    if (($url = self::url($route)) !== null) {
                        $links[] = ['label' => __('shell.links.'.$key), 'icon' => $icon, 'href' => $url];
                    }
                }

                $feature = null;

                if (isset($column['feature']) && ($url = self::url($column['feature']['route'])) !== null) {
                    $feature = [
                        'image' => asset($column['feature']['image']),
                        'title' => __('shell.'.$column['feature']['title']),
                        'caption' => __('shell.'.$column['feature']['caption']),
                        'href' => $url,
                    ];
                }

                if ($links !== [] || $feature !== null) {
                    $columns[] = [
                        'title' => $column['key'] === 'feature' ? null : __('shell.columns.'.$column['key']),
                        'map' => $column['map'] ?? false,
                        'links' => $links,
                        'feature' => $feature,
                    ];
                }
            }

            $out[] = [
                'key' => $item['key'],
                'label' => __('shell.nav.'.$item['key']),
                'icon' => $item['icon'],
                'href' => $href,
                'columns' => $columns,
                'active' => self::isActive($href, $columns),
            ];
        }

        return $out;
    }

    /**
     * Utility-bar links (top strip on desktop, footer of the mobile drawer).
     *
     * @return list<array{label:string, icon:string, href:string}>
     */
    public static function utility(): array
    {
        $links = [
            ['member_area', 'user', auth()->check() ? 'account.show' : 'login'],
            ['digital_portal', 'monitor', 'developers'],
            ['careers', 'briefcase', 'careers'],
        ];

        $out = [];

        foreach ($links as [$key, $icon, $route]) {
            if (($url = self::url($route)) !== null) {
                $out[] = ['label' => __('shell.utility.'.$key), 'icon' => $icon, 'href' => $url];
            }
        }

        if (($url = self::url('membership.index')) !== null) {
            $out[] = ['label' => __('shell.utility.faq'), 'icon' => 'circle-help', 'href' => $url.'#faq'];
        }

        return $out;
    }

    public static function url(string $route): ?string
    {
        return Route::has($route) ? route($route) : null;
    }

    /**
     * @param  list<array<string, mixed>>  $columns
     */
    private static function isActive(string $href, array $columns): bool
    {
        $current = rtrim(url()->current(), '/');

        if ($href === url('/')) {
            return $current === rtrim(url('/'), '/');
        }

        if (rtrim($href, '/') === $current) {
            return true;
        }

        foreach ($columns as $column) {
            foreach ($column['links'] as $link) {
                if (rtrim($link['href'], '/') === $current) {
                    return true;
                }
            }
        }

        return false;
    }
}

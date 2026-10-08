<?php

declare(strict_types=1);

namespace Shared\Navigation;

use App\Http\Middleware\EnsureApprovedMember;
use App\Models\User;
use App\Services\MemberAccess;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Route;
use Shared\Support\RequestMemo;

/**
 * Builds a grouped navigation menu from config items, keeping only items whose
 * route is registered and whose optional gate the user passes.
 *
 * Item keys: label, route, group, icon?, gate?, pattern? (string or list; a
 * leading "!" excludes). The default pattern is the route name's prefix + ".*".
 */
final class NavMenu
{
    /**
     * @param  list<array<string, mixed>>  $items
     * @param  list<string>  $groupOrder
     * @return array<string, list<array{label: string, route: string, href: string, icon: string, active: bool}>>
     */
    public static function build(array $items, ?Authenticatable $user, array $groupOrder = []): array
    {
        $groups = array_fill_keys($groupOrder, []);
        $seen = [];

        foreach ($items as $item) {
            $route = (string) ($item['route'] ?? '');
            if ($route === '' || isset($seen[$route]) || ! Route::has($route)) {
                continue;
            }
            if (! self::routeAllows($route, $user)
                || (isset($item['gate']) && ($user === null || ! Gate::forUser($user)->allows($item['gate'])))) {
                continue;
            }
            $seen[$route] = true;
            $group = (string) ($item['group'] ?? 'More');
            $groups[$group][] = [
                'label' => (string) $item['label'],
                'route' => $route,
                'href' => route($route),
                'icon' => (string) ($item['icon'] ?? 'check-circle'),
                'active' => self::isActive($route, $item['pattern'] ?? null),
            ];
        }

        return array_filter($groups);
    }

    /**
     * Whether the route exists and its `can:` and approved-member middleware
     * would let this user through, so menus never link to a page that bounces.
     */
    public static function routeAllows(string $name, ?Authenticatable $user): bool
    {
        $route = Route::getRoutes()->getByName($name);
        if ($route === null) {
            return false;
        }

        foreach ($route->gatherMiddleware() as $middleware) {
            if (! is_string($middleware)) {
                continue;
            }
            if (str_starts_with($middleware, 'can:')) {
                $ability = explode(',', substr($middleware, 4))[0];
                if ($user === null || ! Gate::forUser($user)->allows($ability)) {
                    return false;
                }
            }
            if (($middleware === 'member.approved' || $middleware === EnsureApprovedMember::class)
                && ! ($user instanceof User && RequestMemo::remember(
                    'nav.network:'.$user->id,
                    fn (): bool => app(MemberAccess::class)->canUseNetwork($user),
                ))) {
                return false;
            }
        }

        return true;
    }

    /** @param  string|list<string>|null  $pattern */
    public static function isActive(string $route, string|array|null $pattern): bool
    {
        $patterns = (array) ($pattern ?? self::defaultPattern($route));
        $include = array_values(array_filter($patterns, fn (string $p) => ! str_starts_with($p, '!')));
        $exclude = array_map(fn (string $p) => substr($p, 1), array_values(array_filter($patterns, fn (string $p) => str_starts_with($p, '!'))));

        $request = request();

        return $request->routeIs(...$include) && ($exclude === [] || ! $request->routeIs(...$exclude));
    }

    private static function defaultPattern(string $route): string
    {
        $pos = strrpos($route, '.');

        return $pos === false ? $route : substr($route, 0, $pos).'.*';
    }
}

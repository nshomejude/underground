<?php

declare(strict_types=1);

namespace Tests\Feature\Navigation;

use Illuminate\Support\Facades\Route;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use Tests\TestCase;

/** Every route('name') written in a Blade view, and every admin nav entry, points at a registered route. */
final class RouteReferencesTest extends TestCase
{
    public function test_every_route_name_used_in_views_exists(): void
    {
        $missing = [];
        $files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator(resource_path('views')));
        foreach ($files as $file) {
            if (! $file->isFile() || ! str_ends_with($file->getFilename(), '.blade.php')) {
                continue;
            }
            $source = (string) file_get_contents($file->getPathname());
            preg_match_all("/(?<![\w>:])route\(\s*'([A-Za-z0-9_.-]+)'/", $source, $m);
            foreach (array_unique($m[1]) as $name) {
                // Prefixes completed at runtime ('x.'.$kind) and names guarded by Route::has() are fine.
                if (str_ends_with($name, '.')) {
                    continue;
                }
                if (! Route::has($name) && ! str_contains($source, "Route::has('{$name}')")) {
                    $missing[] = str_replace(resource_path('views').DIRECTORY_SEPARATOR, '', $file->getPathname()).': '.$name;
                }
            }
        }

        $this->assertSame([], $missing, "Unknown route names:\n".implode("\n", $missing));
    }

    public function test_every_admin_nav_entry_names_a_registered_route(): void
    {
        $unknown = array_values(array_filter(
            array_column((array) config('admin.nav'), 'route'),
            fn (string $name) => ! Route::has($name),
        ));

        $this->assertSame([], $unknown);
    }
}

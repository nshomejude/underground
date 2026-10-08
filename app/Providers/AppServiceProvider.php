<?php

namespace App\Providers;

use App\Models\User;
use App\Services\Admin\AdminOverview;
use App\Services\Portal\PortalContext;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->scoped(PortalContext::class);
        $this->app->scoped(AdminOverview::class);
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        // Locale-aware formatting helpers (fr-CM default), see App\Support\Format.
        Blade::directive('date', fn (string $e): string => "<?php echo e(\\App\\Support\\Format::date({$e})); ?>");
        Blade::directive('number', fn (string $e): string => "<?php echo e(\\App\\Support\\Format::number({$e})); ?>");
        // Photo slot URL from the media library (admin replacement, else the interim file).
        Blade::directive('mediaurl', fn (string $e): string => "<?php echo e(app(\\App\\Support\\MediaLibrary::class)->url({$e})); ?>");
        Blade::directive('money', fn (string $e): string => "<?php echo e(\\App\\Support\\Format::money({$e})); ?>");

        // Backs the `admin` route middleware alias (see bootstrap/app.php):
        // logged-in staff with is_admin=true may pass, everyone else is
        // refused. Guests never reach the Gate check at all — the `auth`
        // middleware, applied alongside `admin` on every /admin route,
        // redirects them to /login first.
        Gate::define('admin', fn (User $user): bool => (bool) $user->is_admin);

        // Outside production a column missing from $fillable fails loudly
        // instead of being silently dropped.
        Model::preventSilentlyDiscardingAttributes(! $this->app->isProduction());

        self::assertSafeProductionConfig(
            $this->app->isProduction(),
            (bool) config('app.debug'),
            config('session.secure'),
        );
    }

    /**
     * Refuse to boot a production app that leaks stack traces or sends the
     * session cookie over plain HTTP.
     */
    public static function assertSafeProductionConfig(bool $production, bool $debug, ?bool $secureCookie): void
    {
        if ($production && ($debug || $secureCookie !== true)) {
            throw new \RuntimeException('Unsafe production config: APP_DEBUG must be false and SESSION_SECURE_COOKIE true.');
        }
    }
}

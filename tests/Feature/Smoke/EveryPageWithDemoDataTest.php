<?php

declare(strict_types=1);

namespace Tests\Feature\Smoke;

use App\Models\User;
use Application\Accounting\Services\LedgerReports;
use Database\Seeders\DemoDataSeeder;
use Illuminate\Contracts\Debug\ExceptionHandler;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Route as RoutingRoute;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Shared\Navigation\NavMenu;
use Tests\TestCase;

/**
 * With realistic demo data in every module, opens every GET web page with real ids as guest,
 * the demo company owner and a finance admin with 2FA. Pages may answer 200, a redirect, 403
 * or 404, never a server error; every admin nav link renders 200 for the finance admin.
 */
final class EveryPageWithDemoDataTest extends TestCase
{
    use RefreshDatabase;

    private ExceptionHandler $handler;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoDataSeeder::class);
        $this->handler = $this->app->make(ExceptionHandler::class);
    }

    private function financeAdmin(): User
    {
        $admin = User::query()->where('email', 'admin@underground.example')->firstOrFail();
        $admin->forceFill(['is_finance' => true, 'two_factor_secret' => 'secret', 'two_factor_confirmed_at' => now()])->save();

        return $admin->fresh();
    }

    public function test_every_admin_nav_link_renders_for_a_finance_admin(): void
    {
        $admin = $this->financeAdmin();
        $this->actingAs($admin);
        $this->get(route('admin.index'))->assertOk();

        $groups = NavMenu::build((array) config('admin.nav'), $admin, (array) config('admin.groups'));
        $this->assertNotEmpty($groups);
        $failed = [];
        foreach ($groups as $items) {
            foreach ($items as $item) {
                $status = $this->get($item['href'])->baseResponse->getStatusCode();
                if ($status !== 200) {
                    $failed[] = "{$item['label']} {$item['href']} {$status}";
                }
            }
        }

        $this->assertSame([], $failed, implode("\n", $failed));
    }

    public function test_no_page_returns_a_server_error_with_demo_data(): void
    {
        $owner = User::query()->where('email', DemoDataSeeder::OWNER_EMAIL)->firstOrFail();
        $admin = $this->financeAdmin();
        $allowed = [200, 201, 204, 301, 302, 303, 307, 308, 401, 403, 404, 405, 409, 410, 419, 422, 429];

        $bad = [];
        $this->withoutExceptionHandling();
        foreach (['guest' => null, 'owner' => $owner, 'admin' => $admin] as $who => $actor) {
            $actor ? $this->actingAs($actor) : auth()->logout();

            foreach (Route::getRoutes() as $route) {
                if (! in_array('GET', $route->methods(), true)
                    || preg_match('#^(_|storage|up$|sanctum|api/|build|admin/horizon|webhooks|email/verify|reset-password)#', $route->uri())) {
                    continue;
                }
                foreach ($this->urlsFor($route) as $url) {
                    try {
                        $status = $this->get($url)->baseResponse->getStatusCode();
                    } catch (\Throwable $e) {
                        $status = $this->renderedStatus($e);
                        if ($status >= 500) {
                            $bad[] = "{$who} {$url} ".$e::class.': '.substr($e->getMessage(), 0, 180);

                            continue;
                        }
                    }
                    if (! in_array($status, $allowed, true)) {
                        $bad[] = "{$who} {$url} {$status}";
                    }
                }
            }
        }

        $this->assertSame([], $bad, implode("\n", $bad));
    }

    /** @return list<string> */
    private function urlsFor(RoutingRoute $route): array
    {
        $uri = $route->uri();
        if (! str_contains($uri, '{')) {
            return ['/'.ltrim($uri, '/')];
        }

        // Constrained catch-alls are expanded to every allowed value.
        $variants = [[]];
        if (str_contains($uri, '{resource}') && str_starts_with($uri, 'admin/finance')) {
            $variants = array_map(fn ($r) => ['resource' => $r], ['entries', 'accounts', 'documents', 'statement-lines', 'budgets', 'periods', 'audit']);
        } elseif (str_contains($uri, '{report}') && str_starts_with($uri, 'admin/finance')) {
            $variants = array_map(fn ($r) => ['report' => $r], array_keys(LedgerReports::REPORTS));
        }

        $urls = [];
        foreach ($variants as $fixed) {
            $urls[] = '/'.ltrim((string) preg_replace_callback('#\{(\w+)\??\}#', fn ($m) => rawurlencode((string) ($fixed[$m[1]] ?? $this->valueFor($uri, $m[1]))), $uri), '/');
        }

        return $urls;
    }

    private function valueFor(string $uri, string $param): string
    {
        $first = fn (string $table, string $column = 'id') => (string) (DB::table($table)->orderBy('id')->value($column) ?? 1);

        return match (true) {
            $param === 'opportunity' => $first('investment_opportunities'),
            str_starts_with($uri, 'account/opportunities') => $first('opportunities'),
            $param === 'benefit' => $first('benefits'),
            $param === 'partner' && str_contains($uri, 'benefit-partners') => $first('benefit_partners'),
            $param === 'company' && str_starts_with($uri, 'companies') => $first('companies', 'slug'),
            $param === 'company' => $first('companies'),
            $param === 'intent' => $first('payment_intents'),
            $param === 'printRequest' => $first('print_requests'),
            $param === 'proposal' => $first('proposals'),
            $param === 'expense' => $first('project_expenses'),
            $param === 'beneficiary' => 'opesware',
            $param === 'plan' => $first('membership_plans'),
            $param === 'motion' => $first('motions'),
            $param === 'project' && str_starts_with($uri, 'admin/projects') => $first('projects', 'slug'),
            $param === 'id' && str_contains($uri, 'revenue-share/settlements') => $first('revenue_settlements'),
            $param === 'id' && str_starts_with($uri, 'admin/finance/entries') => $first('ledger_entries'),
            $param === 'id' && str_starts_with($uri, 'admin/finance/documents') => $first('ledger_documents'),
            $param === 'id' && str_starts_with($uri, 'admin/petitions') => $first('petitions'),
            $param === 'slug' && str_starts_with($uri, 'petitions') => $first('petitions', 'slug'),
            $param === 'slug' && str_starts_with($uri, 'projects') => $first('projects', 'slug'),
            $param === 'slug' && str_starts_with($uri, 'benefits') => $first('benefits', 'slug'),
            $param === 'slug' && str_starts_with($uri, 'network') => $first('member_profiles', 'slug'),
            $param === 'slug' => $first('sectors', 'slug'),
            $param === 'year' => (string) (DB::table('company_financial_reports')->orderBy('id')->value('fiscal_year') ?? 2025),
            $param === 'section' => 'membership',
            $param === 'token' => (string) (DB::table('petition_certificates')->value('verify_token') ?? 'x'),
            default => '1',
        };
    }

    private function renderedStatus(\Throwable $e): int
    {
        try {
            return $this->handler->render(request(), $e)->getStatusCode();
        } catch (\Throwable) {
            return 500;
        }
    }
}

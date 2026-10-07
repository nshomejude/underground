<?php

declare(strict_types=1);

namespace Tests\Feature\Smoke;

use App\Models\CompanyVerification;
use App\Models\Connection;
use App\Models\IdentityVerification;
use App\Models\MemberProfile;
use App\Models\Motion;
use App\Models\PlanChangeRequest;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Database\Seeders\MembershipPlanSeeder;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Contracts\Debug\ExceptionHandler;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Illuminate\Validation\ValidationException;
use Infrastructure\ApiProduct\Models\WebhookEndpoint;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Tests\Feature\Messaging\MessagingTestCase;

/** Opens every GET page as guest, verified member and admin; none may fail with a server error. */
final class EveryPageTest extends MessagingTestCase
{
    use RefreshDatabase;

    private ExceptionHandler $realHandler;

    public function test_no_page_returns_a_server_error(): void
    {
        $this->seed(MembershipPlanSeeder::class);
        $this->seed(DatabaseSeeder::class);
        $a = $this->member('Alice Adeyemi');
        $b = $this->member('Bruno Bello', 'principal-circle');
        $admin = User::factory()->create(['is_admin' => true]);
        foreach ([$a, $b] as $u) {
            $u->forceFill(['email_verified_at' => now()])->save();
            MemberProfile::factory()->complete()->create(['user_id' => $u->id]);
            IdentityVerification::factory()->approved()->create(['user_id' => $u->id]);
        }
        CompanyVerification::factory()->inReview()->create(['user_id' => $a->id]);
        $conn = Connection::factory()->between($a, $b)->accepted()->create();
        $conv = $this->ensureConversation($conn);
        $motion = Motion::factory()->create();
        $req = PlanChangeRequest::factory()->create(['user_id' => $a->id]);
        $webhook = WebhookEndpoint::query()->create([
            'user_id' => $a->id, 'url' => 'https://hooks.example.com/in', 'secret' => 'whsec_smoke', 'events' => ['verification.identity.verified.v1'], 'active' => true,
        ]);
        $idv = IdentityVerification::query()->first();
        $cv = CompanyVerification::query()->first();

        $values = [
            'slug' => $b->profile->slug, 'connection' => $conn->id, 'conversation' => $conv->id, 'motion' => $motion->id,
            'planChangeRequest' => $req->id, 'identityVerification' => $idv->id, 'companyVerification' => $cv->id,
            'verification' => $idv->id, 'endpoint' => $webhook->id, 'user' => $a->id, 'plan' => $req->to_plan_id, 'membershipPlan' => $req->to_plan_id,
        ];

        $bad = [];
        $this->realHandler = $this->app->make(ExceptionHandler::class);
        $this->withoutExceptionHandling();
        foreach ([null, $a, $admin] as $actor) {
            if ($actor) {
                $this->actingAs($actor);
            } else {
                auth()->logout();
            }
            foreach (Route::getRoutes() as $route) {
                if (! in_array('GET', $route->methods(), true)) {
                    continue;
                }
                $uri = $route->uri();
                if (preg_match('#^(admin/(applications|inquiries)/{|_|storage|up$|sanctum|api/|build)#', $uri)) {
                    continue;
                }
                $url = preg_replace_callback('#\{(\w+)\??\}#', fn ($m) => (string) ($values[$m[1]] ?? 1), $uri);
                try {
                    $res = $this->get('/'.ltrim($url, '/'));
                    if (method_exists($res, 'status') && $res->status() >= 500) {
                        $bad[] = ($actor?->name ?? 'guest').' '.$url.' '.$res->status();
                    }
                } catch (\Throwable $e) {
                    if ($e instanceof HttpExceptionInterface || $e instanceof AuthenticationException || $e instanceof AuthorizationException || $e instanceof ValidationException) {
                        continue;
                    }
                    // Domain exceptions that the app deliberately renders as 4xx (RuleViolation 404 for an
                    // unknown {id}, SubmissionNotFound, ...) are not failures; only real 5xx are.
                    if ($this->renderedStatus($e) < 500) {
                        continue;
                    }
                    $bad[] = ($actor?->name ?? 'guest').' '.$url.' '.get_class($e).': '.substr($e->getMessage(), 0, 200);
                }
            }
        }

        $this->assertSame([], $bad, implode("\n", $bad));
    }

    /** The status the app's exception handler would answer with for this exception. */
    private function renderedStatus(\Throwable $e): int
    {
        try {
            return $this->realHandler->render(request(), $e)->getStatusCode();
        } catch (\Throwable) {
            return 500;
        }
    }
}

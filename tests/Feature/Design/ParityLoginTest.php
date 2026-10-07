<?php

declare(strict_types=1);

namespace Tests\Feature\Design;

use App\Http\Controllers\Dev\ParityLoginController;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

class ParityLoginTest extends TestCase
{
    use RefreshDatabase;

    public function test_route_is_not_registered_in_testing(): void
    {
        $this->assertFalse(Route::has('parity.login'));
        $user = User::factory()->create();

        $this->get('/__parity/login/'.$user->email)->assertNotFound();
        $this->assertGuest();
    }

    public function test_registration_gate_requires_local_env_and_flag(): void
    {
        config(['parity.enabled' => true]);
        $this->assertFalse(ParityLoginController::shouldRegister(), 'testing env must never register it');

        $this->app['env'] = 'production';
        $this->assertFalse(ParityLoginController::shouldRegister());

        $this->app['env'] = 'local';
        $this->assertTrue(ParityLoginController::shouldRegister());

        config(['parity.enabled' => false]);
        $this->assertFalse(ParityLoginController::shouldRegister());
    }

    public function test_flag_defaults_to_disabled(): void
    {
        $config = require base_path('config/parity.php');
        $this->assertFalse($config['enabled']);
    }

    public function test_controller_refuses_in_production_even_if_route_exists(): void
    {
        Route::middleware('web')->get('/__parity_probe/{email}', ParityLoginController::class);
        config(['parity.enabled' => true]);
        $this->app['env'] = 'production';
        $user = User::factory()->create();

        $this->get('/__parity_probe/'.$user->email)->assertNotFound();
        $this->assertGuest();
    }

    public function test_controller_refuses_non_loopback_clients(): void
    {
        Route::middleware('web')->get('/__parity_probe/{email}', ParityLoginController::class);
        config(['parity.enabled' => true]);
        $this->app['env'] = 'local';
        $user = User::factory()->create();

        $this->withServerVariables(['REMOTE_ADDR' => '10.0.0.5'])
            ->get('/__parity_probe/'.$user->email)->assertNotFound();
        $this->assertGuest();
    }

    public function test_logs_in_locally_when_enabled(): void
    {
        Route::middleware('web')->get('/__parity_probe/{email}', ParityLoginController::class);
        config(['parity.enabled' => true]);
        $this->app['env'] = 'local';
        $user = User::factory()->create();

        $this->withServerVariables(['REMOTE_ADDR' => '127.0.0.1'])
            ->get('/__parity_probe/'.$user->email.'?to=/account')
            ->assertRedirect('/account')
            ->assertSessionHas('two_factor.passed', true);
        $this->assertAuthenticatedAs($user);
    }
}

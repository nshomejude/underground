<?php

namespace Tests\Feature\Auth;

use App\Http\Controllers\Dev\DemoLoginController;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Tests\TestCase;

/** The one-click demo login must never exist outside a local developer machine. */
final class DemoLoginTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_route_is_not_registered_in_testing_even_when_enabled(): void
    {
        config(['demo.enabled' => true]);

        $this->assertFalse(DemoLoginController::shouldRegister());
        $this->post('/__demo/login', ['email' => 'admin@fecapme.example'])->assertNotFound();
    }

    public function test_the_login_page_has_no_demo_panel_outside_local(): void
    {
        config(['demo.enabled' => true]);

        $this->get(route('login'))->assertOk()->assertDontSee('Demo accounts');
    }

    public function test_it_is_off_when_disabled_or_remote_even_in_local(): void
    {
        $this->app['env'] = 'local';

        config(['demo.enabled' => false]);
        $this->assertFalse(DemoLoginController::shouldRegister());

        config(['demo.enabled' => true]);
        $this->assertTrue(DemoLoginController::shouldRegister());
        $this->assertTrue(DemoLoginController::allowed(Request::create('/', 'POST', server: ['REMOTE_ADDR' => '127.0.0.1'])));
        $this->assertFalse(DemoLoginController::allowed(Request::create('/', 'POST', server: ['REMOTE_ADDR' => '203.0.113.9'])));
    }

    public function test_only_configured_accounts_that_exist_are_listed(): void
    {
        User::factory()->create(['email' => 'demo.member@fecapme.example']);
        User::factory()->create(['email' => 'stranger@example.com']);

        $this->assertSame(['demo.member@fecapme.example'], array_keys(DemoLoginController::accounts()));
    }
}

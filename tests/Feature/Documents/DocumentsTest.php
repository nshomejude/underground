<?php

declare(strict_types=1);

namespace Tests\Feature\Documents;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** Official stationery: seal component, printable invoices/receipts, verification result, error pages. */
final class DocumentsTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_seal_component_renders_variants_presets_and_legacy_names(): void
    {
        $html = Blade::render('<x-seal size="md" variant="green" /><x-seal variant="ink" /><x-seal :size="40" />');

        $this->assertStringContainsString('fecapme-seal-green-256.png', $html);
        $this->assertStringContainsString('width="144"', $html);
        $this->assertStringContainsString('fecapme-seal-black-128.png', $html);
        $this->assertStringContainsString('fecapme-seal-official-128.png', $html);

        foreach (['official', 'gold', 'black', 'green', 'red', 'blue', 'embossed'] as $variant) {
            $this->assertFileExists(public_path("images/brand/seal-variants/fecapme-seal-{$variant}-512.png"));
        }
    }

    public function test_the_verification_result_renders_every_state(): void
    {
        foreach (['verified' => 'Authentic document', 'valid' => 'Authentic document', 'invalid' => 'Invalid document', 'revoked' => 'Document revoked', 'expired' => 'Document expired', 'unknown' => 'Status unavailable', 'not_found' => 'Document not found'] as $state => $title) {
            $html = Blade::render('<x-fx.verification-result :state="$s" reference="FEC-2026-000001" holder="Acme SARL" />', ['s' => $state]);
            $this->assertStringContainsString($title, $html, $state);
            $this->assertStringContainsString('FEC-2026-000001', $html);
        }

        $this->withHeader('Accept-Language', 'fr');
        app()->setLocale('fr');
        $this->assertStringContainsString('Document authentique', Blade::render('<x-fx.verification-result state="verified" />'));
    }

    public function test_a_member_prints_their_registration_invoice_and_cannot_print_others(): void
    {
        $me = User::factory()->create(['name' => 'Amara Nkem']);
        $other = User::factory()->create();
        $mine = $this->registrationInvoice($me, 'REG-2026-000001', 'paid');
        $theirs = $this->registrationInvoice($other, 'REG-2026-000002', 'issued');

        $this->actingAs($me)->get(route('account.registration-fee.print', $mine))
            ->assertOk()
            ->assertSee('REG-2026-000001')
            ->assertSee('Receipt')
            ->assertSee('Amara Nkem')
            ->assertSee(config('documents.legal_name'))
            ->assertSee('fecapme-logo-horizontal-480.png', false);

        $this->actingAs($me)->get(route('account.registration-fee.print', $theirs))->assertNotFound();
        $this->actingAs($me)->get(route('account.registration-fee.index'))->assertSee(route('account.registration-fee.print', $mine), false);
    }

    public function test_a_member_prints_their_dues_invoice(): void
    {
        $me = User::factory()->create();
        $id = DB::table('dues_invoices')->insertGetId([
            'number' => 'COT-2026-000001', 'user_id' => $me->id, 'year' => 2026, 'tier_slug' => 'gold',
            'amount_minor' => 50000, 'currency' => 'XAF', 'status' => 'issued',
            'due_date' => now()->addMonth()->toDateString(), 'grace_until' => now()->addMonths(2)->toDateString(),
            'issued_at' => now(), 'created_at' => now(), 'updated_at' => now(),
        ]);

        $this->actingAs($me)->get(route('account.dues.print', $id))
            ->assertOk()->assertSee('COT-2026-000001')->assertSee('Invoice')->assertSee('Annual membership dues 2026');
        $this->actingAs(User::factory()->create())->get(route('account.dues.print', $id))->assertNotFound();
    }

    public function test_error_pages_are_translated(): void
    {
        $this->withHeader('Accept-Language', 'fr');
        $this->withHeader('Accept-Language', 'fr');
        app()->setLocale('fr');
        $html = view('errors.404')->render();

        $this->assertStringContainsString('Page introuvable', $html);
        $this->assertStringContainsString('Erreur 404', $html);
    }

    private function registrationInvoice(User $user, string $number, string $status): int
    {
        return DB::table('registration_invoices')->insertGetId([
            'number' => $number, 'application_reference' => 'APP-'.$number, 'user_id' => $user->id,
            'email' => $user->email, 'tier_slug' => 'gold', 'amount_minor' => 10000, 'currency' => 'XAF',
            'status' => $status, 'issued_at' => now(), 'paid_at' => $status === 'paid' ? now() : null,
            'created_at' => now(), 'updated_at' => now(),
        ]);
    }
}

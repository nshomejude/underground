<?php

declare(strict_types=1);

namespace Tests\Feature\ContentGaps;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

final class MediaLibraryTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('public');
    }

    public function test_only_admins_manage_the_media_library(): void
    {
        $this->get(route('admin.media.index'))->assertRedirect(route('login'));

        $member = User::factory()->create(['is_admin' => false]);
        $this->actingAs($member)->get(route('admin.media.index'))->assertForbidden();
        $this->actingAs($member)->post(route('admin.media.store', 'home-hero'), [
            'image' => UploadedFile::fake()->image('x.jpg', 800, 400), 'credit' => '© Someone',
        ])->assertForbidden();
        $this->assertDatabaseCount('media_slots', 0);
    }

    public function test_public_pages_use_the_interim_photo_until_replaced(): void
    {
        $this->get('/')->assertOk()->assertSee('images/fx/home/hero-reunification.webp', false);

        $admin = User::factory()->create(['is_admin' => true]);
        $this->actingAs($admin)->get(route('admin.media.index'))->assertOk()
            ->assertSee('Homepage hero')->assertSee('INTERIM')->assertSee('benefit-9');

        $this->actingAs($admin)->post(route('admin.media.store', 'home-hero'), [
            'image' => UploadedFile::fake()->image('monument.jpg', 2400, 1200),
            'credit' => '© Jane Doe / FECAPME, all rights reserved',
        ])->assertRedirect(route('admin.media.index'));

        $row = DB::table('media_slots')->where('slot', 'home-hero')->first();
        $this->assertNotNull($row);
        $this->assertSame('© Jane Doe / FECAPME, all rights reserved', $row->credit);
        Storage::disk('public')->assertExists($row->path);
        if (extension_loaded('gd')) {
            [$w] = getimagesizefromstring(Storage::disk('public')->get($row->path));
            $this->assertLessThanOrEqual(1920, $w);
        }

        $this->get('/')->assertOk()->assertSee($row->path, false)->assertDontSee('images/fx/home/hero-reunification.webp', false);
        $this->actingAs($admin)->get(route('admin.media.index'))->assertSee('| `home-hero` | Homepage hero | © Jane Doe / FECAPME, all rights reserved |', false);

        $this->actingAs($admin)->delete(route('admin.media.destroy', 'home-hero'))->assertRedirect(route('admin.media.index'));
        Storage::disk('public')->assertMissing($row->path);
        $this->get('/')->assertSee('images/fx/home/hero-reunification.webp', false);
    }

    public function test_benefit_card_slot_replaces_its_photo(): void
    {
        $admin = User::factory()->create(['is_admin' => true]);
        $this->actingAs($admin)->post(route('admin.media.store', 'benefit-3'), [
            'image' => UploadedFile::fake()->image('reseau.png', 900, 300), 'credit' => 'CC BY 4.0 — A. Photographer',
        ])->assertRedirect();

        $path = DB::table('media_slots')->where('slot', 'benefit-3')->value('path');
        $this->get(route('adhesion.benefits'))->assertOk()->assertSee($path, false)->assertDontSee('images/fx/adhesion/reseau.webp', false);
    }

    public function test_upload_validation(): void
    {
        $admin = User::factory()->create(['is_admin' => true]);

        $this->actingAs($admin)->post(route('admin.media.store', 'home-hero'), [
            'image' => UploadedFile::fake()->create('evil.php', 10, 'application/x-php'), 'credit' => 'x credit',
        ])->assertSessionHasErrors('image');

        $this->actingAs($admin)->post(route('admin.media.store', 'home-hero'), [
            'image' => UploadedFile::fake()->image('ok.jpg', 800, 400), 'credit' => '',
        ])->assertSessionHasErrors('credit');

        $this->actingAs($admin)->post(route('admin.media.store', 'home-hero'), [
            'image' => UploadedFile::fake()->image('tiny.jpg', 50, 50), 'credit' => 'credit ok',
        ])->assertSessionHasErrors('image');

        $this->actingAs($admin)->post(route('admin.media.store', 'not-a-slot'), [
            'image' => UploadedFile::fake()->image('ok.jpg', 800, 400), 'credit' => 'credit ok',
        ])->assertNotFound();

        $this->assertDatabaseCount('media_slots', 0);
    }

    public function test_french_admin_strings(): void
    {
        $admin = User::factory()->create(['is_admin' => true]);

        $this->actingAs($admin)->get(route('admin.media.index', ['lang' => 'fr']))->assertOk()
            ->assertSee('Médiathèque', false)->assertSee('PROVISOIRE');
    }
}

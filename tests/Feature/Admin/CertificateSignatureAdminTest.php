<?php

declare(strict_types=1);

namespace Tests\Feature\Admin;

use App\Models\User;
use App\Services\Certificates\MembershipCertificateSheet;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

final class CertificateSignatureAdminTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_uploads_and_removes_a_signature(): void
    {
        Storage::fake('local');
        config(['certificates.disk' => 'local']);
        $admin = User::factory()->create(['is_admin' => true]);

        $this->actingAs($admin)->get(route('admin.certificate-signatures.edit'))->assertOk()->assertSee('blank signing line');

        $this->actingAs($admin)->put(route('admin.certificate-signatures.update'), [
            'president' => UploadedFile::fake()->image('sig.png', 600, 200),
        ])->assertRedirect(route('admin.certificate-signatures.edit'));
        Storage::disk('local')->assertExists(MembershipCertificateSheet::signaturePath('president'));

        $this->actingAs($admin)->put(route('admin.certificate-signatures.update'), ['remove' => ['president']]);
        Storage::disk('local')->assertMissing(MembershipCertificateSheet::signaturePath('president'));
    }

    public function test_non_admins_cannot_upload(): void
    {
        $member = User::factory()->create(['is_admin' => false]);

        $this->actingAs($member)->get(route('admin.certificate-signatures.edit'))->assertForbidden();
        $this->actingAs($member)->put(route('admin.certificate-signatures.update'), [])->assertForbidden();
    }

    public function test_only_png_is_accepted(): void
    {
        $admin = User::factory()->create(['is_admin' => true]);

        $this->actingAs($admin)->put(route('admin.certificate-signatures.update'), [
            'president' => UploadedFile::fake()->create('sig.pdf', 10, 'application/pdf'),
        ])->assertSessionHasErrors('president');
    }
}

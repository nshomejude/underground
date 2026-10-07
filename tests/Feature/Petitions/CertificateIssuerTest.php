<?php

declare(strict_types=1);

namespace Tests\Feature\Petitions;

use Illuminate\Support\Facades\Storage;
use Shared\Certificates\CertificateIssuer;
use Tests\TestCase;

final class CertificateIssuerTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('local');
        config(['certificates.disk' => null, 'filesystems.documents_disk' => 'local', 'certificates.signing_key' => 'test-signing-key']);
    }

    public function test_content_hash_is_stable_regardless_of_key_order(): void
    {
        $issuer = $this->app->make(CertificateIssuer::class);

        $a = $issuer->contentHash(['title' => 'T', 'signatories' => [['name' => 'A', 'role' => null]], 'goal' => 3]);
        $b = $issuer->contentHash(['goal' => 3, 'signatories' => [['role' => null, 'name' => 'A']], 'title' => 'T']);
        $c = $issuer->contentHash(['goal' => 3, 'signatories' => [['role' => null, 'name' => 'B']], 'title' => 'T']);

        $this->assertSame($a, $b);
        $this->assertNotSame($a, $c);
        $this->assertMatchesRegularExpression('/^[a-f0-9]{64}$/', $a);
    }

    public function test_it_issues_a_signed_pdf_on_the_private_disk_and_detects_tampering(): void
    {
        $issuer = $this->app->make(CertificateIssuer::class);
        $token = $issuer->newToken();
        $this->assertTrue(CertificateIssuer::looksLikeToken($token));

        $issued = $issuer->issue('petitions.participation-certificate', [
            'petition' => (object) ['title' => 'Lower port fees', 'target_authority' => 'Ministry', 'signatures_count' => 5, 'signature_goal' => 3],
            'signature' => (object) ['signer_name' => 'Ada Obi', 'signer_role' => null, 'signed_at' => now()],
            'certificate' => (object) ['issued_at' => now()],
            'serial' => 'PES-2026-000001',
            'contentHash' => str_repeat('a', 64),
        ], 'tests', $token);

        $this->assertSame($token, $issued->verifyToken);
        $this->assertSame("certificates/tests/{$token}.pdf", $issued->path);
        Storage::disk('local')->assertExists($issued->path);
        $bytes = Storage::disk('local')->get($issued->path);
        $this->assertStringStartsWith('%PDF', $bytes);
        $this->assertSame(hash('sha256', $bytes), $issued->sha256);
        $this->assertSame(hash_hmac('sha256', $issued->sha256, 'test-signing-key'), $issued->signature);
        $this->assertTrue($issuer->isIntact($issued->path, $issued->sha256, $issued->signature));

        Storage::disk('local')->put($issued->path, $bytes.'tampered');
        $this->assertFalse($issuer->isIntact($issued->path, $issued->sha256, $issued->signature));
    }

    public function test_without_a_signing_key_the_signature_is_null(): void
    {
        config(['certificates.signing_key' => '']);

        $this->assertNull($this->app->make(CertificateIssuer::class)->sign(str_repeat('b', 64)));
    }
}

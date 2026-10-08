<?php

declare(strict_types=1);

namespace Tests\Feature\Projects;

use Database\Seeders\DemoDataSeeder;
use Domain\Projects\ProgrammeFileRules;
use Domain\Projects\ProgrammeVideo;
use Domain\Shared\Exceptions\RuleViolation;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Infrastructure\Projects\Models\FundedProject;
use Infrastructure\Projects\Models\ProgrammeFile;

final class ProgrammeFilesTest extends ProjectsTestCase
{
    private const PDF = "%PDF-1.4\n1 0 obj<</Type/Catalog/Pages 2 0 R>>endobj 2 0 obj<</Type/Pages/Kids[]/Count 0>>endobj\ntrailer<</Root 1 0 R>>\n%%EOF\n";

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        config(['filesystems.documents_disk' => 'local']);
    }

    private function pdf(string $name = 'brochure.pdf', int $padKb = 0): UploadedFile
    {
        return UploadedFile::fake()->createWithContent($name, self::PDF.str_repeat('%', $padKb * 1024));
    }

    private function upload(FundedProject $p, array $data): TestResponse
    {
        return $this->actingAs($this->admin())->post(route('admin.projects.transparency.files.store', $p->slug), $data);
    }

    public function test_non_admins_cannot_upload_or_remove(): void
    {
        $p = $this->project();
        $this->post(route('admin.projects.transparency.files.store', $p->slug), ['kind' => 'brochure', 'file' => $this->pdf()])->assertRedirect(route('login'));

        $member = $this->listed('Mo Member');
        $this->actingAs($member)->post(route('admin.projects.transparency.files.store', $p->slug), ['kind' => 'brochure', 'file' => $this->pdf()])->assertForbidden();
        $this->assertSame(0, ProgrammeFile::query()->count());
    }

    public function test_brochure_upload_is_stored_privately_and_downloaded_with_type_and_size(): void
    {
        $p = $this->project();
        $this->upload($p, ['kind' => 'brochure', 'file' => $this->pdf('Brochure Finale.pdf', 1200)])->assertRedirect();

        $file = ProgrammeFile::query()->where('kind', 'brochure')->sole();
        $this->assertSame('application/pdf', $file->mime);
        $this->assertStringStartsWith('programmes/'.$p->id.'/brochure-', $file->path);
        Storage::disk('local')->assertExists($file->path);

        $url = route('projects.files.show', ['slug' => $p->slug, 'file' => $file->id]);
        $this->get('/projects/'.$p->slug)->assertOk()
            ->assertSee($url, false)
            ->assertSee('PDF • 1.2 MB');

        $response = $this->get($url)->assertOk();
        $this->assertSame('application/pdf', $response->headers->get('Content-Type'));
        $this->assertStringContainsString('attachment', (string) $response->headers->get('Content-Disposition'));
        $this->assertSame('nosniff', $response->headers->get('X-Content-Type-Options'));
        $this->assertSame((string) $file->size, $response->headers->get('Content-Length'));

        // A second brochure replaces the first (and its stored bytes).
        $this->upload($p, ['kind' => 'brochure', 'file' => $this->pdf('v2.pdf')])->assertRedirect();
        $this->assertSame(1, ProgrammeFile::query()->where('kind', 'brochure')->count());
        Storage::disk('local')->assertMissing($file->path);
    }

    public function test_mime_is_sniffed_not_trusted(): void
    {
        $p = $this->project();
        $fake = UploadedFile::fake()->createWithContent('brochure.pdf', '<?php echo "pwned";');

        $this->upload($p, ['kind' => 'brochure', 'file' => $fake])->assertSessionHasErrors('file');
        $this->upload($p, ['kind' => 'document', 'title' => 'X', 'file' => UploadedFile::fake()->createWithContent('x.html', '<html><script>alert(1)</script></html>')])->assertSessionHasErrors('file');
        // Size limit (an oversized multipart body would hit post_max_size before reaching validation).
        $this->upload($p, ['kind' => 'poster', 'file' => UploadedFile::fake()->image('big.jpg', 800, 400)->size(6000)])->assertSessionHasErrors('file');
        try {
            ProgrammeFileRules::assertAcceptable('brochure', 'application/pdf', 21 * 1024 * 1024, 0);
            $this->fail('Oversized brochure accepted.');
        } catch (RuleViolation $e) {
            $this->assertSame('file', $e->field());
        }
        $this->upload($p, ['kind' => 'document', 'file' => $this->pdf()])->assertSessionHasErrors('title');
        $this->upload($p, ['kind' => 'evil', 'file' => $this->pdf()])->assertSessionHasErrors('kind');

        $this->assertSame(0, ProgrammeFile::query()->count());
        $this->assertSame([], Storage::disk('local')->allFiles('programmes'));
    }

    public function test_documents_poster_and_partners_render_on_the_programme_page(): void
    {
        $p = $this->project(['video_url' => 'https://youtu.be/dQw4w9WgXcQ']);
        $this->upload($p, ['kind' => 'document', 'title' => 'Guide du candidat', 'file' => $this->pdf('guide.pdf')])->assertRedirect();
        $this->upload($p, ['kind' => 'poster', 'file' => UploadedFile::fake()->image('poster.png', 2000, 1000)])->assertRedirect();
        $this->upload($p, ['kind' => 'partner', 'partner_name' => 'Banque Alpha', 'partner_url' => 'https://alpha.example', 'file' => UploadedFile::fake()->image('logo.png', 1200, 600)])->assertRedirect();
        $this->upload($p, ['kind' => 'partner', 'partner_name' => 'Fonds Beta'])->assertRedirect();
        $this->upload($p, ['kind' => 'partner', 'partner_name' => 'Gamma', 'partner_url' => 'javascript:alert(1)'])->assertSessionHasErrors('partner_url');

        $poster = ProgrammeFile::query()->where('kind', 'poster')->sole();
        $logo = ProgrammeFile::query()->where('kind', 'partner')->whereNotNull('path')->sole();
        if (extension_loaded('gd')) {
            [$w, $h] = getimagesizefromstring(Storage::disk('local')->get($logo->path));
            $this->assertLessThanOrEqual(480, $w);
            $this->assertLessThanOrEqual(200, $h);
            [$pw] = getimagesizefromstring(Storage::disk('local')->get($poster->path));
            $this->assertLessThanOrEqual(1600, $pw);
        }

        $this->get('/projects/'.$p->slug)->assertOk()
            ->assertSee('Guide du candidat')
            ->assertSee('Banque Alpha')->assertSee('https://alpha.example', false)->assertSee('Fonds Beta')
            ->assertSee(route('projects.files.show', ['slug' => $p->slug, 'file' => $poster->id]), false)
            ->assertSee('data-embed="https://www.youtube-nocookie.com/embed/dQw4w9WgXcQ"', false);

        $img = $this->get(route('projects.files.show', ['slug' => $p->slug, 'file' => $logo->id]))->assertOk();
        $this->assertStringContainsString('inline', (string) $img->headers->get('Content-Disposition'));
        $this->assertStringStartsWith('image/', (string) $img->headers->get('Content-Type'));

        $this->actingAs($this->admin('Other Admin'))->delete(route('admin.projects.transparency.files.destroy', ['project' => $p->slug, 'file' => $logo->id]))->assertRedirect();
        $this->assertNull(ProgrammeFile::query()->find($logo->id));
        Storage::disk('local')->assertMissing($logo->path);
    }

    public function test_files_of_hidden_projects_or_other_projects_are_not_served(): void
    {
        $p = $this->project();
        $other = $this->project();
        $this->upload($p, ['kind' => 'brochure', 'file' => $this->pdf()])->assertRedirect();
        $file = ProgrammeFile::query()->sole();

        $this->get(route('projects.files.show', ['slug' => $other->slug, 'file' => $file->id]))->assertNotFound();
        $this->get('/projects/'.$p->slug.'/files/..%2F..%2F.env')->assertNotFound();

        $p->forceFill(['is_public' => false])->save();
        $this->get(route('projects.files.show', ['slug' => $p->slug, 'file' => $file->id]))->assertNotFound();
    }

    public function test_video_url_allowlist(): void
    {
        $this->assertSame('https://www.youtube-nocookie.com/embed/dQw4w9WgXcQ', ProgrammeVideo::fromUrl('https://www.youtube.com/watch?v=dQw4w9WgXcQ')->url);
        $this->assertSame('https://player.vimeo.com/video/76979871', ProgrammeVideo::fromUrl('https://vimeo.com/76979871')->url);
        $this->assertSame('mp4', ProgrammeVideo::fromUrl('https://cdn.example.org/clip.mp4')->kind);
        foreach (['http://youtu.be/dQw4w9WgXcQ', 'https://evil.example/watch?v=x', 'https://youtube.com/watch?v=%22onload', 'javascript:alert(1)'] as $bad) {
            $this->assertNull(ProgrammeVideo::tryFrom($bad), $bad);
        }

        $p = $this->project();
        $this->actingAs($this->admin())->post(route('admin.projects.transparency.programme', $p->slug), ['video_url' => 'https://evil.example/x'])
            ->assertSessionHasErrors('video_url');
        $this->actingAs($this->admin('B Admin'))->post(route('admin.projects.transparency.programme', $p->slug), ['video_url' => 'https://cdn.example.org/clip.mp4'])
            ->assertSessionHasNoErrors();
        $this->get('/projects/'.$p->slug)->assertSee('<source src="https://cdn.example.org/clip.mp4" type="video/mp4">', false);
    }

    public function test_document_limit_is_a_domain_rule(): void
    {
        $this->expectException(RuleViolation::class);
        ProgrammeFileRules::assertAcceptable('document', 'application/pdf', 10, ProgrammeFileRules::MAX_DOCUMENTS);
    }

    public function test_human_sizes(): void
    {
        $this->assertSame('PDF • 1.2 MB', ProgrammeFileRules::describe('application/pdf', 1_258_291));
        $this->assertSame('PDF • 1,2 Mo', ProgrammeFileRules::describe('application/pdf', 1_258_291, 'fr'));
        $this->assertSame('512 B', ProgrammeFileRules::humanSize(512));
    }

    public function test_demo_seeder_populates_brochure_documents_poster_and_partners_idempotently(): void
    {
        (new DemoDataSeeder)->programme();
        (new DemoDataSeeder)->programme();
        $p = FundedProject::query()->where('slug', DemoDataSeeder::PROGRAMME_SLUG)->sole();

        $this->assertSame(1, ProgrammeFile::query()->where('project_id', $p->id)->where('kind', 'brochure')->count());
        $this->assertSame(3, ProgrammeFile::query()->where('project_id', $p->id)->where('kind', 'document')->count());
        $this->assertSame(5, ProgrammeFile::query()->where('project_id', $p->id)->where('kind', 'partner')->count());
        $brochure = ProgrammeFile::query()->where('project_id', $p->id)->where('kind', 'brochure')->sole();
        $this->assertStringStartsWith('%PDF', Storage::disk('local')->get($brochure->path));

        $this->get('/projects/'.$p->slug)->assertOk()
            ->assertSee('data-testid="programme-brochure"', false)
            ->assertSee('Note de cadrage du programme')->assertSee('PROPARCO');
        $this->get(route('projects.files.show', ['slug' => $p->slug, 'file' => $brochure->id]))->assertOk();
    }
}

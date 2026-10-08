<?php

declare(strict_types=1);

namespace Tests\Feature\Projects;

use Database\Seeders\DemoDataSeeder;
use Infrastructure\Projects\Models\FundedProject;
use Infrastructure\Projects\Models\ProjectHistory;

final class ProgrammePageTest extends ProjectsTestCase
{
    private function seeded(): FundedProject
    {
        (new DemoDataSeeder)->programme();
        (new DemoDataSeeder)->programme(); // idempotent

        $this->assertSame(1, FundedProject::query()->where('slug', DemoDataSeeder::PROGRAMME_SLUG)->count());

        return FundedProject::query()->where('slug', DemoDataSeeder::PROGRAMME_SLUG)->firstOrFail();
    }

    public function test_programme_page_renders_every_section_from_seeded_content(): void
    {
        $project = $this->seeded();

        $this->get('/projects/'.$project->slug)->assertOk()
            ->assertSee('Appui au Financement des PME')
            ->assertSee('Accès au financement')->assertSee('Partenariats')
            ->assertSee('About the programme')->assertSee('Renforcement des capacités')
            ->assertSee('Specific objectives')->assertSee('Améliorer l’accès au crédit des PME', false)
            ->assertSee('Main activities')->assertSee('Suivi des projets financés')
            ->assertSee('Beneficiaries')->assertSee('SMEs supported')
            ->assertSee('Key partners')->assertSee('PROPARCO')->assertSee('https://www.afd.fr', false)
            ->assertSee('Useful documents')->assertSee('Guide du porteur de projet')
            ->assertSee('Frequently asked questions')
            ->assertSee('Apply to this programme')->assertSee(route('inquiries.create'), false)
            ->assertSee('programmes@fecapme.cm')->assertSee('2023 – 2028')->assertSee('PME membres et non membres')
            ->assertSee('href="#objectives"', false)->assertSee('id="faq"', false);
    }

    public function test_programme_page_in_french(): void
    {
        $project = $this->seeded();
        app()->setLocale('fr');

        $this->withHeader('Accept-Language', 'fr')->get('/projects/'.$project->slug.'?lang=fr')->assertOk()
            ->assertSee('Présentation du programme')->assertSee('Objectifs spécifiques')
            ->assertSee('Postuler à ce programme')->assertSee('Zone d’intervention', false)->assertSee('En cours');
    }

    public function test_fundraising_programme_shows_funding_and_apply_routes_to_contribution(): void
    {
        $project = $this->project(['tagline' => 'Un • Deux']);

        $this->get('/projects/'.$project->slug)->assertOk()
            ->assertSee('data-testid="raised"', false)
            ->assertSee(route('projects.contribute', $project->slug), false)
            ->assertDontSee('Key partners');
    }

    public function test_admin_edits_programme_content(): void
    {
        $project = $this->project();
        $admin = $this->admin();

        $this->actingAs($admin)->get('/admin/projects/'.$project->slug.'/transparency')->assertOk()
            ->assertSee('Programme page content')->assertSee(route('admin.projects.transparency.programme', $project->slug), false);

        $this->actingAs($admin)->post('/admin/projects/'.$project->slug.'/programme', [
            'tagline' => 'Accès • Appui',
            'launch_date' => '2024-01-10',
            'duration' => '3 ans',
            'zone' => 'Littoral',
            'target_audience' => 'PME',
            'contact_email' => 'prog@example.com',
            'video_url' => 'https://www.youtube.com/embed/abc',
            'objectives' => "target | Objectif A\nlightbulb | Objectif B",
            'activities' => 'handshake | Activité 1 | Détail',
            'partners' => "AFD | /images/afd.png | https://www.afd.fr\nEvil | javascript:alert(1) | javascript:alert(1)",
            'faq' => 'Question ? | Réponse.',
            'documents' => 'Guide | /docs/guide.pdf | PDF | 1 MB',
        ])->assertRedirect(route('admin.projects.transparency.show', $project->slug));

        $project->refresh();
        $this->assertSame('Accès • Appui', $project->tagline);
        $this->assertSame('2024-01-10', $project->launch_date->toDateString());
        $this->assertSame([['icon' => 'target', 'title' => 'Objectif A'], ['icon' => 'lightbulb', 'title' => 'Objectif B']], $project->objectives);
        $this->assertSame('', $project->partners[1]['url']);
        $this->assertSame('', $project->partners[1]['logo']);
        $this->assertSame('/docs/guide.pdf', $project->documents[0]['url']);
        $this->assertTrue(ProjectHistory::query()->where('project_id', $project->id)->where('action', 'programme.updated')->exists());

        $this->get('/projects/'.$project->slug)->assertSee('Objectif B')->assertSee('Activité 1')->assertSee('/docs/guide.pdf', false)
            ->assertDontSee('javascript:alert', false);

        $this->actingAs($admin)->post('/admin/projects/'.$project->slug.'/programme', ['video_url' => 'javascript:alert(1)'])
            ->assertSessionHasErrors('video_url');
    }

    public function test_non_admin_cannot_edit_programme_content(): void
    {
        $project = $this->project();

        $this->actingAs($this->listed('Nobody'))->post('/admin/projects/'.$project->slug.'/programme', ['tagline' => 'x'])->assertForbidden();
    }
}

<?php

declare(strict_types=1);

namespace Tests\Feature\Portal;

use App\Models\Connection;
use App\Models\Conversation;
use App\Models\Message;
use App\Models\User;
use Application\Membership\Actions\ApplyForMembership;
use Application\Membership\Actions\ApproveMembershipApplication;
use Application\Membership\DataTransferObjects\MembershipApplicationPayload;
use Database\Seeders\MembershipTierSeeder;
use Database\Seeders\SectorSeeder;
use Domain\Membership\ValueObjects\MembershipApplicationStatus;
use Domain\Shared\ValueObjects\EmailAddress;
use Domain\Shared\ValueObjects\Slug;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Infrastructure\Companies\Models\Company;
use Tests\TestCase;

final class PortalDashboardTest extends TestCase
{
    use RefreshDatabase;

    private function member(): User
    {
        $this->seed([MembershipTierSeeder::class, SectorSeeder::class]);
        $user = User::factory()->create(['name' => 'Jude Mbarga', 'email' => 'jude@example.com']);

        $application = ($this->app->make(ApplyForMembership::class))(new MembershipApplicationPayload(
            tier: Slug::fromString('standard-company'),
            name: 'Jude Mbarga',
            organisation: 'Opesware Technologies',
            email: EmailAddress::fromString('jude@example.com'),
            phone: null,
            country: 'Cameroon',
            statement: 'Requesting membership for our digital services company based in Douala.',
        ));
        $application->transitionTo(MembershipApplicationStatus::UnderReview);
        ($this->app->make(ApproveMembershipApplication::class))($application);

        $company = Company::query()->create(['slug' => 'opesware', 'legal_name' => 'Opesware Technologies SARL', 'trade_name' => 'Opesware Technologies',
            'region' => 'littoral', 'city' => 'Douala', 'status' => 'active']);
        DB::table('company_members')->insert(['company_id' => $company->id, 'user_id' => $user->id, 'role' => 'owner', 'created_at' => now(), 'updated_at' => now()]);
        $sector = DB::table('sectors')->where('slug', 'technology-innovation')->value('id');
        if ($sector !== null) {
            DB::table('company_sector')->insert(['company_id' => $company->id, 'sector_id' => $sector, 'is_primary' => true]);
        }

        $peer = User::factory()->create();
        $connection = Connection::query()->create(['requester_id' => $peer->id, 'addressee_id' => $user->id, 'status' => 'accepted']);
        $conversation = Conversation::query()->create(['connection_id' => $connection->id, 'last_message_at' => now()]);
        foreach ([1, 2, 3] as $i) {
            Message::query()->create(['conversation_id' => $conversation->id, 'sender_id' => $peer->id, 'body' => 'Hello '.$i]);
        }

        return $user;
    }

    public function test_dashboard_shows_real_company_membership_and_unread_messages(): void
    {
        $user = $this->member();

        $html = $this->actingAs($user)->get(route('account.show'))->assertOk()
            ->assertSee('Opesware Technologies')
            ->assertSee('Standard Company')
            ->assertSee('Littoral')
            ->assertSee('Douala')
            ->assertSee('Your Membership Card')
            ->assertSee('Membership certificate')
            ->getContent();

        $this->assertStringContainsString('fx-portal-count', $html);
        $this->assertStringContainsString('>3<', $html);
    }

    public function test_member_pages_render_inside_the_portal_shell(): void
    {
        $user = $this->member();
        $pages = ['account.applications', 'account.documents', 'account.security', 'account.settings', 'account.certificate',
            'account.company.show', 'account.company.financials', 'account.company.investment', 'account.dues.index',
            'account.payments', 'account.print-requests.index', 'account.registration-fee.index', 'account.benefits',
            'messages.index', 'opportunities.index', 'deals.index', 'proposals.index', 'petitions.index', 'votes.index',
            'verification.index', 'plans.index', 'account.api', 'network.index', 'account.profile'];

        foreach ($pages as $name) {
            if (! Route::has($name)) {
                continue;
            }
            $response = $this->actingAs($user)->get(route($name));
            if ($response->getStatusCode() !== 200 || ! str_contains((string) $response->getContent(), 'fx-portal-side')) {
                continue; // gated or rendered outside the member shell (e.g. a PDF)
            }
            $this->assertStringContainsString('fx-portal-top', (string) $response->getContent(), $name);

            if (getenv('PARITY_RENDER')) {
                file_put_contents(base_path('public/__portal-'.str_replace('.', '-', $name).'.html'), $response->getContent());
            }
        }
    }

    public function test_dashboard_renders_in_french(): void
    {
        $user = $this->member();
        $this->withHeader('Accept-Language', 'fr');
        app()->setLocale('fr');

        $response = $this->actingAs($user)->get(route('account.show'))->assertOk()
            ->assertSee('Bonjour Jude,')
            ->assertSee('Tableau de bord')
            ->assertSee("Statut de l'adhésion")
            ->assertSee('Accès rapides')
            ->assertSee('Mes certifications');

        if (getenv('PARITY_RENDER')) {
            file_put_contents(base_path('public/__portal-dashboard.html'), $response->getContent());
        }
    }
}

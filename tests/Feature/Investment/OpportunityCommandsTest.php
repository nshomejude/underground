<?php

declare(strict_types=1);

namespace Tests\Feature\Investment;

use App\Models\User;
use Application\Companies\Commands\AddCompanyMember;
use Application\Companies\Commands\ChangeCompanyStatus;
use Application\Investment\Commands\ApplyAsInvestor;
use Application\Investment\Commands\ChangeOpportunityStatus;
use Application\Investment\Commands\DecideDataRoomAccess;
use Application\Investment\Commands\ExpressInterest;
use Application\Investment\Commands\FollowOpportunity;
use Application\Investment\Commands\ModerateOpportunity;
use Application\Investment\Commands\OpenDataRoomDocument;
use Application\Investment\Commands\ReviewInvestor;
use Application\Investment\Commands\SaveOpportunity;
use Application\Investment\Commands\UploadOpportunityDocument;
use Application\Investment\Queries\GetOpportunity;
use Application\Investment\Queries\ListInterests;
use Application\Investment\Queries\SearchOpportunities;
use Domain\Shared\Exceptions\RuleViolation;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Shared\Bus\QueryBus;

final class OpportunityCommandsTest extends InvestmentTestCase
{
    private function ask(object $query): mixed
    {
        return $this->app->make(QueryBus::class)->ask($query);
    }

    private function assertViolation(int $status, callable $fn): void
    {
        try {
            $fn();
            $this->fail('Expected a rule violation');
        } catch (RuleViolation $e) {
            $this->assertSame($status, $e->status(), $e->getMessage());
        }
    }

    public function test_company_creates_publishes_and_closes_a_round_with_the_published_event(): void
    {
        $owner = $this->voter('Owner');
        $id = $this->roundFor($owner, publish: false);

        $this->assertDatabaseHas('investment_opportunities', ['id' => $id, 'status' => 'draft', 'currency' => 'XAF', 'amount_sought_minor' => 50_000_000]);
        $this->assertCount(0, $this->recordedEvents('investment.opportunity.published.v1'));

        $this->bus()->dispatch(new ChangeOpportunityStatus($id, $owner->id, 'published'));
        $event = $this->recordedEvents('investment.opportunity.published.v1')[0];
        $this->assertSame((string) $id, $event['payload']['opportunity_id']);
        $this->assertSame($owner->id, $event['payload']['member_id']);
        $this->assertSame(50_000_000, $event['payload']['amount_sought_minor']);

        $this->assertViolation(409, fn () => $this->bus()->dispatch(new ChangeOpportunityStatus($id, $owner->id, 'published')));

        $this->bus()->dispatch(new ChangeOpportunityStatus($id, $owner->id, 'closed', 'funded'));
        $this->assertDatabaseHas('investment_opportunities', ['id' => $id, 'status' => 'closed', 'close_reason' => 'funded']);
        $this->assertViolation(409, fn () => $this->bus()->dispatch(new SaveOpportunity($owner->id, ['title' => 'x'], $id)));
    }

    public function test_round_rules_on_ticket_and_use_of_funds(): void
    {
        $owner = $this->voter('Owner');
        $this->companyFor($owner);

        $this->assertViolation(422, fn () => $this->bus()->dispatch(new SaveOpportunity($owner->id, $this->roundData(['min_ticket_minor' => 90_000_000]))));
        $this->assertViolation(422, fn () => $this->bus()->dispatch(new SaveOpportunity($owner->id, $this->roundData(['use_of_funds' => [['label' => 'x', 'amount_minor' => 60_000_000]]]))));
    }

    public function test_only_the_company_owner_or_admin_manages_its_rounds(): void
    {
        $owner = $this->voter('Owner');
        $id = $this->roundFor($owner, publish: false);

        $outsider = $this->voter('Outsider');
        $this->assertViolation(404, fn () => $this->bus()->dispatch(new ChangeOpportunityStatus($id, $outsider->id, 'published')));

        $staff = $this->voter('Staff');
        $this->bus()->dispatch(new AddCompanyMember(DB::table('company_members')->where('user_id', $owner->id)->value('company_id'), $owner->id, $staff->email, 'staff'));
        $this->assertViolation(403, fn () => $this->bus()->dispatch(new SaveOpportunity($staff->id, ['title' => 'Hijack'], $id)));

        $this->bus()->dispatch(new SaveOpportunity($this->admin()->id, ['title' => 'Fixed by staff'], $id));
        $this->assertDatabaseHas('investment_opportunities', ['id' => $id, 'title' => 'Fixed by staff']);
    }

    public function test_an_inactive_company_cannot_publish(): void
    {
        $owner = $this->voter('Owner');
        $id = $this->roundFor($owner, publish: false);
        $companyId = (int) DB::table('company_members')->where('user_id', $owner->id)->value('company_id');
        $this->bus()->dispatch(new ChangeCompanyStatus($companyId, $this->admin()->id, 'suspended'));

        $this->assertViolation(409, fn () => $this->bus()->dispatch(new ChangeOpportunityStatus($id, $owner->id, 'published')));
    }

    public function test_visibility_drafts_hidden_blocked_and_non_audience_are_404(): void
    {
        $owner = $this->voter('Owner');
        $published = $this->roundFor($owner);
        $draft = $this->roundFor($owner, ['title' => 'Draft round'], publish: false);

        $investor = $this->investor();
        $result = $this->ask(new SearchOpportunities($investor->id));
        $this->assertSame([$published], array_column($result['data'], 'id'));

        $this->assertViolation(404, fn () => $this->ask(new GetOpportunity($draft, $investor->id)));

        // A plain user with no company and no investor flag is outside the audience.
        $nobody = User::factory()->create();
        $this->assertViolation(404, fn () => $this->ask(new SearchOpportunities($nobody->id)));
        $this->assertViolation(404, fn () => $this->ask(new GetOpportunity($published, $nobody->id)));

        // Pending investors are not yet investors either.
        $pending = $this->investor('Pending', 'pending');
        $this->assertViolation(404, fn () => $this->ask(new GetOpportunity($published, $pending->id)));

        // A member company user can browse and follow.
        $member = $this->voter('Member');
        $this->companyFor($member, ['legal_name' => 'Other SARL']);
        $this->assertSame('Expand cassava processing', $this->ask(new GetOpportunity($published, $member->id))['title']);
        $this->bus()->dispatch(new FollowOpportunity($published, $member->id));
        $this->assertSame([$published], array_column($this->ask(new SearchOpportunities($member->id, ['following' => true]))['data'], 'id'));

        // Blocks in either direction hide the company's rounds.
        $this->block($owner, $investor);
        $this->assertSame([], $this->ask(new SearchOpportunities($investor->id))['data']);
        $this->assertViolation(404, fn () => $this->ask(new GetOpportunity($published, $investor->id)));

        // Moderation hides it from everyone but the company and staff.
        $this->bus()->dispatch(new ModerateOpportunity($published, $this->admin()->id, true, 'Misleading claims'));
        $this->assertViolation(404, fn () => $this->ask(new GetOpportunity($published, $member->id)));
        $this->assertTrue($this->ask(new GetOpportunity($published, $owner->id))['is_hidden']);
        $this->assertCount(1, $this->recordedEvents('investment.opportunity.moderated.v1'));
        $this->assertDatabaseHas('investment_activity', ['opportunity_id' => $published, 'action' => 'moderation.hidden']);
    }

    public function test_search_filters(): void
    {
        $a = $this->roundFor($this->voter('A'), ['instrument' => 'debt'], profile: ['legal_name' => 'Agro Debt SA', 'region' => 'west']);
        $b = $this->roundFor($this->voter('B'), ['title' => 'Solar mini-grids', 'amount_sought_minor' => 10_000_000, 'min_ticket_minor' => null, 'use_of_funds' => []], profile: ['legal_name' => 'Sun SA', 'region' => 'littoral'], sectors: ['energy']);
        $investor = $this->investor();

        $ids = fn (array $f) => array_column($this->ask(new SearchOpportunities($investor->id, $f))['data'], 'id');
        $this->assertSame([$a], $ids(['instrument' => 'debt']));
        $this->assertSame([$b], $ids(['sector' => 'energy']));
        $this->assertSame([$a], $ids(['region' => 'west']));
        $this->assertSame([$b], $ids(['q' => 'solar']));
        $this->assertSame([$a], $ids(['q' => 'agro debt']));
        $this->assertSame([$b], $ids(['max_amount' => 20_000_000]));
        $this->assertSame([$b, $a], $ids([]));
    }

    public function test_company_staff_open_only_data_room_documents_flagged_for_staff(): void
    {
        Storage::fake('local');
        $owner = $this->voter('Owner');
        $id = $this->roundFor($owner);
        $pdf = tempnam(sys_get_temp_dir(), 'pdf');
        file_put_contents($pdf, "%PDF-1.4\n1 0 obj<<>>endobj\ntrailer<<>>\n%%EOF");
        $confidential = $this->bus()->dispatch(new UploadOpportunityDocument($id, $owner->id, 'financial_statements', $pdf, 'audited.pdf'));
        $shared = $this->bus()->dispatch(new UploadOpportunityDocument($id, $owner->id, 'pitch_deck', $pdf, 'deck.pdf', staffVisible: true));

        $staff = $this->voter('Staff');
        $this->bus()->dispatch(new AddCompanyMember(DB::table('company_members')->where('user_id', $owner->id)->value('company_id'), $owner->id, $staff->email, 'staff'));

        $this->assertViolation(404, fn () => $this->bus()->dispatch(new OpenDataRoomDocument($confidential, $staff->id)));
        $this->assertSame('deck.pdf', $this->bus()->dispatch(new OpenDataRoomDocument($shared, $staff->id))['name']);
        $this->assertSame('audited.pdf', $this->bus()->dispatch(new OpenDataRoomDocument($confidential, $owner->id))['name']);

        // The owner/admin can change the flag per document.
        $this->bus()->dispatch(new \Application\Investment\Commands\SetDocumentStaffVisibility($confidential, $owner->id, true));
        $this->assertSame('audited.pdf', $this->bus()->dispatch(new OpenDataRoomDocument($confidential, $staff->id))['name']);
        $this->assertViolation(403, fn () => $this->bus()->dispatch(new \Application\Investment\Commands\SetDocumentStaffVisibility($shared, $staff->id, false)));
    }

    public function test_interest_access_request_grant_and_logged_data_room(): void
    {
        Storage::fake('local');
        $owner = $this->voter('Owner');
        $id = $this->roundFor($owner);
        $pdf = tempnam(sys_get_temp_dir(), 'pdf');
        file_put_contents($pdf, "%PDF-1.4\n1 0 obj<<>>endobj\ntrailer<<>>\n%%EOF");
        $docId = $this->bus()->dispatch(new UploadOpportunityDocument($id, $owner->id, 'pitch_deck', $pdf, 'deck.pdf'));

        $investor = $this->investor();
        $detail = $this->ask(new GetOpportunity($id, $investor->id));
        $this->assertSame(1, $detail['documents']['count'], 'documents are private until access is granted');
        $this->assertViolation(404, fn () => $this->bus()->dispatch(new OpenDataRoomDocument($docId, $investor->id)));

        // Only verified investors express interest.
        $member = $this->voter('Member');
        $this->companyFor($member, ['legal_name' => 'Other SARL']);
        $this->assertViolation(403, fn () => $this->bus()->dispatch(new ExpressInterest($id, $member->id, true)));

        $interestId = $this->bus()->dispatch(new ExpressInterest($id, $investor->id, true, 10_000_000, 'Keen'));
        $event = $this->recordedEvents('investment.interest.expressed.v1')[0];
        $this->assertSame($investor->id, $event['payload']['member_id']);
        $this->assertTrue($event['payload']['wants_documents']);

        // Another investor cannot see this interest; the company sees it with the investor.
        $other = $this->investor('Other');
        $this->assertSame([], $this->ask(new ListInterests($other->id, $id)));
        $this->assertSame('Investor Capital', $this->ask(new ListInterests($owner->id, $id))[0]['investor']['organisation']);
        $this->assertViolation(404, fn () => $this->bus()->dispatch(new DecideDataRoomAccess($interestId, $other->id, true)));

        $this->bus()->dispatch(new DecideDataRoomAccess($interestId, $owner->id, true));
        $this->assertCount(1, $this->recordedEvents('investment.access.granted.v1'));

        $file = $this->bus()->dispatch(new OpenDataRoomDocument($docId, $investor->id));
        $this->assertSame('deck.pdf', $file['name']);
        $this->assertDatabaseHas('investment_activity', ['opportunity_id' => $id, 'actor_id' => $investor->id, 'action' => 'document.downloaded', 'subject_id' => $docId]);
        $this->assertSame('deck.pdf', $this->ask(new GetOpportunity($id, $investor->id))['documents'][0]['name']);

        $this->assertViolation(404, fn () => $this->bus()->dispatch(new OpenDataRoomDocument($docId, $other->id)));

        // Declining revokes access.
        $this->bus()->dispatch(new DecideDataRoomAccess($interestId, $owner->id, false));
        $this->assertViolation(404, fn () => $this->bus()->dispatch(new OpenDataRoomDocument($docId, $investor->id)));
        $this->assertDatabaseHas('investment_activity', ['action' => 'access.declined', 'subject_id' => $interestId]);
    }

    public function test_investor_application_and_admin_review(): void
    {
        $user = User::factory()->create();
        $this->bus()->dispatch(new ApplyAsInvestor($user->id, 'fund', 'Douala Capital', 'Seed fund'));
        $this->assertDatabaseHas('investor_profiles', ['user_id' => $user->id, 'status' => 'pending']);

        $this->assertViolation(403, fn () => $this->bus()->dispatch(new ReviewInvestor($user->id, $this->voter()->id, true)));

        $this->bus()->dispatch(new ReviewInvestor($user->id, $this->admin()->id, true));
        $this->assertDatabaseHas('investor_profiles', ['user_id' => $user->id, 'status' => 'approved']);
        $this->assertCount(1, $this->recordedEvents('investment.investor.reviewed.v1'));
        $this->assertDatabaseHas('investment_activity', ['action' => 'investor.approved', 'subject_id' => $user->id]);

        $this->bus()->dispatch(new ApplyAsInvestor($user->id, 'fund', 'Renamed Capital'));
        $this->assertDatabaseHas('investor_profiles', ['user_id' => $user->id, 'status' => 'approved', 'organisation' => 'Renamed Capital']);
    }
}

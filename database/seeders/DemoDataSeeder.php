<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Models\IdentityVerification;
use App\Models\MemberProfile;
use App\Models\User;
use Application\Accounting\Commands\PostManualEntry;
use Application\Benefits\Commands\ClaimBenefit;
use Application\Benefits\Commands\RedeemVoucher;
use Application\Companies\Commands\RegisterCompany;
use Application\Dues\Commands\IssueDuesInvoices;
use Application\Dues\Commands\PayDuesInvoice;
use Application\Fees\Commands\CreatePrintRequest;
use Application\Fees\Commands\PayRegistrationInvoice;
use Application\Governance\Proposals\Commands\CreateProposal;
use Application\Governance\Proposals\Commands\SupportProposal;
use Application\Investment\Commands\ApplyAsInvestor;
use Application\Investment\Commands\ChangeOpportunityStatus as ChangeRoundStatus;
use Application\Investment\Commands\ExpressInterest;
use Application\Investment\Commands\ReviewInvestor;
use Application\Investment\Commands\SaveFinancialReport;
use Application\Investment\Commands\SaveOpportunity;
use Application\Investment\Commands\SubmitFinancialReport;
use Application\Membership\Actions\ApplyForMembership;
use Application\Membership\Actions\ApproveMembershipApplication;
use Application\Membership\DataTransferObjects\MembershipApplicationPayload;
use Application\Network\Opportunities\Commands\AdvanceDealStage;
use Application\Network\Opportunities\Commands\CreateDeal;
use Application\Network\Opportunities\Commands\CreateOpportunity;
use Application\Network\Opportunities\Commands\RespondToOpportunity;
use Application\Payments\Commands\ConfirmPayment;
use Application\Petitions\Commands\ClosePetition;
use Application\Petitions\Commands\CreatePetition;
use Application\Petitions\Commands\ModeratePetition;
use Application\Petitions\Commands\SignPetition;
use Application\Projects\Commands\ChangeProjectStatus;
use Application\Projects\Commands\ContributeToProject;
use Application\Projects\Commands\DefineProjectKpi;
use Application\Projects\Commands\PublishProjectUpdate;
use Application\Projects\Commands\RecordBeneficiaries;
use Application\Projects\Commands\RecordKpiReading;
use Application\Projects\Commands\RecordManualContribution;
use Application\Projects\Commands\RecordProjectExpense;
use Application\Projects\Commands\UpdateProjectFunding;
use Application\RevenueSharing\Commands\RecordSettlement;
use Barryvdh\DomPDF\Facade\Pdf;
use Domain\Membership\ValueObjects\MembershipApplicationStatus;
use Domain\Payments\Gateway\ProviderStatus;
use Domain\Projects\ProgrammeFileRules;
use Domain\Projects\ProjectStatus;
use Domain\Shared\ValueObjects\EmailAddress;
use Domain\Shared\ValueObjects\Slug;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Infrastructure\Benefits\Models\Benefit;
use Infrastructure\Benefits\Models\BenefitPartner;
use Infrastructure\Payments\FakeGateway;
use Infrastructure\Projects\Models\FundedProject;
use Infrastructure\Projects\Models\ProgrammeFile;
use Infrastructure\Projects\Models\ProjectBeneficiaryReport;
use Shared\Bus\CommandBus;

/**
 * DEMO/SEED-ONLY data for every ERP module, so a fresh install shows populated pages:
 * companies, an investment round with an investor, financial reports, dues paid by mobile
 * money (FakeGateway), a print request, proposals, a petition with a certificate, benefits
 * and a redeemed voucher, opportunities and a deal, a funded project with contributions,
 * expenses and KPIs, ledger entries and revenue-share allocations plus a settlement.
 *
 * Every write goes through the real command bus, so events, the ledger and analytics are
 * produced exactly as in production. Idempotent: a second run detects the demo owner and stops.
 * NEVER run against production (it uses the fake payment gateway and known passwords).
 *
 *   Finance admin   admin@fecapme.example / admin-password (is_finance)
 *   Company owner   demo.owner@fecapme.example / member-password
 *   Investor        demo.investor@fecapme.example / member-password
 *   Member          demo.member@fecapme.example / member-password
 *   Opesware        demo.operator@fecapme.example / member-password
 *   Benefit partner demo.partner@fecapme.example / member-password
 */
final class DemoDataSeeder extends Seeder
{
    public const OWNER_EMAIL = 'demo.owner@fecapme.example';

    private const PASSWORD = 'member-password';

    private CommandBus $bus;

    public function run(CommandBus $bus): void
    {
        if (app()->environment('production')) {
            $this->command?->warn('DemoDataSeeder refuses to run in production.');

            return;
        }
        $this->programme();

        if (User::query()->where('email', self::OWNER_EMAIL)->exists()) {
            $this->command?->info('Demo data already present; nothing to do.');

            return;
        }

        // The seeder acts as staff programmatically; admin 2FA is a login-time control, so it is
        // relaxed for this process only and restored afterwards. Queued listeners run inline so the
        // outbox chain (payment -> dues/projects -> ledger/revenue share/analytics) completes here.
        $previous = [config('auth.require_admin_two_factor'), config('queue.default')];
        config(['auth.require_admin_two_factor' => false, 'queue.default' => 'sync']);

        try {
            $this->seedAll($bus);
        } finally {
            config(['auth.require_admin_two_factor' => $previous[0], 'queue.default' => $previous[1]]);
            Auth::guard()->forgetUser();
        }

        $this->command?->info('Demo data seeded. Log in as '.self::OWNER_EMAIL.' / '.self::PASSWORD.' or admin@fecapme.example.');
    }

    private function seedAll(CommandBus $bus): void
    {
        $this->bus = $bus;
        $this->baseline();
        config(['payments.default' => 'fake', 'payments.channels' => ['mtn_momo' => null, 'orange_money' => null]]);

        $admin = User::query()->where('email', 'admin@fecapme.example')->firstOrFail();
        $admin->forceFill(['is_admin' => true, 'is_finance' => true])->save();

        $owner = $this->member('Amina Nkodo', self::OWNER_EMAIL, 'standard-company', 'Douala');
        $investor = $this->member('Paul Ekane', 'demo.investor@fecapme.example', 'institutional-partner', 'Yaounde');
        $member = $this->member('Clarisse Mbarga', 'demo.member@fecapme.example', 'standard-company', 'Bafoussam');
        $operator = $this->user('Opesware Operator', 'demo.operator@fecapme.example');

        $companyId = $this->companies($owner, $member);
        $this->investment($owner, $investor, $admin);
        $this->dues($owner, $member);
        $this->printing($member);
        $this->proposals($owner, $member, $investor);
        $this->petitions($owner, $member, $investor, $admin);
        $this->benefits($member, $admin);
        $this->opportunities($owner, $member);
        $this->projects($admin, $member, $companyId);
        $this->relay();
        $this->accounting($admin);
        $this->revenueShare($admin, $operator);
        $this->relay();
    }

    /** Reference data the demo depends on (tiers, sectors, plans, admin). */
    private function baseline(): void
    {
        if (DB::table('membership_tiers')->doesntExist()) {
            $this->call(DatabaseSeeder::class);
        }
        if (DB::table('membership_plans')->doesntExist()) {
            $this->call(MembershipPlanSeeder::class);
        }
        $this->call(AdminUserSeeder::class);
    }

    private function as(User $user): void
    {
        Auth::guard()->setUser($user);
    }

    private function user(string $name, string $email): User
    {
        return User::query()->firstOrCreate(['email' => $email], [
            'name' => $name, 'password' => Hash::make(self::PASSWORD), 'email_verified_at' => now(),
        ]);
    }

    /** An approved, identity-verified member with a complete network profile. */
    private function member(string $name, string $email, string $tier, string $city): User
    {
        $user = $this->user($name, $email);
        $application = app(ApplyForMembership::class)(new MembershipApplicationPayload(
            tier: Slug::fromString($tier),
            name: $name,
            organisation: $name.' Holdings',
            email: EmailAddress::fromString($email),
            phone: '+237 6 77 00 00 00',
            country: 'Cameroon',
            statement: 'We would like to join the federation to grow our business network across the region.',
        ));
        $application->transitionTo(MembershipApplicationStatus::UnderReview);
        app(ApproveMembershipApplication::class)($application);

        IdentityVerification::factory()->approved()->create(['user_id' => $user->id]);
        MemberProfile::factory()->complete()->create([
            'user_id' => $user->id, 'display_name' => $name, 'city' => $city, 'country' => 'Cameroon',
        ]);
        $this->payRegistration($user);

        return $user->fresh();
    }

    /** Demo members have paid their one-time registration fee (10 000 FCFA) by mobile money. */
    private function payRegistration(User $user): void
    {
        $this->relay();
        $invoice = DB::table('registration_invoices')->where('status', 'issued')
            ->where(fn ($q) => $q->where('user_id', $user->id)->orWhere('email', mb_strtolower((string) $user->email)))
            ->first();
        if ($invoice === null) {
            return;
        }

        $this->as($user);
        $this->bus->dispatch(new PayRegistrationInvoice($user->id, (int) $invoice->id, '+237677000002', 'mtn_momo', 'demo-registration-'.$invoice->id));
        $this->settle((string) DB::table('registration_invoices')->where('id', $invoice->id)->value('intent_id'));
    }

    private function companies(User $owner, User $member): int
    {
        $sector = (string) DB::table('sectors')->orderBy('id')->value('slug');

        $this->as($owner);
        $companyId = (int) $this->bus->dispatch(new RegisterCompany($owner->id, [
            'legal_name' => 'Nkodo Agro-Industries SARL', 'trade_name' => 'Nkodo Agro', 'region' => 'littoral', 'city' => 'Douala',
            'description' => 'Cassava and plantain processing for regional retail and export.',
        ], [$sector]));

        $this->as($member);
        $this->bus->dispatch(new RegisterCompany($member->id, [
            'legal_name' => 'Mbarga Logistique SA', 'region' => 'west', 'city' => 'Bafoussam',
            'description' => 'Cold-chain trucking between the West region and the port of Douala.',
        ], [$sector]));

        return $companyId;
    }

    private function investment(User $owner, User $investor, User $admin): void
    {
        $this->as($owner);
        foreach ([2023 => [180_000_000, 9_000_000, 18], 2024 => [240_000_000, 14_000_000, 22], 2025 => [310_000_000, 21_000_000, 27]] as $year => [$revenue, $profit, $staff]) {
            $this->bus->dispatch(new SaveFinancialReport($owner->id, $year, [
                'revenue_minor' => $revenue, 'net_profit_minor' => $profit, 'employees' => $staff,
            ]));
            $this->bus->dispatch(new SubmitFinancialReport($owner->id, $year));
        }

        $round = (int) $this->bus->dispatch(new SaveOpportunity($owner->id, [
            'title' => 'Second cassava processing line in Douala',
            'summary' => 'Doubling capacity to serve two national retail chains.',
            'amount_sought_minor' => 50_000_000,
            'min_ticket_minor' => 5_000_000,
            'instrument' => 'equity',
            'stage' => 'growth',
            'use_of_funds' => [['label' => 'Machinery', 'amount_minor' => 30_000_000], ['label' => 'Working capital', 'amount_minor' => 20_000_000]],
            'traction' => ['revenue_band' => '250m_1b', 'employees' => 27, 'milestones' => [['title' => 'ISO 22000', 'date' => '2025-03-01']], 'awards' => ['Best SME 2024']],
            'team' => [['name' => 'Amina Nkodo', 'role' => 'CEO']],
        ]));
        $this->bus->dispatch(new ChangeRoundStatus($round, $owner->id, 'published'));

        $this->as($investor);
        $this->bus->dispatch(new ApplyAsInvestor($investor->id, 'individual', 'Ekane Capital', 'Angel investor in agri-food SMEs.'));
        $this->as($admin);
        $this->bus->dispatch(new ReviewInvestor($investor->id, $admin->id, true, 'Demo approval'));
        $this->as($investor);
        $this->bus->dispatch(new ExpressInterest($round, $investor->id, true, 10_000_000, 'Interested in leading the round.'));
    }

    private function dues(User $owner, User $member): void
    {
        $year = (int) now()->year;
        DB::table('dues_schedules')->insertOrIgnore([
            'tier_slug' => 'standard-company', 'year' => $year, 'amount_minor' => 50_000, 'currency' => 'XAF',
            'due_date' => now()->endOfYear()->toDateString(), 'grace_days' => 30, 'created_at' => now(), 'updated_at' => now(),
        ]);
        $this->bus->dispatch(new IssueDuesInvoices($year));

        // The owner pays by mobile money; the member's invoice stays open.
        $invoice = DB::table('dues_invoices')->where('user_id', $owner->id)->first();
        if ($invoice !== null) {
            $this->as($owner);
            $this->bus->dispatch(new PayDuesInvoice($owner->id, (int) $invoice->id, '+237677000001', 'mtn_momo', 'demo-dues-'.$invoice->id));
            $this->settle((string) DB::table('dues_invoices')->where('id', $invoice->id)->value('intent_id'));
        }
    }

    private function printing(User $member): void
    {
        $this->as($member);
        $this->bus->dispatch(new CreatePrintRequest(
            $member->id, 'membership_card', null, 'card_print', 'pickup', null, null, '+237699000002', 'orange_money', 'demo-print-'.$member->id,
        ));
        $intent = DB::table('print_requests')->where('user_id', $member->id)->value('intent_id');
        if ($intent !== null) {
            $this->settle((string) $intent);
        }
    }

    private function proposals(User $owner, User $member, User $investor): void
    {
        $this->as($member);
        $id = (int) $this->bus->dispatch(new CreateProposal($member->id, [
            'title' => 'Lower port handling fees for SMEs',
            'problem' => 'Port handling fees make small exporters uncompetitive in the region.',
            'proposed_change' => 'Advocate a reduced fee band for members exporting under 10 containers a month.',
            'rationale' => 'Comparable ports already offer such bands.',
            'category' => 'advocacy',
            'sector' => 'Logistics',
        ], submit: true));
        foreach ([$owner, $investor] as $supporter) {
            $this->as($supporter);
            $this->bus->dispatch(new SupportProposal($id, $supporter->id));
        }
    }

    private function petitions(User $owner, User $member, User $investor, User $admin): void
    {
        $this->as($owner);
        $id = (int) $this->bus->dispatch(new CreatePetition(
            $owner->id,
            'Faster VAT refunds for exporting SMEs',
            'VAT credits take more than a year to be refunded to small exporters.',
            'Refund export VAT credits within 90 days, as the finance law requires.',
            'Ministry of Finance',
            null,
            2,
            now()->addDays(20)->toIso8601String(),
        ));
        $this->as($admin);
        $this->bus->dispatch(new ModeratePetition($id, $admin->id, true));
        foreach ([$member, $investor] as $signer) {
            $this->as($signer);
            $this->bus->dispatch(new SignPetition($id, $signer->id, 'Director'));
        }
        // Closing a petition that met its goal issues the signed PDF certificate.
        $this->bus->dispatch(new ClosePetition($id, null));
    }

    private function benefits(User $member, User $admin): void
    {
        // The partner's counter clerk logs in to /partner/vouchers/redeem.
        $clerk = $this->user('Transit Counter', 'demo.partner@fecapme.example');
        $partner = BenefitPartner::query()->firstOrCreate(['slug' => 'demo-transit'], ['name' => 'Douala Transit Services', 'is_active' => true, 'user_id' => $clerk->id]);
        $benefit = Benefit::query()->firstOrCreate(['slug' => 'demo-freight-discount'], [
            'partner_id' => $partner->id, 'title' => '5 000 FCFA off your next container clearance', 'category' => 'logistics',
            'summary' => 'Members save on customs clearance at the port of Douala.', 'kind' => 'discount_fixed', 'value' => 5000,
            'currency' => 'XAF', 'min_tier_rank' => 1, 'status' => 'published',
        ]);

        $this->as($member);
        $this->bus->dispatch(new ClaimBenefit($benefit->id, $member->id));
        $code = DB::table('benefit_vouchers')->where('benefit_id', $benefit->id)->where('user_id', $member->id)->value('code');
        if ($code !== null) {
            $this->as($admin);
            $this->bus->dispatch(new RedeemVoucher((string) $code, $admin->id, 'Demo redemption at the counter'));
        }
    }

    private function opportunities(User $owner, User $member): void
    {
        $this->as($owner);
        $id = (int) $this->bus->dispatch(new CreateOpportunity(
            $owner->id, 'buy', 'Refrigerated transport Douala - Bafoussam',
            'We need weekly refrigerated trucking for processed cassava products between Douala and Bafoussam.',
            ['energy-natural-resources'], ['producer'], 'Cameroon', 1_000_000, 5_000_000,
        ));
        $this->as($member);
        $this->bus->dispatch(new RespondToOpportunity($id, $member->id, 'Our cold-chain fleet runs this route twice a week. Happy to quote.'));

        $this->as($owner);
        $slug = (string) DB::table('member_profiles')->where('user_id', $member->id)->value('slug');
        $deal = (int) $this->bus->dispatch(new CreateDeal($owner->id, $slug, 'Cold-chain contract 2026', 3_000_000, 'XAF', $id));
        $this->bus->dispatch(new AdvanceDealStage($deal, $owner->id, 'negotiating'));
    }

    private function projects(User $admin, User $member, int $companyId): void
    {
        $projectId = (int) DB::table('projects')->where('slug', '!=', self::PROGRAMME_SLUG)->orderBy('id')->value('id');
        if ($projectId === 0) {
            return;
        }

        $this->as($admin);
        $this->bus->dispatch(new UpdateProjectFunding($admin->id, $projectId, 2_000_000, 'XAF', now()->subMonth()->toDateString(), now()->addMonths(6)->toDateString(), 'littoral', 'Training 200 young women in food processing.', true));
        $this->bus->dispatch(new ChangeProjectStatus($admin->id, $projectId, 'fundraising'));
        $this->bus->dispatch(new RecordManualContribution($admin->id, $projectId, 500_000, 'grant', 'Regional development fund', false));

        $this->as($member);
        $this->bus->dispatch(new ContributeToProject($projectId, $member->id, 25_000, '+237677000003', 'mtn_momo', 'Clarisse M.', false, 'demo-contrib-'.$member->id));
        $intent = DB::table('payment_intents')->where('purpose', 'project_contribution')->where('payer_user_id', $member->id)->value('id');
        if ($intent !== null) {
            $this->settle((string) $intent);
        }

        $this->as($admin);
        $this->bus->dispatch(new RecordProjectExpense($admin->id, $projectId, 150_000, 'equipment', 'Douala Equipements', 'Two industrial cassava graters', now()->toDateString(), null));
        $kpi = (int) $this->bus->dispatch(new DefineProjectKpi($admin->id, $projectId, 'Women trained', 'people', 0, 200));
        $this->bus->dispatch(new RecordKpiReading($admin->id, $kpi, 64, now()->toDateString()));
        $this->bus->dispatch(new RecordBeneficiaries($admin->id, $projectId, 'women_led', 'Women-led businesses trained', 200, 64));
        $this->bus->dispatch(new PublishProjectUpdate($admin->id, $projectId, 'First cohort graduated', 'Sixty-four trainees completed the first module in Douala.'));
    }

    public const PROGRAMME_SLUG = 'appui-au-financement-des-pme';

    /**
     * The "Appui au Financement des PME" programme page (/projects/appui-au-financement-des-pme).
     * Idempotent: runs on every seed, keyed by slug. Documents have no file yet (no download link);
     * partner entries are text badges (official logos need the partners' permission).
     */
    public function programme(): void
    {
        $project = FundedProject::query()->firstOrNew(['slug' => self::PROGRAMME_SLUG]);
        $project->forceFill([
            'icon' => 'chart-column',
            'title' => 'Appui au Financement des PME',
            'sector' => 'Finance & Investissement',
            'position' => $project->position ?? 0,
            'summary' => 'Un programme structurant pour faciliter l’accès des PME camerounaises aux financements adaptés et renforcer leurs capacités de préparation, de gestion et de suivi de projets.',
            'body' => 'Le programme d’Appui au Financement des PME vise à améliorer l’accès des petites et moyennes entreprises camerounaises à des sources de financement locales et internationales, à travers un accompagnement technique, le renforcement des capacités et la mise en relation avec des partenaires financiers.',
            'status' => $project->exists && $project->status !== ProjectStatus::Draft ? $project->status : ProjectStatus::InProgress,
            'is_public' => true,
            'region' => 'National',
            'start_date' => '2023-03-15',
            'end_date' => '2028-12-31',
            'tagline' => 'Accès au financement • Accompagnement • Partenariats',
            'features' => [
                ['icon' => 'target', 'title' => 'Accès aux financements', 'text' => 'Faciliter la mise en relation avec des institutions financières'],
                ['icon' => 'settings', 'title' => 'Renforcement des capacités', 'text' => 'Formation et coaching en montage de projets'],
                ['icon' => 'handshake', 'title' => 'Partenariats stratégiques', 'text' => 'Collaboration avec des banques, des fonds et des bailleurs'],
                ['icon' => 'chart-column', 'title' => 'Suivi et impact', 'text' => 'Suivi des projets financés et mesure des résultats'],
            ],
            'objectives' => [
                ['icon' => 'target', 'title' => 'Améliorer l’accès au crédit des PME'],
                ['icon' => 'settings', 'title' => 'Renforcer les capacités de montage et de gestion de projets'],
                ['icon' => 'lightbulb', 'title' => 'Promouvoir des instruments de financement innovants (digital, vert, etc.)'],
            ],
            'activities' => [
                ['icon' => 'presentation', 'title' => 'Sessions de formation et ateliers sur le financement', 'text' => 'Renforcement des capacités des dirigeants de PME.'],
                ['icon' => 'handshake', 'title' => 'Mise en relation avec des institutions financières', 'text' => 'Forums, rencontres B2B et plateformes de mise en relation.'],
                ['icon' => 'file-text', 'title' => 'Appui à la préparation de dossiers de financement', 'text' => 'Assistance technique et revue des plans d’affaires.'],
                ['icon' => 'chart-column', 'title' => 'Suivi des projets financés', 'text' => 'Accompagnement post-financement et évaluation d’impact.'],
            ],
            // Partners, documents, brochure and poster are uploaded programme files (see programmeFiles()).
            'partners' => null,
            'faq' => [
                ['question' => 'Qui peut postuler au programme ?', 'answer' => 'Les PME camerounaises, membres ou non de la FECAPME, porteuses d’un projet de développement.'],
                ['question' => 'Le programme accorde-t-il directement des prêts ?', 'answer' => 'Non : il prépare les dossiers et met les PME en relation avec des institutions financières partenaires.'],
            ],
            'documents' => null,
            'video_url' => $project->video_url,
            'video_poster' => null,
            'brochure_path' => null,
            'launch_date' => '2023-03-15',
            'duration' => '2023 – 2028',
            'zone' => 'National',
            'target_audience' => 'PME membres et non membres',
            'contact_email' => 'programmes@fecapme.cm',
        ])->save();

        ProjectBeneficiaryReport::query()->updateOrCreate(
            ['project_id' => $project->id, 'category' => 'smes', 'label' => ''],
            ['planned' => 500, 'actual' => 120],
        );

        $this->programmeFiles($project);
    }

    /**
     * Demo programme files on the documents disk: a dompdf brochure, three documents, a video
     * poster and five partners with generated logos. Idempotent (keyed by kind + title) and
     * safe on existing data: a missing stored file is regenerated.
     */
    public function programmeFiles(FundedProject $project): void
    {
        $disk = (string) config('filesystems.documents_disk', 'local');
        $put = function (string $kind, string $title, string $bytes, string $mime, string $ext, ?string $url = null) use ($project, $disk): void {
            $row = ProgrammeFile::query()->firstOrNew(['project_id' => $project->id, 'kind' => $kind, 'title' => $title]);
            if ($row->exists && $row->hasFile() && Storage::disk($disk)->exists((string) $row->path)) {
                return;
            }
            $path = 'programmes/'.$project->id.'/'.$kind.'-demo-'.Str::slug($title).'.'.$ext;
            Storage::disk($disk)->put($path, $bytes);
            $row->forceFill([
                'disk' => $disk, 'path' => $path, 'mime' => $mime, 'size' => strlen($bytes),
                'original_name' => basename($path), 'partner_url' => $url,
                'position' => $row->position ?? ((int) ProgrammeFile::query()->where('project_id', $project->id)->where('kind', $kind)->max('position') + 1),
            ])->save();
        };
        $pdf = fn (string $title, string $body): string => Pdf::loadHTML(
            '<html><head><meta charset="utf-8"><style>body{font-family:DejaVu Sans,sans-serif;color:#00231D}h1{color:#003726;font-size:22px;border-bottom:3px solid #CD911A;padding-bottom:6px}p{font-size:12px;line-height:1.5}</style></head><body>'
            .'<h1>'.e($title).'</h1><p><strong>'.e($project->title).'</strong></p><p>'.e($body).'</p>'
            .'<p>Document de démonstration — FECAPME. À remplacer par le document officiel.</p></body></html>'
        )->setPaper('a4')->output();

        $put(ProgrammeFileRules::BROCHURE, 'Brochure du programme', $pdf('Brochure du programme', (string) $project->summary), 'application/pdf', 'pdf');
        foreach ([
            'Note de cadrage du programme' => 'Objectifs, périmètre, gouvernance et calendrier du programme.',
            'Guide du porteur de projet' => 'Étapes de préparation d’un dossier de financement et pièces à fournir.',
            'Formulaire de demande de soutien' => 'Formulaire à compléter par la PME candidate.',
        ] as $title => $body) {
            $put(ProgrammeFileRules::DOCUMENT, $title, $pdf($title, $body), 'application/pdf', 'pdf');
        }

        $poster = public_path('images/fx/programmes/programme-video.webp');
        if (is_file($poster)) {
            $put(ProgrammeFileRules::POSTER, 'Affiche vidéo', (string) file_get_contents($poster), 'image/webp', 'webp');
        }

        foreach (['BICEC' => 'https://www.bicec.com', 'AFD' => 'https://www.afd.fr', 'BAD' => 'https://www.afdb.org', 'IFC' => 'https://www.ifc.org', 'PROPARCO' => 'https://www.proparco.fr'] as $name => $url) {
            $logo = $this->demoLogo($name);
            if ($logo === null) {
                ProgrammeFile::query()->firstOrCreate(
                    ['project_id' => $project->id, 'kind' => ProgrammeFileRules::PARTNER, 'title' => $name],
                    ['partner_url' => $url, 'position' => (int) ProgrammeFile::query()->where('project_id', $project->id)->where('kind', ProgrammeFileRules::PARTNER)->max('position') + 1],
                );
            } else {
                $put(ProgrammeFileRules::PARTNER, $name, $logo, 'image/png', 'png', $url);
            }
        }
    }

    /** A plain text-on-white PNG standing in for a partner logo (null without GD). */
    private function demoLogo(string $name): ?string
    {
        if (! extension_loaded('gd')) {
            return null;
        }
        $img = imagecreatetruecolor(240, 96);
        imagefill($img, 0, 0, (int) imagecolorallocate($img, 255, 255, 255));
        $ink = (int) imagecolorallocate($img, 0, 55, 38);
        imagerectangle($img, 0, 0, 239, 95, (int) imagecolorallocate($img, 205, 145, 26));
        $font = 5;
        $x = (int) ((240 - imagefontwidth($font) * strlen($name)) / 2);
        imagestring($img, $font, max(4, $x), 40, $name, $ink);
        ob_start();
        imagepng($img);

        return (string) ob_get_clean();
    }

    private function accounting(User $admin): void
    {
        $this->as($admin);
        $bank = (string) config('accounting.map.'.config('accounting.chart', 'syscohada').'.bank', '5210');
        $equity = (string) config('accounting.map.'.config('accounting.chart', 'syscohada').'.opening_equity', '1010');
        $this->bus->dispatch(new PostManualEntry($admin->id, 'OD', now()->startOfYear()->toDateString(), 'Opening bank balance (demo)', [
            ['account_code' => $bank, 'debit_minor' => 2_000_000, 'credit_minor' => 0],
            ['account_code' => $equity, 'debit_minor' => 0, 'credit_minor' => 2_000_000],
        ], 'XAF', 'DEMO-OPEN'));
    }

    private function revenueShare(User $admin, User $operator): void
    {
        $opesware = DB::table('revenue_beneficiaries')->where('code', 'opesware')->value('id');
        if ($opesware !== null) {
            DB::table('revenue_share_operators')->insertOrIgnore([
                'user_id' => $operator->id, 'beneficiary_id' => $opesware, 'created_at' => now(), 'updated_at' => now(),
            ]);
        }

        $owed = $opesware === null ? 0 : (int) DB::table('revenue_allocations')->where('beneficiary_id', $opesware)->sum('amount_minor');
        if ($owed > 0) {
            $this->as($admin);
            $this->bus->dispatch(new RecordSettlement($admin->id, 'opesware', min($owed, 10_000), now()->toDateString(), 'VIR-DEMO-001', 'mtn'));
        }
    }

    /** The payer approves on the phone; the provider confirms. */
    private function settle(string $intentId): void
    {
        $reference = DB::table('payment_intents')->where('id', $intentId)->value('provider_reference');
        if ($reference === null) {
            return;
        }
        FakeGateway::settle((string) $reference, ProviderStatus::SUCCEEDED);
        $this->bus->dispatch(new ConfirmPayment($intentId));
        $this->relay();
    }

    /** Publish outbox events to every context (what the scheduler does each minute). */
    private function relay(): void
    {
        for ($i = 0; $i < 3; $i++) {
            Artisan::call('outbox:relay');
        }
    }
}

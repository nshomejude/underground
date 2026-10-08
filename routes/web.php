<?php

use App\Http\Controllers\AboutController;
use App\Http\Controllers\AccountApplicationsController;
use App\Http\Controllers\AccountCardController;
use App\Http\Controllers\AccountCertificateController;
use App\Http\Controllers\AccountController;
use App\Http\Controllers\AccountDocumentsController;
use App\Http\Controllers\AccountSecurityController;
use App\Http\Controllers\AccountSettingsController;
use App\Http\Controllers\AccountWelcomeLetterController;
use App\Http\Controllers\AdhesionController;
use App\Http\Controllers\Admin\AdminDashboardController;
use App\Http\Controllers\Admin\ApplicationReviewController;
use App\Http\Controllers\Admin\CapabilityAdminController;
use App\Http\Controllers\Admin\CertificateSignatureAdminController;
use App\Http\Controllers\Admin\EngagementModelAdminController;
use App\Http\Controllers\Admin\EventAdminController;
use App\Http\Controllers\Admin\InquiryReviewController;
use App\Http\Controllers\Admin\InsightAdminController;
use App\Http\Controllers\Admin\MemberAdminController;
use App\Http\Controllers\Admin\MediaLibraryAdminController;
use App\Http\Controllers\Admin\MembershipTierAdminController;
use App\Http\Controllers\Admin\MetricAdminController;
use App\Http\Controllers\Admin\NarrativeAdminController;
use App\Http\Controllers\Admin\PartnerCategoryAdminController;
use App\Http\Controllers\Admin\PillarAdminController;
use App\Http\Controllers\Admin\PortfolioEngagementAdminController;
use App\Http\Controllers\Admin\ProjectAdminController;
use App\Http\Controllers\Admin\PublicStatisticsAdminController;
use App\Http\Controllers\Admin\SectorAdminController;
use App\Http\Controllers\Admin\SiteSettingAdminController;
use App\Http\Controllers\Admin\TeamMemberAdminController;
use App\Http\Controllers\Admin\UserAdminController;
use App\Http\Controllers\Auth\EmailVerificationController;
use App\Http\Controllers\Auth\ForgotPasswordController;
use App\Http\Controllers\Auth\LoginController;
use App\Http\Controllers\Auth\LogoutController;
use App\Http\Controllers\Auth\RegisterController;
use App\Http\Controllers\Auth\ResetPasswordController;
use App\Http\Controllers\Auth\TwoFactorChallengeController;
use App\Http\Controllers\CapabilityController;
use App\Http\Controllers\CareersController;
use App\Http\Controllers\CollaborationController;
use App\Http\Controllers\ContactController;
use App\Http\Controllers\Dev\DemoLoginController;
use App\Http\Controllers\Dev\ParityLoginController;
use App\Http\Controllers\EngagementModelController;
use App\Http\Controllers\EventController;
use App\Http\Controllers\GlobalReachController;
use App\Http\Controllers\InquiryController;
use App\Http\Controllers\InquiryTrackController;
use App\Http\Controllers\InsightController;
use App\Http\Controllers\LandingPageController;
use App\Http\Controllers\LegalController;
use App\Http\Controllers\LocaleController;
use App\Http\Controllers\MembershipController;
use App\Http\Controllers\MembershipTrackController;
use App\Http\Controllers\PartnerController;
use App\Http\Controllers\PortfolioController;
use App\Http\Controllers\ProjectController;
use App\Http\Controllers\SectorController;
use App\Http\Controllers\SitemapController;
use App\Http\Controllers\SiteSearchController;
use App\Http\Controllers\TeamController;
use App\Http\Controllers\TwoFactorController;
use App\Http\Controllers\VerifyController;
use Illuminate\Support\Facades\Route;

Route::get('/', [LandingPageController::class, 'index'])->name('home');
Route::get('/sitemap.xml', SitemapController::class)->name('sitemap');

Route::get('/verify', [VerifyController::class, 'index'])->middleware('throttle:30,1')->name('verify.index');
Route::get('/search', SiteSearchController::class)->middleware('throttle:60,1')->name('search');
Route::view('/services-digitaux', 'services.digital')->name('services.digital');

Route::get('/verify/{token}', [VerifyController::class, 'show'])
    ->middleware('throttle:30,1')
    ->where('token', '[A-Za-z0-9]{1,64}')
    ->name('verify.show');

Route::get('/about', [AboutController::class, 'index'])->name('about');
Route::get('/team', [TeamController::class, 'index'])->name('team');
Route::get('/contact', [ContactController::class, 'index'])->name('contact');
Route::get('/partners', [PartnerController::class, 'index'])->name('partners');
Route::get('/collaboration', [CollaborationController::class, 'index'])->name('collaboration');
Route::get('/portfolio', [PortfolioController::class, 'index'])->name('portfolio');
Route::get('/projects', [ProjectController::class, 'index'])->name('projects');
Route::get('/events', [EventController::class, 'index'])->name('events');
Route::get('/careers', [CareersController::class, 'index'])->name('careers');

Route::get('/terms', [LegalController::class, 'terms'])->name('terms');
Route::get('/privacy', [LegalController::class, 'privacy'])->name('privacy');

Route::get('/insights', [InsightController::class, 'index'])->name('insights.index');
Route::get('/insights/{slug}', [InsightController::class, 'show'])->name('insights.show');

Route::get('/capabilities', [CapabilityController::class, 'index'])->name('capabilities.index');
Route::get('/global-reach', GlobalReachController::class)->name('global-reach');
Route::permanentRedirect('/expertise', '/sectors');
Route::redirect('/legal/terms', '/terms');
Route::redirect('/legal/privacy', '/privacy');
Route::get('/capabilities/{slug}', [CapabilityController::class, 'show'])->name('capabilities.show');

Route::get('/sectors', [SectorController::class, 'index'])->name('sectors.index');
Route::get('/sectors/{slug}', [SectorController::class, 'show'])->name('sectors.show');

Route::get('/engagement-models', [EngagementModelController::class, 'index'])->name('engagement-models.index');
Route::get('/engagement-models/{slug}', [EngagementModelController::class, 'show'])->name('engagement-models.show');

Route::get('/confidential-inquiry', [InquiryController::class, 'create'])->name('inquiries.create');
Route::post('/confidential-inquiry', [InquiryController::class, 'store'])
    ->middleware('throttle:10,1')
    ->name('inquiries.store');

// Public, no-login status lookup by reference — see InquiryTrackController.
Route::get('/confidential-inquiry/track', [InquiryTrackController::class, 'show'])->middleware('throttle:10,1')->name('inquiries.track');

// Public "Adhésion" section: overview and member benefits (the apply flow stays on /membership).
Route::get('/adhesion', [AdhesionController::class, 'index'])->name('adhesion.index');
Route::get('/adhesion/avantages', [AdhesionController::class, 'benefits'])->name('adhesion.benefits');

Route::get('/membership', [MembershipController::class, 'index'])->name('membership.index');
Route::get('/membership/cards', [MembershipController::class, 'cards'])->name('membership.cards');
Route::get('/membership/apply/{tier}', [MembershipController::class, 'create'])->name('membership.apply');
Route::post('/membership/apply/{tier}', [MembershipController::class, 'store'])
    ->middleware('throttle:10,1')
    ->name('membership.store');

// Public, no-login status lookup by reference — see MembershipTrackController.
Route::get('/membership/track', [MembershipTrackController::class, 'show'])->middleware('throttle:10,1')->name('membership.track');

// Member account area: standard Laravel session auth, hand-rolled on core
// framework primitives (Auth/Hash facades, session) — no Breeze/Fortify/
// Jetstream. See App\Http\Controllers\Auth and App\Http\Controllers\AccountController.
Route::middleware('guest')->group(function (): void {
    Route::get('/register', [RegisterController::class, 'create'])->name('register');
    Route::post('/register', [RegisterController::class, 'store'])->middleware('throttle:10,1');

    Route::get('/login', [LoginController::class, 'create'])->name('login');
    Route::post('/login', [LoginController::class, 'store'])->middleware('throttle:10,1');

    Route::get('/forgot-password', [ForgotPasswordController::class, 'create'])->name('password.request');
    Route::post('/forgot-password', [ForgotPasswordController::class, 'store'])
        ->middleware('throttle:6,1')
        ->name('password.email');

    Route::get('/reset-password/{token}', [ResetPasswordController::class, 'create'])->name('password.reset');
    Route::post('/reset-password', [ResetPasswordController::class, 'store'])->middleware('throttle:10,1')->name('password.update');
});

// --- Two-factor authentication (TOTP) -------------------------------------
Route::middleware('guest')->group(function (): void {
    Route::get('/two-factor-challenge', [TwoFactorChallengeController::class, 'create'])->name('two-factor.challenge');
    Route::post('/two-factor-challenge', [TwoFactorChallengeController::class, 'store'])->middleware('throttle:10,1')->name('two-factor.login');
});
Route::middleware('auth')->prefix('account/two-factor')->name('account.two-factor.')->group(function (): void {
    Route::post('/start', [TwoFactorController::class, 'start'])->middleware('throttle:10,1')->name('start');
    Route::post('/confirm', [TwoFactorController::class, 'confirm'])->middleware('throttle:5,1')->name('confirm');
    Route::post('/cancel', [TwoFactorController::class, 'cancel'])->middleware('throttle:10,1')->name('cancel');
    Route::post('/acknowledge', [TwoFactorController::class, 'acknowledge'])->middleware('throttle:10,1')->name('acknowledge');
    Route::post('/recovery-codes', [TwoFactorController::class, 'regenerate'])->middleware('throttle:5,1')->name('regenerate');
    Route::post('/disable', [TwoFactorController::class, 'disable'])->middleware('throttle:5,1')->name('disable');
});
// --- end two-factor -------------------------------------------------------

Route::post('/logout', LogoutController::class)
    ->middleware('auth')
    ->name('logout');

Route::get('/account', [AccountController::class, 'show'])
    ->middleware('auth')
    ->name('account.show');

// Staff admin review queue: membership applications and confidential
// inquiries, plus content admin CRUD over Insights, Capabilities, Sectors,
// Metrics, Engagement Models, Pillars, Team, Partners, Portfolio,
// Projects, Events, and the Narrative singleton.
// `admin` implies a logged-in user (see EnsureUserIsAdmin's doc block);
// `auth` is still applied explicitly so a guest is redirected to /login
// rather than refused outright.
Route::prefix('admin')->middleware(['auth', 'admin', 'two-factor.admin'])->name('admin.')->group(function (): void {
    Route::get('/', [AdminDashboardController::class, 'index'])->name('index');

    Route::get('/applications', [ApplicationReviewController::class, 'index'])->name('applications.index');
    Route::get('/applications/{reference}', [ApplicationReviewController::class, 'show'])->where('reference', '[A-Za-z]{2,3}-[0-9]{4}-[A-Za-z0-9]{6}')->name('applications.show');
    Route::post('/applications/{reference}/approve', [ApplicationReviewController::class, 'approve'])->where('reference', '[A-Za-z]{2,3}-[0-9]{4}-[A-Za-z0-9]{6}')->name('applications.approve');
    Route::post('/applications/{reference}/tier', [ApplicationReviewController::class, 'assignTier'])->where('reference', '[A-Za-z]{2,3}-[0-9]{4}-[A-Za-z0-9]{6}')->name('applications.tier');
    Route::post('/applications/{reference}/decline', [ApplicationReviewController::class, 'decline'])->where('reference', '[A-Za-z]{2,3}-[0-9]{4}-[A-Za-z0-9]{6}')->name('applications.decline');

    Route::get('/inquiries', [InquiryReviewController::class, 'index'])->name('inquiries.index');
    Route::get('/inquiries/{reference}', [InquiryReviewController::class, 'show'])->where('reference', '[A-Za-z]{2,3}-[0-9]{4}-[A-Za-z0-9]{6}')->name('inquiries.show');
    Route::post('/inquiries/{reference}/transition', [InquiryReviewController::class, 'transition'])->where('reference', '[A-Za-z]{2,3}-[0-9]{4}-[A-Za-z0-9]{6}')->name('inquiries.transition');

    // Unified member record: an approved application is the member (design-13).
    Route::get('/members', [MemberAdminController::class, 'index'])->name('members.index');
    Route::prefix('/members/{reference}')->where(['reference' => '[A-Za-z]{2,3}-[0-9]{4}-[A-Za-z0-9]{6}'])->name('members.')->group(function (): void {
        Route::get('/', [MemberAdminController::class, 'show'])->name('show');
        Route::get('/card.pdf', [MemberAdminController::class, 'card'])->middleware('throttle:20,1')->name('card');
        Route::post('/renew', [MemberAdminController::class, 'renew'])->name('renew');
        Route::post('/category', [MemberAdminController::class, 'category'])->name('category');
        Route::post('/standing', [MemberAdminController::class, 'standing'])->name('standing');
        Route::post('/certificate', [MemberAdminController::class, 'certificate'])->name('certificate');
        Route::post('/notice', [MemberAdminController::class, 'notice'])->middleware('throttle:10,1')->name('notice');
        Route::post('/notes', [MemberAdminController::class, 'note'])->name('note');
        Route::post('/manager', [MemberAdminController::class, 'manager'])->name('manager');
    });

    Route::get('/users', [UserAdminController::class, 'index'])->name('users.index');
    Route::post('/users/{user}/toggle-admin', [UserAdminController::class, 'toggleAdmin'])->name('users.toggle-admin');

    Route::resource('insights', InsightAdminController::class)->except('show');
    Route::resource('capabilities', CapabilityAdminController::class)->except('show');

    Route::resource('sectors', SectorAdminController::class)->except(['show']);
    Route::resource('metrics', MetricAdminController::class)->except(['show']);
    Route::resource('engagement-models', EngagementModelAdminController::class)
        ->except(['show'])
        ->parameters(['engagement-models' => 'engagement_model']);
    Route::resource('pillars', PillarAdminController::class)->except(['show']);
    Route::resource('membership-tiers', MembershipTierAdminController::class)
        ->except(['show'])
        ->parameters(['membership-tiers' => 'membership_tier']);

    Route::resource('team', TeamMemberAdminController::class)
        ->except(['show'])
        ->parameters(['team' => 'team_member']);
    Route::resource('partners', PartnerCategoryAdminController::class)
        ->except(['show'])
        ->parameters(['partners' => 'partner_category']);
    Route::resource('portfolio', PortfolioEngagementAdminController::class)
        ->except(['show'])
        ->parameters(['portfolio' => 'portfolio_engagement']);
    Route::resource('projects', ProjectAdminController::class)->except(['show']);
    Route::resource('events', EventAdminController::class)->except(['show']);

    Route::get('narrative', [NarrativeAdminController::class, 'edit'])->name('narrative.edit');
    Route::put('narrative', [NarrativeAdminController::class, 'update'])->name('narrative.update');

    Route::get('settings', [SiteSettingAdminController::class, 'edit'])->name('settings.edit');
    Route::put('settings', [SiteSettingAdminController::class, 'update'])->name('settings.update');

    // Public figures (live or manual) and the photo slots of the public pages.
    Route::get('settings/statistics', [PublicStatisticsAdminController::class, 'edit'])->name('public-statistics.edit');
    Route::put('settings/statistics', [PublicStatisticsAdminController::class, 'update'])->name('public-statistics.update');
    Route::get('media', [MediaLibraryAdminController::class, 'index'])->name('media.index');
    Route::post('media/{slot}', [MediaLibraryAdminController::class, 'store'])->where('slot', '[a-z0-9-]+')->name('media.store');
    Route::delete('media/{slot}', [MediaLibraryAdminController::class, 'destroy'])->where('slot', '[a-z0-9-]+')->name('media.destroy');

    Route::get('certificate-signatures', [CertificateSignatureAdminController::class, 'edit'])->name('certificate-signatures.edit');
    Route::put('certificate-signatures', [CertificateSignatureAdminController::class, 'update'])->name('certificate-signatures.update');
});

Route::middleware('auth')->group(function (): void {
    Route::get('/account/certificate', [AccountCertificateController::class, 'show'])->name('account.certificate');
    Route::get('/account/certificate.pdf', [AccountCertificateController::class, 'pdf'])->name('account.certificate.pdf');
    Route::get('/account/card', [AccountCardController::class, 'show'])->name('account.card');
    Route::get('/account/card.pdf', [AccountCardController::class, 'pdf'])->middleware('throttle:20,1')->name('account.card.pdf');
    Route::get('/account/welcome-letter', AccountWelcomeLetterController::class)->name('account.welcome-letter');
    Route::get('/account/applications', AccountApplicationsController::class)->name('account.applications');
    Route::get('/account/documents', AccountDocumentsController::class)->name('account.documents');
    Route::get('/account/security', AccountSecurityController::class)->name('account.security');
    Route::get('/account/settings', [AccountSettingsController::class, 'edit'])->name('account.settings');
    Route::post('/account/settings', [AccountSettingsController::class, 'update'])->name('account.settings.update');
    Route::post('/account/settings/password', [AccountSettingsController::class, 'updatePassword'])->name('account.settings.password');
    Route::delete('/account', [AccountSettingsController::class, 'destroy'])->name('account.destroy');
});

// Email verification: standard Laravel MustVerifyEmail machinery (signed
// links, the built-in VerifyEmail notification family, EmailVerificationRequest).
// Deliberately NOT applied as middleware to any existing route (e.g. /account)
// — wiring it here only makes the mechanism available for a future module to
// opt routes into without changing current behaviour.
Route::middleware('auth')->group(function (): void {
    Route::get('/email/verify', [EmailVerificationController::class, 'notice'])->name('verification.notice');

    Route::get('/email/verify/{id}/{hash}', [EmailVerificationController::class, 'verify'])
        ->middleware(['signed', 'throttle:6,1'])
        ->name('verification.verify');

    Route::post('/email/verification-notification', [EmailVerificationController::class, 'resend'])
        ->middleware('throttle:6,1')
        ->name('verification.send');
});

// Member network workstreams (each file owns its own routes).
require __DIR__.'/profile.php';
require __DIR__.'/network.php';
require __DIR__.'/messaging.php';
require __DIR__.'/voting.php';
require __DIR__.'/verification.php';
require __DIR__.'/plans.php';

// Language switcher (FR default / EN). POST + CSRF.
Route::post('/locale', LocaleController::class)->name('locale.switch');

// DEV ONLY parity login, see docs/design/design-contract.md §0. Not registered unless local + PARITY_LOGIN=true.
if (ParityLoginController::shouldRegister()) {
    Route::get('/__parity/login/{email}', ParityLoginController::class)
        ->where('email', '[^/]+')
        ->name('parity.login');
}

// DEV ONLY one-click demo login (config/demo.php). Not registered unless local + DEMO_LOGIN=true.
if (DemoLoginController::shouldRegister()) {
    Route::post('/__demo/login', DemoLoginController::class)
        ->middleware('throttle:60,1')
        ->name('demo.login');
}

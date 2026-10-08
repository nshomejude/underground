<?php

declare(strict_types=1);

namespace Infrastructure\Providers;

use App\Support\MediaLibrary;
use Application\Content\Queries\PublicStatistics;
use Domain\Content\PublicStatistics\PublicStatisticRepository;
use Domain\Content\Repositories\CapabilityRepository;
use Domain\Content\Repositories\EngagementModelRepository;
use Domain\Content\Repositories\EventRepository;
use Domain\Content\Repositories\MetricRepository;
use Domain\Content\Repositories\NarrativeRepository;
use Domain\Content\Repositories\PartnerCategoryRepository;
use Domain\Content\Repositories\PillarRepository;
use Domain\Content\Repositories\PortfolioEngagementRepository;
use Domain\Content\Repositories\ProjectRepository;
use Domain\Content\Repositories\SectorRepository;
use Domain\Content\Repositories\SiteSettingRepository;
use Domain\Content\Repositories\TeamMemberRepository;
use Domain\Engagement\Repositories\InquiryRepository;
use Domain\Insights\Repositories\InsightRepository;
use Domain\Membership\Repositories\MembershipApplicationRepository;
use Domain\Membership\Repositories\MembershipTierRepository;
use Illuminate\Support\ServiceProvider;
use Infrastructure\ApiProduct\ApiProductServiceProvider;
use Infrastructure\Persistence\Eloquent\Repositories\EloquentCapabilityRepository;
use Infrastructure\Persistence\Eloquent\Repositories\EloquentEngagementModelRepository;
use Infrastructure\Persistence\Eloquent\Repositories\EloquentEventRepository;
use Infrastructure\Persistence\Eloquent\Repositories\EloquentInquiryRepository;
use Infrastructure\Persistence\Eloquent\Repositories\EloquentInsightRepository;
use Infrastructure\Persistence\Eloquent\Repositories\EloquentMembershipApplicationRepository;
use Infrastructure\Persistence\Eloquent\Repositories\EloquentMembershipTierRepository;
use Infrastructure\Persistence\Eloquent\Repositories\EloquentMetricRepository;
use Infrastructure\Persistence\Eloquent\Repositories\EloquentNarrativeRepository;
use Infrastructure\Persistence\Eloquent\Repositories\EloquentPartnerCategoryRepository;
use Infrastructure\Persistence\Eloquent\Repositories\EloquentPillarRepository;
use Infrastructure\Persistence\Eloquent\Repositories\EloquentPortfolioEngagementRepository;
use Infrastructure\Persistence\Eloquent\Repositories\EloquentProjectRepository;
use Infrastructure\Persistence\Eloquent\Repositories\EloquentPublicStatisticRepository;
use Infrastructure\Persistence\Eloquent\Repositories\EloquentSectorRepository;
use Infrastructure\Persistence\Eloquent\Repositories\EloquentSiteSettingRepository;
use Infrastructure\Persistence\Eloquent\Repositories\EloquentTeamMemberRepository;
use Infrastructure\Verification\VerificationServiceProvider;

/**
 * Binds the domain's repository contracts to their Eloquent implementations.
 * This is the only place the domain layer and the database meet.
 */
final class DomainServiceProvider extends ServiceProvider
{
    /** @var array<class-string, class-string> */
    private const REPOSITORIES = [
        CapabilityRepository::class => EloquentCapabilityRepository::class,
        SectorRepository::class => EloquentSectorRepository::class,
        MetricRepository::class => EloquentMetricRepository::class,
        InsightRepository::class => EloquentInsightRepository::class,
        InquiryRepository::class => EloquentInquiryRepository::class,
        EngagementModelRepository::class => EloquentEngagementModelRepository::class,
        PillarRepository::class => EloquentPillarRepository::class,
        NarrativeRepository::class => EloquentNarrativeRepository::class,
        MembershipTierRepository::class => EloquentMembershipTierRepository::class,
        MembershipApplicationRepository::class => EloquentMembershipApplicationRepository::class,
        TeamMemberRepository::class => EloquentTeamMemberRepository::class,
        PartnerCategoryRepository::class => EloquentPartnerCategoryRepository::class,
        PortfolioEngagementRepository::class => EloquentPortfolioEngagementRepository::class,
        ProjectRepository::class => EloquentProjectRepository::class,
        EventRepository::class => EloquentEventRepository::class,
        SiteSettingRepository::class => EloquentSiteSettingRepository::class,
        PublicStatisticRepository::class => EloquentPublicStatisticRepository::class,
    ];

    public function register(): void
    {
        foreach (self::REPOSITORIES as $contract => $implementation) {
            $this->app->bind($contract, $implementation);
        }

        // Resolved once per request (public figures and media-library slots).
        $this->app->scoped(PublicStatistics::class);
        $this->app->scoped(MediaLibrary::class);

        $this->app->register(VerificationServiceProvider::class);
        $this->app->register(ApiProductServiceProvider::class);
        // Plans and Network: bounded contexts built on the shared command/query buses.
        $this->app->register(NetworkServiceProvider::class);
    }
}

<?php

declare(strict_types=1);

namespace Infrastructure\Verification;

use Domain\Verification\Repositories\DocumentVault;
use Domain\Verification\Repositories\MemberNotifier;
use Domain\Verification\Repositories\SubmissionRepository;
use Illuminate\Support\ServiceProvider;
use Shared\Api\OpenApi\Operation;
use Shared\Api\OpenApi\Registry;

final class VerificationServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->bind(SubmissionRepository::class, EloquentSubmissionRepository::class);
        $this->app->bind(DocumentVault::class, DiskDocumentVault::class);
        $this->app->bind(MemberNotifier::class, NotificationMemberNotifier::class);
    }

    public function boot(): void
    {
        $this->registerOpenApi();
    }

    /** Document the (single) Verification API operation in the OpenAPI registry. */
    private function registerOpenApi(): void
    {
        $status = ['type' => 'object', 'properties' => [
            'status' => ['type' => 'string', 'enum' => ['none', 'draft', 'submitted', 'in_review', 'approved', 'rejected', 'expired']],
            'verified' => ['type' => 'boolean'],
            'expires_at' => ['type' => ['string', 'null'], 'format' => 'date-time'],
        ]];

        $this->app->make(Registry::class)->add(new Operation(
            'GET', '/verification/status', 'getVerificationStatus',
            'Your identity and company verification status',
            tags: ['Verification'],
            scope: 'verification:read',
            responses: [200 => [
                'description' => 'Verification status. Read-only: documents are submitted in the member area and reviewed manually, never through the API.',
                'schema' => [
                    'type' => 'object',
                    'properties' => ['data' => ['type' => 'object', 'properties' => ['identity' => $status, 'company' => $status]]],
                ],
            ]],
        ));
    }
}

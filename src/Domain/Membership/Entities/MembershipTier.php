<?php

declare(strict_types=1);

namespace Domain\Membership\Entities;

use Domain\Membership\ValueObjects\TierPublicContent;
use Domain\Shared\ValueObjects\Slug;

/**
 * One of FECAPME's membership categories (Micro/Small Enterprise, Startup,
 * Standard Company, Cooperative/Association, Institutional/Corporate Partner,
 * Honorary/Special). Each tier issues its own membership certificate type.
 * Tiers with $selfApply = false (Honorary/Special) are never offered on the
 * public apply pages; staff assign them. Every application is reviewed — see
 * MembershipApplication for the review flow.
 */
final readonly class MembershipTier
{
    public function __construct(
        public Slug $slug,
        public string $name,
        public string $audience,
        public string $icon,
        public int $position,
        public ?string $certificateTitle = null,
        public bool $selfApply = true,
        public ?TierPublicContent $publicContent = null,
    ) {}

    /** The public marketing copy (band, audience line, features); empty when none is set. */
    public function content(): TierPublicContent
    {
        return $this->publicContent ?? TierPublicContent::empty();
    }

    /** The title printed on this tier's membership certificate. */
    public function certificateTitle(): string
    {
        $title = trim((string) $this->certificateTitle);

        return $title !== '' ? $title : $this->name.' Membership Certificate';
    }

    public function toArray(): array
    {
        return [
            'slug' => $this->slug->value,
            'name' => $this->name,
            'audience' => $this->audience,
            'icon' => $this->icon,
            'position' => $this->position,
            'certificate_title' => $this->certificateTitle(),
            'self_apply' => $this->selfApply,
            'public_content' => $this->content()->toArray(),
        ];
    }
}

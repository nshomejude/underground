<?php

declare(strict_types=1);

namespace Application\Governance\Proposals\Support;

use Domain\Governance\Proposals\ProposalCategory;
use Domain\Governance\Proposals\ProposalRuleViolation;

/** Normalises the editable fields of a proposal (already validated at the edge) into stored attributes. */
final class ProposalAttributes
{
    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public static function from(array $data): array
    {
        $category = ProposalCategory::tryFrom((string) ($data['category'] ?? ''));

        if ($category === null) {
            throw ProposalRuleViolation::invalid('Choose a category: '.implode(', ', ProposalCategory::values()).'.');
        }

        foreach (['title', 'problem', 'proposed_change'] as $field) {
            if (trim((string) ($data[$field] ?? '')) === '') {
                throw ProposalRuleViolation::invalid("The {$field} field is required.");
            }
        }

        $attachments = [];
        foreach (array_slice((array) ($data['attachments'] ?? []), 0, 5) as $item) {
            if (is_array($item) && isset($item['url']) && filter_var($item['url'], FILTER_VALIDATE_URL)) {
                $attachments[] = ['name' => mb_substr(trim((string) ($item['name'] ?? $item['url'])), 0, 120), 'url' => (string) $item['url']];
            }
        }

        return [
            'title' => mb_substr(trim((string) $data['title']), 0, 160),
            'problem' => trim((string) $data['problem']),
            'proposed_change' => trim((string) $data['proposed_change']),
            'rationale' => isset($data['rationale']) && trim((string) $data['rationale']) !== '' ? trim((string) $data['rationale']) : null,
            'category' => $category->value,
            'sector' => isset($data['sector']) && trim((string) $data['sector']) !== '' ? mb_substr(trim((string) $data['sector']), 0, 80) : null,
            'attachments' => $attachments,
        ];
    }
}

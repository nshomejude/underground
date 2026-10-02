<?php

declare(strict_types=1);

namespace Domain\Governance\Services;

/** Plain-language wording of a motion's rules, outcome and body. */
final class MotionNarrative
{
    /**
     * Plain-language decision statement for a tally.
     *
     * @param  array<string, mixed>  $t
     */
    public static function statement(array $t): string
    {
        $voters = (int) $t['voters'];
        $quorum = (int) $t['quorum'];
        $vs = $voters === 1 ? '1 member voted' : $voters.' members voted';
        $threshold = rtrim(rtrim(number_format((float) $t['threshold'], 2, '.', ''), '0'), '.');

        return match ($t['outcome']) {
            'no_quorum' => "No decision was taken: {$vs} but a quorum of {$quorum} was required.",
            'passed' => "The motion passed. {$t['for_share']}% of For and Against votes were For, meeting the {$threshold}% threshold, and {$vs} against a quorum of {$quorum}.",
            'rejected' => 'The motion was rejected. '.($t['for_share'] === null ? 'No For or Against votes were cast' : "Only {$t['for_share']}% of For and Against votes were For, below the {$threshold}% threshold").", and {$vs} against a quorum of {$quorum}.",
            'decided' => $t['winners'][0].' received the most votes ('.$t['counts'][$t['winners'][0]]." of {$t['weighted_total']}); {$vs} against a quorum of {$quorum}.",
            default => 'The vote ended without a single leading choice'.($t['winners'] !== [] ? ' (tied: '.implode(', ', $t['winners']).')' : '').". {$vs} against a quorum of {$quorum}.",
        };
    }

    /** One plain sentence describing how the motion is decided. */
    public static function rules(int $quorum, bool $weighted, bool $isDecision, float $passThreshold): string
    {
        $members = $quorum === 1 ? '1 member votes' : $quorum.' members vote';
        $weight = $weighted ? ' Votes are weighted by membership tier.' : '';

        if ($isDecision) {
            $t = rtrim(rtrim(number_format($passThreshold, 2, '.', ''), '0'), '.');

            return "Passes if at least {$t}% of For and Against votes are For and at least {$members}.{$weight}";
        }

        return "Valid if at least {$members}; the choice with the most votes wins.{$weight}";
    }

    /**
     * Safe formatted body: paragraphs, bullet lists, numbered lists and headings.
     * Returns plain data; the view escapes every string.
     *
     * @return list<array{type: string, text?: string, items?: list<string>}>
     */
    public static function bodyBlocks(?string $body): array
    {
        $blocks = [];
        $normalised = str_replace(["\r\n", "\r"], "\n", trim((string) $body));

        foreach (preg_split("/\n{2,}/", $normalised) ?: [] as $chunk) {
            $lines = array_values(array_filter(array_map('rtrim', explode("\n", $chunk)), fn ($l) => $l !== ''));

            if ($lines === []) {
                continue;
            }

            if (preg_match('/^#{1,3}\s+(.+)$/', $lines[0], $m) && count($lines) === 1) {
                $blocks[] = ['type' => 'heading', 'text' => $m[1]];
            } elseif (count(array_filter($lines, fn ($l) => preg_match('/^\s*[-*]\s+/', $l))) === count($lines)) {
                $blocks[] = ['type' => 'ul', 'items' => array_map(fn ($l) => preg_replace('/^\s*[-*]\s+/', '', $l), $lines)];
            } elseif (count(array_filter($lines, fn ($l) => preg_match('/^\s*\d+[.)]\s+/', $l))) === count($lines)) {
                $blocks[] = ['type' => 'ol', 'items' => array_map(fn ($l) => preg_replace('/^\s*\d+[.)]\s+/', '', $l), $lines)];
            } else {
                $blocks[] = ['type' => 'p', 'text' => implode("\n", array_map('trim', $lines))];
            }
        }

        return $blocks;
    }
}

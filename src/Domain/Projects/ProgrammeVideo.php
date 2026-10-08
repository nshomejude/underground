<?php

declare(strict_types=1);

namespace Domain\Projects;

use Domain\Shared\Exceptions\RuleViolation;

/**
 * A programme video: a YouTube or Vimeo page/embed link, or a direct https .mp4 file.
 * Anything else is refused. Embeds are normalised to privacy-friendly player URLs
 * (youtube-nocookie.com, player.vimeo.com) built from the parsed id only, so no
 * attacker-controlled URL ever lands in an iframe.
 */
final readonly class ProgrammeVideo
{
    public const YOUTUBE = 'youtube';

    public const VIMEO = 'vimeo';

    public const MP4 = 'mp4';

    private function __construct(public string $kind, public string $source, public string $url) {}

    /** @throws RuleViolation */
    public static function fromUrl(string $url, string $field = 'video_url'): self
    {
        $url = trim($url);
        $parts = parse_url($url);
        if ($parts === false || strtolower($parts['scheme'] ?? '') !== 'https' || empty($parts['host']) || isset($parts['user']) || isset($parts['pass'])) {
            throw RuleViolation::invalid('The video must be an https YouTube, Vimeo or .mp4 link.', $field);
        }
        $host = strtolower(preg_replace('/^www\./', '', $parts['host']) ?? '');
        $path = $parts['path'] ?? '';
        parse_str($parts['query'] ?? '', $query);

        $id = null;
        if (in_array($host, ['youtube.com', 'm.youtube.com', 'youtube-nocookie.com'], true)) {
            $id = $path === '/watch' ? ($query['v'] ?? null) : (preg_match('#^/(?:embed|shorts|live)/([^/]+)#', $path, $m) ? $m[1] : null);
        } elseif ($host === 'youtu.be') {
            $id = ltrim($path, '/');
        }
        if ($id !== null) {
            if (! is_string($id) || ! preg_match('/^[A-Za-z0-9_-]{2,20}$/', $id)) {
                throw RuleViolation::invalid('This YouTube link has no valid video id.', $field);
            }

            return new self(self::YOUTUBE, $url, 'https://www.youtube-nocookie.com/embed/'.$id);
        }

        if (in_array($host, ['vimeo.com', 'player.vimeo.com'], true)) {
            if (! preg_match('#^/(?:video/)?(\d{5,12})(?:/|$)#', $path, $m)) {
                throw RuleViolation::invalid('This Vimeo link has no valid video id.', $field);
            }

            return new self(self::VIMEO, $url, 'https://player.vimeo.com/video/'.$m[1]);
        }

        if (preg_match('#\.mp4$#i', $path) && ! preg_match('/["\'<>\s]/', $url)) {
            return new self(self::MP4, $url, $url);
        }

        throw RuleViolation::invalid('The video must be an https YouTube, Vimeo or .mp4 link.', $field);
    }

    public static function tryFrom(?string $url): ?self
    {
        if ($url === null || trim($url) === '') {
            return null;
        }
        try {
            return self::fromUrl($url);
        } catch (RuleViolation) {
            return null;
        }
    }

    public function isEmbed(): bool
    {
        return $this->kind !== self::MP4;
    }
}

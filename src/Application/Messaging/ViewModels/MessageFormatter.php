<?php

declare(strict_types=1);

namespace Application\Messaging\ViewModels;

final class MessageFormatter
{
    /** Plain text in, safe HTML out: escaped, http(s) links made clickable, line breaks kept. */
    public static function html(string $body): string
    {
        $parts = preg_split('~(https?://[^\s<>"\']+)~iu', $body, -1, PREG_SPLIT_DELIM_CAPTURE) ?: [$body];
        $html = '';

        foreach ($parts as $i => $part) {
            if ($i % 2 === 0) {
                $html .= e($part);

                continue;
            }

            $trail = '';
            while ($part !== '' && str_contains('.,;:!?)]}', substr($part, -1))) {
                $trail = substr($part, -1).$trail;
                $part = substr($part, 0, -1);
            }

            $html .= '<a href="'.e($part).'" target="_blank" rel="noopener noreferrer nofollow ugc">'.e($part).'</a>'.e($trail);
        }

        return nl2br($html, false);
    }
}

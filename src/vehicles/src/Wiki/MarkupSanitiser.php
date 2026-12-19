<?php

declare(strict_types=1);

namespace App\Wiki;

/**
 * The wiki's prose format: a small, closed markup that cannot express HTML.
 *
 * `wiki-editing` / *Markup injection* asks that a submitted `<script>` or a
 * remote image never round-trips as executable content. The cheapest way to be
 * sure of that is not to sanitise HTML at all — HTML sanitisers are a moving
 * target — but to make raw markup *invalid input*: {@see isSafe()} refuses any
 * `<` or `>`, and {@see render()} escapes before it formats. There is no path
 * from stored text to a tag.
 *
 * No images either. The site ships no third-party requests, and an image
 * pulled from another host is exactly that; pictures go through
 * {@see \App\Entity\VehicleImage}, which cannot be saved without a licence.
 */
final class MarkupSanitiser
{
    /** Schemes a link may use. Everything else — `javascript:`, `data:` — is not a link. */
    private const array ALLOWED_SCHEMES = ['http', 'https'];

    /**
     * Whether this text is storable as prose.
     *
     * @return list<string> the reasons it is not; empty means it is
     */
    public function problems(string $markup): array
    {
        $problems = [];

        if (preg_match('/[<>]/', $markup)) {
            $problems[] = 'markup.no_html';
        }

        // Any scheme-looking prefix that is not http(s). Catches `javascript:`
        // and `data:` whether or not they sit inside link syntax, because the
        // renderer is not the only thing that will ever read this text.
        if (preg_match_all('#\b([a-z][a-z0-9+.-]*):(?=//|[^\s/])#i', $markup, $matches)) {
            foreach ($matches[1] as $scheme) {
                if (!\in_array(strtolower($scheme), self::ALLOWED_SCHEMES, true)) {
                    $problems[] = 'markup.bad_scheme';
                    break;
                }
            }
        }

        if (preg_match('/&#|&[a-z]+;/i', $markup)) {
            $problems[] = 'markup.no_entities';
        }

        return array_values(array_unique($problems));
    }

    public function isSafe(string $markup): bool
    {
        return [] === $this->problems($markup);
    }

    /**
     * Render stored prose to HTML.
     *
     * Escapes first, formats second. Even if something invalid reached storage
     * — an older revision, a direct database edit — it renders as the text it
     * is rather than as markup.
     */
    public function render(string $markup): string
    {
        $blocks = preg_split('/\R{2,}/u', trim($markup)) ?: [];
        $html = [];

        foreach ($blocks as $block) {
            $block = trim($block);
            if ('' === $block) {
                continue;
            }

            if (preg_match('/^##\s+/u', $block)) {
                $html[] = '<h3>'.$this->inline(preg_replace('/^##\s+/u', '', $block) ?? '').'</h3>';
                continue;
            }

            if (preg_match('/^-\s+/u', $block)) {
                $items = [];
                foreach (preg_split('/\R/u', $block) ?: [] as $line) {
                    $line = preg_replace('/^-\s+/u', '', trim($line));
                    if (null !== $line && '' !== $line) {
                        $items[] = '<li>'.$this->inline($line).'</li>';
                    }
                }
                $html[] = '<ul>'.implode('', $items).'</ul>';
                continue;
            }

            $html[] = '<p>'.$this->inline($block).'</p>';
        }

        return implode("\n", $html);
    }

    /** Plain text, for a meta description or a search index. */
    public function toText(string $markup): string
    {
        $text = preg_replace('/\[([^\]]*)\]\([^)]*\)/u', '$1', $markup) ?? $markup;
        $text = str_replace(['**', '*', '`', '## ', '- '], '', $text);

        return trim((string) preg_replace('/(*UCP)\s+/u', ' ', $text));
    }

    private function inline(string $text): string
    {
        $escaped = htmlspecialchars($text, \ENT_QUOTES | \ENT_SUBSTITUTE, 'UTF-8');

        // Links, before emphasis, so a URL containing an asterisk survives.
        $escaped = preg_replace_callback(
            '/\[([^\]]+)\]\(([^)\s]+)\)/u',
            function (array $m): string {
                $url = html_entity_decode($m[2], \ENT_QUOTES, 'UTF-8');
                $scheme = strtolower((string) parse_url($url, \PHP_URL_SCHEME));

                if (!\in_array($scheme, self::ALLOWED_SCHEMES, true)) {
                    return $m[1];
                }

                // nofollow because a wiki's outbound links are somebody else's
                // ranking, and noopener because target-less links still leak
                // the opener on some engines.
                return \sprintf(
                    '<a href="%s" rel="nofollow noopener">%s</a>',
                    htmlspecialchars($url, \ENT_QUOTES | \ENT_SUBSTITUTE, 'UTF-8'),
                    $m[1],
                );
            },
            $escaped,
        ) ?? $escaped;

        $escaped = preg_replace('/`([^`]+)`/u', '<code>$1</code>', $escaped) ?? $escaped;
        $escaped = preg_replace('/\*\*([^*]+)\*\*/u', '<strong>$1</strong>', $escaped) ?? $escaped;
        $escaped = preg_replace('/(?<!\*)\*([^*]+)\*(?!\*)/u', '<em>$1</em>', $escaped) ?? $escaped;

        return $escaped;
    }
}

<?php

namespace Wysio\Laravel\Rendering;

/**
 * Plain text from sanitised HTML: one line per block, for excerpts, search indexes
 * and length checks.
 *
 * @internal Not part of the public API (see API.md); may change in a minor release.
 */
final class PlainText
{
    private const BLOCK_END = '#</(?:p|h[1-6]|li|blockquote|tr|table|ul|ol|div|pre|dt|dd|caption|figcaption)>|<hr ?/?>#i';

    /** @param  string  $html  Sanitised HTML (well-formed; scripts already removed). */
    public static function fromHtml(string $html): string
    {
        $html = preg_replace('#<br ?/?>#i', "\n", $html);
        $html = preg_replace(self::BLOCK_END, "$0\n", $html);
        $html = preg_replace('#</t[dh]>#i', '$0 ', $html);

        return self::normalize(html_entity_decode(strip_tags($html), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
    }

    /** Trims each line, collapses spaces and drops empty lines. */
    public static function normalize(string $text): string
    {
        $lines = explode("\n", str_replace(["\r\n", "\r", "\u{A0}"], ["\n", "\n", ' '], $text));
        $lines = array_map(fn ($line) => trim(preg_replace('/[ \t\f\v]+/u', ' ', $line)), $lines);

        return implode("\n", array_filter($lines, fn ($line) => $line !== ''));
    }
}

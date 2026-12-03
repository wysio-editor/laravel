<?php

namespace Wysio\Laravel\Sanitizer;

/**
 * Rewrites symfony/html-sanitizer output the way the editor's getHTML() (the browser's
 * serialiser) writes the same markup, so stored HTML is byte-for-byte what the editor
 * produces:
 *
 * - characters the sanitiser encodes for legacy browsers (`'`, `+`, `=`, `@`, `` ` ``,
 *   their full-width forms, and `"` outside attributes) are written as themselves;
 *   only `&`, `<`, `>` (and `"` in attributes, as `&quot;`) stay encoded, plus `&nbsp;`;
 * - void elements end in `>` instead of ` />`, and empty attributes are `alt=""`;
 * - spans without attributes are unwrapped, and empty inline formatting is removed,
 *   as the editor never writes either.
 *
 * Only for the sanitiser's own output: well-formed, with double-quoted attribute values
 * in which `<` and `>` are encoded, so tags can be matched with a pattern.
 */
final class Serialization
{
    /** Entities the sanitiser writes that the browser writes as plain characters. */
    private const DECODE = [
        '&#039;' => "'", '&#43;' => '+', '&#61;' => '=', '&#64;' => '@', '&#96;' => '`',
        '&#xFF1C;' => '＜', '&#xFF1E;' => '＞', '&#xFF0B;' => '＋', '&#xFF1D;' => '＝',
        '&#xFF20;' => '＠', '&#xFF40;' => '｀',
    ];

    /** Inline elements the editor never writes empty. */
    private const EMPTY_INLINE = '#<(strong|em|u|s|code|span|mark|a)(?: [^>]*)?></\1>#';

    public static function likeEditor(string $html): string
    {
        $html = self::unwrapBareSpans($html);

        do {
            $html = preg_replace(self::EMPTY_INLINE, '', $previous = $html) ?? $previous;
        } while ($html !== $previous);

        $parts = preg_split('/(<[^>]*>)/', $html, -1, PREG_SPLIT_DELIM_CAPTURE) ?: [$html];
        foreach ($parts as $i => $part) {
            $parts[$i] = $i % 2 === 0 ? self::text($part) : self::tag($part);
        }

        return implode('', $parts);
    }

    private static function text(string $text): string
    {
        return str_replace(["\u{A0}", '&#34;'], ['&nbsp;', '"'], strtr($text, self::DECODE));
    }

    private static function tag(string $tag): string
    {
        if (str_starts_with($tag, '</')) {
            return $tag;
        }

        $tag = preg_replace_callback('/(\s[a-z][a-z0-9-]*)(?:="([^"]*)")?(?=[\s>\/])/', function (array $m) {
            // The sanitiser adds a space after values with a backtick (an IE8 workaround).
            $value = $m[2] ?? '';
            if (str_contains($value, '&#96;') && str_ends_with($value, ' ')) {
                $value = substr($value, 0, -1);
            }

            return $m[1].'="'.str_replace(["\u{A0}", '&#34;'], ['&nbsp;', '&quot;'], strtr($value, self::DECODE)).'"';
        }, $tag) ?? $tag;

        return str_ends_with($tag, ' />') ? substr($tag, 0, -3).'>' : $tag;
    }

    private static function unwrapBareSpans(string $html): string
    {
        if (! str_contains($html, '<span>')) {
            return $html;
        }

        $stack = [];

        return preg_replace_callback('#<span(?: [^>]*)?>|</span>#', function (array $m) use (&$stack) {
            if ($m[0] === '</span>') {
                return array_pop($stack) ? '' : '</span>';
            }
            $stack[] = $m[0] === '<span>';

            return $m[0] === '<span>' ? '' : $m[0];
        }, $html) ?? $html;
    }
}

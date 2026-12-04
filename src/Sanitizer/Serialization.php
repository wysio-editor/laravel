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
 * - spans without attributes are unwrapped, a mark inside the same mark (`<strong>` in
 *   `<strong>`) is unwrapped, and empty inline formatting is removed, as the editor
 *   never writes those;
 * - inline content at the top level and directly in `li`, `td`, `th` and `blockquote`
 *   is wrapped in `<p>`, and whitespace between blocks is removed, as in the editor's
 *   schema;
 * - links get `rel="noopener noreferrer"` with `target="_blank"` and no `rel` otherwise,
 *   in the editor's attribute order (href, target, rel); an `<a>` without an allowed
 *   `href` is unwrapped;
 * - whitespace in paragraphs and headings is collapsed and trimmed as the editor's parser
 *   does, and a document of one empty paragraph is empty.
 *
 * Only for the sanitiser's own output: well-formed, with double-quoted attribute values
 * in which `<` and `>` are encoded, so tags can be matched with a pattern.
 *
 * @internal Not part of the public API (see API.md); may change in a minor release.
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

    /** Inline elements: the editor's marks and nodes, and phrasing elements an app may allow. */
    private const INLINE = [
        'strong', 'em', 'u', 's', 'code', 'span', 'mark', 'a', 'br', 'img',
        'sup', 'sub', 'small', 'abbr', 'kbd', 'q', 'cite', 'dfn', 'var', 'samp', 'time', 'data',
        'bdi', 'bdo', 'b', 'i', 'del', 'ins', 'font', 'big', 'tt', 'label', 'wbr',
    ];

    /** Marks the editor never nests in themselves. */
    private const MARKS = ['strong', 'em', 'u', 's', 'code'];

    /** Blocks whose inline content the editor wraps in a paragraph (plus the top level). */
    private const CONTAINERS = ['li', 'td', 'th', 'blockquote'];

    /** Blocks that only hold other blocks: whitespace in them is dropped. */
    private const STRUCTURAL = ['ul', 'ol', 'table', 'thead', 'tbody', 'tfoot', 'tr'];

    private const VOID = ['br', 'img', 'hr', 'wbr'];

    public static function likeEditor(string $html): string
    {
        $html = self::structure(self::removeEmptyInline($html));
        $html = self::whitespace(self::removeEmptyInline($html));

        // A document with nothing but one empty paragraph is empty, as in getHTML().
        if ($html === '<p></p>') {
            return '';
        }

        $parts = preg_split('/(<[^>]*>)/', $html, -1, PREG_SPLIT_DELIM_CAPTURE) ?: [$html];
        foreach ($parts as $i => $part) {
            $parts[$i] = $i % 2 === 0 ? self::text($part) : self::tag($part);
        }

        return implode('', $parts);
    }

    private static function removeEmptyInline(string $html): string
    {
        do {
            $html = preg_replace(self::EMPTY_INLINE, '', $previous = $html) ?? $previous;
        } while ($html !== $previous);

        return $html;
    }

    /**
     * One pass over the tags: drops bare spans and nested duplicate marks, wraps loose
     * inline content in paragraphs, drops whitespace between blocks, normalises links.
     */
    private static function structure(string $html): string
    {
        $tokens = preg_split('/(<[^>]*>)/', $html, -1, PREG_SPLIT_DELIM_CAPTURE) ?: [$html];
        $out = '';
        /** @var list<array{tag: string, dropped: bool, auto: bool}> $stack */
        $stack = [];
        $rootAuto = false;

        // The nearest block around the current position: its stack index, or -1 for the top level.
        $block = function () use (&$stack): int {
            for ($i = count($stack) - 1; $i >= 0; $i--) {
                if (! $stack[$i]['dropped'] && ! in_array($stack[$i]['tag'], self::INLINE, true)) {
                    return $i;
                }
            }

            return -1;
        };
        $tagOf = function (int $i) use (&$stack): string {
            return $i < 0 ? '#root' : $stack[$i]['tag'];
        };
        $wraps = function (int $i) use (&$stack): bool {
            return $i < 0 || in_array($stack[$i]['tag'], self::CONTAINERS, true);
        };
        $isAuto = function (int $i) use (&$stack, &$rootAuto): bool {
            return $i < 0 ? $rootAuto : $stack[$i]['auto'];
        };
        $setAuto = function (int $i, bool $value) use (&$stack, &$rootAuto): void {
            $i < 0 ? $rootAuto = $value : $stack[$i]['auto'] = $value;
        };
        $openParagraph = function () use ($block, $wraps, $isAuto, $setAuto, &$out): void {
            $i = $block();
            if ($wraps($i) && ! $isAuto($i)) {
                $out .= '<p>';
                $setAuto($i, true);
            }
        };
        $closeParagraph = function (int $i) use ($isAuto, $setAuto, &$out): void {
            if ($isAuto($i)) {
                $out .= '</p>';
                $setAuto($i, false);
            }
        };

        foreach ($tokens as $n => $token) {
            if ($n % 2 === 0) {
                if ($token === '') {
                    continue;
                }
                $i = $block();
                $blockContext = $wraps($i) || in_array($tagOf($i), self::STRUCTURAL, true);
                if ($blockContext && ! $isAuto($i) && trim($token, " \t\n\r\f") === '') {
                    continue;
                }
                $openParagraph();
                $out .= $token;

                continue;
            }

            if (str_starts_with($token, '</')) {
                $entry = array_pop($stack);
                if ($entry === null || $entry['dropped']) {
                    continue;
                }
                if ($entry['auto']) {
                    $out .= '</p>';
                }
                $out .= $token;

                continue;
            }

            preg_match('#^<([a-z][a-z0-9-]*)#', $token, $m);
            $tag = $m[1] ?? '';
            $void = in_array($tag, self::VOID, true) || str_ends_with($token, '/>');

            $dropped = $token === '<span>' || (in_array($tag, self::MARKS, true)
                && array_filter($stack, fn ($e) => ! $e['dropped'] && $e['tag'] === $tag) !== []);
            if ($dropped) {
                $stack[] = ['tag' => $tag, 'dropped' => true, 'auto' => false];

                continue;
            }

            if ($tag === 'a') {
                $token = self::link($token);
                // No allowed href left (e.g. a javascript: link): not a link, as in the editor.
                if (! str_contains($token, ' href="')) {
                    $stack[] = ['tag' => $tag, 'dropped' => true, 'auto' => false];

                    continue;
                }
            }

            if (in_array($tag, self::INLINE, true)) {
                $openParagraph();
            } else {
                $closeParagraph($block());
            }
            $out .= $token;
            if (! $void) {
                $stack[] = ['tag' => $tag, 'dropped' => false, 'auto' => false];
            }
        }

        if ($rootAuto) {
            $out .= '</p>';
        }

        return $out;
    }

    /**
     * Whitespace in paragraphs and headings as the editor's parser leaves it: runs collapse
     * to one space; a space at the start of a block, after a line break or after text
     * that ends in a space is dropped, and so is trailing space at the end of a block.
     * `&nbsp;` and text in inline code are kept as they are.
     */
    private static function whitespace(string $html): string
    {
        $tokens = preg_split('/(<[^>]*>)/', $html, -1, PREG_SPLIT_DELIM_CAPTURE) ?: [$html];
        $inBlock = false;
        $code = 0;
        $afterSpace = true;
        $last = null;

        foreach ($tokens as $n => $token) {
            if ($n % 2 === 1) {
                preg_match('#^<(/?)([a-z][a-z0-9-]*)#', $token, $m);
                [$closing, $tag] = [$m[1] ?? '', $m[2] ?? ''];
                if (in_array($tag, ['p', 'h1', 'h2', 'h3', 'h4'], true)) {
                    if ($closing && $last !== null) {
                        $tokens[$last] = rtrim($tokens[$last], ' ');
                    }
                    [$inBlock, $afterSpace, $last, $code] = [! $closing, true, null, 0];
                } elseif ($tag === 'code') {
                    $code += $closing ? -1 : 1;
                } elseif (! $closing && in_array($tag, self::VOID, true)) {
                    $afterSpace = $tag === 'br';
                    $last = null;
                }

                continue;
            }
            if (! $inBlock || $token === '') {
                continue;
            }
            if ($code > 0) {
                $afterSpace = (bool) preg_match('/[ \t\n\r\f]$/', $token);
                $last = null;

                continue;
            }
            $token = preg_replace('/[ \t\n\r\f]+/', ' ', $token);
            if ($afterSpace) {
                $token = ltrim($token, ' ');
            }
            $tokens[$n] = $token;
            if ($token !== '') {
                $afterSpace = str_ends_with($token, ' ');
                $last = $n;
            }
        }

        return implode('', $tokens);
    }

    /** `<a>` with the editor's attributes and order: href, target, rel (from target). */
    private static function link(string $tag): string
    {
        preg_match_all('/\s([a-z][a-z0-9-]*)(?:="([^"]*)")?/', substr($tag, 2), $m, PREG_SET_ORDER);
        $attributes = [];
        foreach ($m as $attribute) {
            $attributes[$attribute[1]] = $attribute[2] ?? '';
        }
        unset($attributes['rel']);
        $ordered = array_intersect_key($attributes, ['href' => 1, 'target' => 1]);
        $ordered = ['href' => $ordered['href'] ?? null, 'target' => $ordered['target'] ?? null];
        if ($ordered['target'] === '_blank') {
            $ordered['rel'] = 'noopener noreferrer';
        }
        $all = array_filter($ordered, fn ($v) => $v !== null) + $attributes;

        $out = '<a';
        foreach ($all as $name => $value) {
            $out .= " $name=\"$value\"";
        }

        return $out.'>';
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
}

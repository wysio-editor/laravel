<?php

namespace Wysio\Laravel\Rendering;

/**
 * ProseMirror JSON (as produced by the editor) to HTML, matching the editor's
 * getHTML() node by node. Unknown nodes are dropped with their content; unknown
 * marks are ignored. The output is not yet sanitised: Wysio::renderJson() does that.
 *
 * @internal Not part of the public API (see API.md); may change in a minor release.
 */
final class JsonRenderer
{
    /** Escaping as the browser serialises HTML (innerHTML), which getHTML() uses. */
    private const TEXT_ESCAPES = ['&' => '&amp;', '<' => '&lt;', '>' => '&gt;', "\u{A0}" => '&nbsp;'];

    private const ATTRIBUTE_ESCAPES = ['&' => '&amp;', '"' => '&quot;', "\u{A0}" => '&nbsp;'];

    private const ALIGNMENTS = ['center', 'right', 'justify'];

    private const IMAGE_ALIGNMENTS = ['left', 'center', 'right'];

    private const SIMPLE_NODES = [
        'blockquote' => 'blockquote',
        'bullet_list' => 'ul',
        'list_item' => 'li',
        'table_row' => 'tr',
    ];

    private const SIMPLE_MARKS = [
        'bold' => 'strong',
        'italic' => 'em',
        'underline' => 'u',
        'strike' => 's',
        'code' => 'code',
    ];

    public function render(JsonDocument $document): string
    {
        return $this->children($document->doc);
    }

    /** @param  array<string, mixed>  $node */
    private function node(array $node): string
    {
        $attrs = is_array($node['attrs'] ?? null) ? $node['attrs'] : [];
        $type = $node['type'];

        if (isset(self::SIMPLE_NODES[$type])) {
            return $this->element(self::SIMPLE_NODES[$type], [], $this->children($node));
        }

        return match ($type) {
            'text' => strtr($node['text'] ?? '', self::TEXT_ESCAPES),
            'paragraph' => $this->element('p', $this->alignment($attrs), $this->children($node)),
            'heading' => $this->element('h'.$this->headingLevel($attrs['level'] ?? 1), $this->alignment($attrs), $this->children($node)),
            'ordered_list' => $this->element('ol', $this->start($attrs['start'] ?? 1), $this->children($node)),
            'horizontal_rule' => '<hr>',
            'hard_break' => '<br>',
            'image' => $this->image($attrs),
            'table' => '<table><tbody>'.$this->children($node).'</tbody></table>',
            'table_cell' => $this->element('td', $this->spans($attrs), $this->children($node)),
            'table_header' => $this->element('th', $this->spans($attrs), $this->children($node)),
            default => '',
        };
    }

    /**
     * Renders child nodes, keeping marks that adjacent nodes share open, like
     * ProseMirror's DOMSerializer: marks arrive in schema order, outermost first.
     *
     * @param  array<string, mixed>  $node
     */
    private function children(array $node): string
    {
        $html = '';
        /** @var list<array{mark: array<string, mixed>, close: string}> $active */
        $active = [];

        foreach ($node['content'] ?? [] as $child) {
            $marks = array_values(array_filter(
                is_array($child['marks'] ?? null) ? $child['marks'] : [],
                fn ($mark) => is_array($mark) && $this->openMark($mark) !== null,
            ));

            $keep = 0;
            while ($keep < count($active) && $keep < count($marks) && $this->sameMark($active[$keep]['mark'], $marks[$keep])) {
                $keep++;
            }

            while (count($active) > $keep) {
                $html .= array_pop($active)['close'];
            }

            foreach (array_slice($marks, $keep) as $mark) {
                [$open, $close] = $this->openMark($mark);
                $html .= $open;
                $active[] = ['mark' => $mark, 'close' => $close];
            }

            $html .= $this->node($child);
        }

        while ($active !== []) {
            $html .= array_pop($active)['close'];
        }

        return $html;
    }

    /**
     * @param  array<string, mixed>  $mark
     * @return array{0: string, 1: string}|null Opening and closing tag, or null for unknown marks.
     */
    private function openMark(array $mark): ?array
    {
        $type = $mark['type'] ?? null;
        $attrs = is_array($mark['attrs'] ?? null) ? $mark['attrs'] : [];

        if (is_string($type) && isset(self::SIMPLE_MARKS[$type])) {
            $tag = self::SIMPLE_MARKS[$type];

            return ["<$tag>", "</$tag>"];
        }

        return match ($type) {
            'link' => [$this->openTag('a', $this->linkAttributes($attrs)), '</a>'],
            'text_color' => [$this->openTag('span', $this->paletteClass('wysio-color-', $attrs['color'] ?? null)), '</span>'],
            'highlight' => [$this->openTag('mark', $this->paletteClass('wysio-highlight-', $attrs['color'] ?? null)), '</mark>'],
            default => null,
        };
    }

    /** Marks are equal when type and attributes match (attribute order aside). */
    private function sameMark(array $a, array $b): bool
    {
        $attrs = fn (array $mark) => is_array($mark['attrs'] ?? null) ? $mark['attrs'] : [];
        $sorted = function (array $values) {
            ksort($values);

            return $values;
        };

        return $a['type'] === $b['type'] && $sorted($attrs($a)) === $sorted($attrs($b));
    }

    /** @return array<string, string> */
    private function linkAttributes(array $attrs): array
    {
        $out = [];
        if (is_string($attrs['href'] ?? null) && $attrs['href'] !== '') {
            $out['href'] = $attrs['href'];
        }
        if (($attrs['target'] ?? null) === '_blank') {
            $out['target'] = '_blank';
            $out['rel'] = 'noopener noreferrer';
        }

        return $out;
    }

    private function image(array $attrs): string
    {
        $out = [];
        if (is_string($attrs['src'] ?? null) && $attrs['src'] !== '') {
            $out['src'] = $attrs['src'];
        }
        foreach (['alt', 'title'] as $name) {
            if (is_string($attrs[$name] ?? null)) {
                $out[$name] = $attrs[$name];
            }
        }
        foreach (['width', 'height'] as $name) {
            if (($size = $this->positiveInt($attrs[$name] ?? null)) !== null) {
                $out[$name] = (string) $size;
            }
        }
        if (in_array($attrs['align'] ?? null, self::IMAGE_ALIGNMENTS, true)) {
            $out['class'] = 'wysio-image-'.$attrs['align'];
        }

        return $this->openTag('img', $out);
    }

    /** @return array<string, string> */
    private function alignment(array $attrs): array
    {
        return in_array($attrs['align'] ?? null, self::ALIGNMENTS, true)
            ? ['class' => 'wysio-align-'.$attrs['align']]
            : [];
    }

    private function headingLevel(mixed $level): int
    {
        return is_int($level) || (is_string($level) && ctype_digit($level))
            ? max(1, min(4, (int) $level))
            : 1;
    }

    /** @return array<string, string> */
    private function start(mixed $start): array
    {
        $start = $this->positiveInt($start);

        return $start !== null && $start !== 1 ? ['start' => (string) $start] : [];
    }

    /** @return array<string, string> */
    private function spans(array $attrs): array
    {
        $out = [];
        foreach (['colspan', 'rowspan'] as $name) {
            $span = $this->positiveInt($attrs[$name] ?? null);
            if ($span !== null && $span !== 1) {
                $out[$name] = (string) $span;
            }
        }

        return $out;
    }

    /** @return array<string, string> */
    private function paletteClass(string $prefix, mixed $color): array
    {
        return is_string($color) && preg_match('/^[a-z][a-z0-9-]*$/', $color)
            ? ['class' => $prefix.$color]
            : [];
    }

    private function positiveInt(mixed $value): ?int
    {
        if (is_float($value) && floor($value) === $value) {
            $value = (int) $value;
        }
        if (is_string($value) && ctype_digit($value)) {
            $value = (int) $value;
        }

        return is_int($value) && $value >= 1 ? $value : null;
    }

    /** @param  array<string, string>  $attributes */
    private function element(string $tag, array $attributes, string $content): string
    {
        return $this->openTag($tag, $attributes).$content."</$tag>";
    }

    /** @param  array<string, string>  $attributes */
    private function openTag(string $tag, array $attributes): string
    {
        $html = "<$tag";
        foreach ($attributes as $name => $value) {
            $html .= " $name=\"".strtr($value, self::ATTRIBUTE_ESCAPES).'"';
        }

        return $html.'>';
    }
}

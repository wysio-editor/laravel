<?php

namespace Wysio\Laravel\Sanitizer;

use DOMElement;
use DOMNode;
use DOMXPath;
use Masterminds\HTML5;

/**
 * Turns the inline formatting other editors (TinyMCE, Word, Google Docs) write into
 * the editor's own markup, as the editor does when it opens the same HTML, before the
 * sanitiser drops every `style`:
 *
 * - `text-align` (or the legacy `align` attribute) on paragraphs and headings becomes a
 *   `wysio-align-*` class;
 * - `font-weight: bold|600…`, `font-style: italic`, `text-decoration: underline |
 *   line-through` and `<b>`, `<i>`, `<del>`, `<strike>` become strong / em / u / s;
 * - `color` and `background-color` with an exact palette value become the palette's
 *   `wysio-color-*` span / `wysio-highlight-*` mark. Other colours are dropped.
 *
 * - `h5` / `h6` become `h4`, and block wrappers (`div`, `section`, …) that hold only
 *   inline content become paragraphs, unless the sanitiser allows them.
 *
 * Input without styles or those tags (such as the editor's own output) is returned as is.
 *
 * @internal Not part of the public API (see API.md); may change in a minor release.
 */
final class InlineStyles
{
    /** Elements whose formatting wraps their content; anything else is a block. */
    private const INLINE = [
        'a', 'abbr', 'b', 'big', 'cite', 'code', 'del', 'dfn', 'em', 'font', 'i', 'ins', 'kbd',
        'mark', 'q', 's', 'samp', 'small', 'span', 'strike', 'strong', 'sub', 'sup', 'time', 'tt',
        'u', 'var', 'label', 'acronym', 'bdi', 'bdo', 'data', 'br', 'img', 'wbr',
    ];

    /**
     * Block wrappers from other editors and pages. Like the editor, one that holds only
     * inline content becomes a paragraph (so `<div>a</div><div>b</div>` stays two
     * paragraphs); others are unwrapped by the sanitiser.
     */
    private const WRAPPERS = [
        'div', 'section', 'article', 'header', 'footer', 'main', 'aside', 'address', 'figure',
        'figcaption', 'center', 'dd', 'dt', 'details', 'summary', 'fieldset', 'hgroup', 'pre',
    ];

    /** Elements that are replaced by the marks they stand for. */
    private const REPLACED = ['span', 'font', 'b', 'i', 'del', 'strike'];

    private const ALIGNABLE = ['p', 'h1', 'h2', 'h3', 'h4'];

    /** Mark tags, in the order the editor nests them (outermost first). */
    private const MARK_ORDER = ['strong', 'em', 'u', 's', 'span', 'mark'];

    /**
     * @param  array<string, string>  $textColors  hex (#aabbcc) => palette name
     * @param  array<string, string>  $highlightColors  hex => palette name
     */
    /** @var list<string> */
    private array $allowed = [];

    public function __construct(private readonly array $textColors = [], private readonly array $highlightColors = []) {}

    /** @param  list<string>  $allowed  Elements the sanitiser allows: those are left as they are. */
    public function convert(string $html, array $allowed = []): string
    {
        $wrappers = implode('|', [...self::WRAPPERS, 'h5', 'h6']);
        if (! preg_match('/\b(?:style|align)\s*=|<(?:b|i|del|strike|'.$wrappers.')\b/i', $html)) {
            return $html;
        }
        $this->allowed = $allowed;

        $html5 = new HTML5(['disable_html_ns' => true]);
        $fragment = $html5->loadHTMLFragment($html);

        $elements = [];
        foreach ((new DOMXPath($fragment->ownerDocument))->query('.//*', $fragment) as $element) {
            $elements[] = $element;
        }
        foreach ($elements as $element) {
            $this->convertElement($element);
        }

        return $html5->saveHTML($fragment);
    }

    private function convertElement(DOMElement $element): void
    {
        $element = $this->asEditorBlock($element);
        $tag = strtolower($element->tagName);
        $style = self::parseStyle($element->getAttribute('style'));

        if (in_array($tag, self::ALIGNABLE, true)) {
            $align = strtolower($style['text-align'] ?? $element->getAttribute('align'));
            $hasClass = preg_match('/(^|\s)wysio-align-/', $element->getAttribute('class'));
            if (in_array($align, ['center', 'right', 'justify'], true) && ! $hasClass) {
                $element->setAttribute('class', trim($element->getAttribute('class')." wysio-align-$align"));
            }
        }

        $marks = $this->marks($tag, $style, $element);

        // A span that already has the editor's class keeps it.
        $keep = preg_match('/(^|\s)wysio-/', $element->getAttribute('class'));

        if (in_array($tag, self::REPLACED, true) && ! $keep) {
            $this->replaceWith($element, $marks);
        } elseif ($marks !== []) {
            $this->wrapContent($element, $marks);
        }
    }

    /** h5/h6 become h4, and a wrapper with only inline content a paragraph, as in the editor. */
    private function asEditorBlock(DOMElement $element): DOMElement
    {
        $tag = strtolower($element->tagName);
        if (in_array($tag, $this->allowed, true)) {
            return $element;
        }

        $target = match (true) {
            in_array($tag, ['h5', 'h6'], true) => 'h4',
            in_array($tag, self::WRAPPERS, true) && $this->onlyInline($element) => 'p',
            default => null,
        };
        if ($target === null || ! in_array($target, $this->allowed, true)) {
            return $element;
        }

        $replacement = $element->ownerDocument->createElement($target);
        // Formatting styles carry over; alignment only from h5/h6 (the editor doesn't
        // read it from wrappers).
        $style = $element->getAttribute('style');
        if ($target === 'p') {
            $style = preg_replace('/(^|;)\s*text-align\s*:[^;]*/i', '$1', $style);
        } elseif ($element->hasAttribute('align')) {
            $replacement->setAttribute('align', $element->getAttribute('align'));
        }
        if (trim($style, ' ;') !== '') {
            $replacement->setAttribute('style', $style);
        }
        $this->moveChildren($element, $replacement);
        $element->parentNode->replaceChild($replacement, $element);

        return $replacement;
    }

    private function onlyInline(DOMElement $element): bool
    {
        if (trim($element->textContent) === '' && $element->getElementsByTagName('img')->length === 0) {
            return false;
        }
        foreach ($element->childNodes as $child) {
            if ($child instanceof DOMElement && ! in_array(strtolower($child->tagName), self::INLINE, true)) {
                return false;
            }
        }

        return true;
    }

    /**
     * The editor marks an element stands for, outermost first, as [tag, class|null].
     *
     * @param  array<string, string>  $style
     * @return list<array{0: string, 1: string|null}>
     */
    private function marks(string $tag, array $style, DOMElement $element): array
    {
        $weight = strtolower($style['font-weight'] ?? '');
        $decoration = strtolower(($style['text-decoration'] ?? '').' '.($style['text-decoration-line'] ?? ''));
        $color = $this->textColors[self::normalizeColor($style['color'] ?? '') ?? ''] ?? null;
        $highlight = $this->highlightColors[self::normalizeColor($style['background-color'] ?? '') ?? ''] ?? null;

        $wanted = [
            'strong' => ($tag === 'b' && $weight !== 'normal') || preg_match('/^(bold(er)?|[5-9]\d{2,})$/', $weight),
            'em' => $tag === 'i' || strtolower($style['font-style'] ?? '') === 'italic',
            'u' => str_contains($decoration, 'underline'),
            's' => in_array($tag, ['del', 'strike'], true) || str_contains($decoration, 'line-through'),
            'span' => $color !== null,
            'mark' => $highlight !== null,
        ];

        $marks = [];
        foreach (self::MARK_ORDER as $mark) {
            // An element inside the same mark adds nothing (the editor doesn't nest a mark in itself).
            if (! $wanted[$mark] || ($mark !== 'span' && $mark !== 'mark' && self::inside($element, $mark))) {
                continue;
            }
            $marks[] = [$mark, match ($mark) {
                'span' => "wysio-color-$color",
                'mark' => "wysio-highlight-$highlight",
                default => null,
            }];
        }

        return $marks;
    }

    /** Replaces an inline element with its marks around its content (or just its content). */
    private function replaceWith(DOMElement $element, array $marks): void
    {
        [$outer, $inner] = $this->chain($element, $marks);
        $this->moveChildren($element, $inner ?? $element->parentNode, $inner === null ? $element : null);
        if ($outer !== null) {
            $element->parentNode->insertBefore($outer, $element);
        }
        $element->parentNode->removeChild($element);
    }

    /** Wraps an element's inline content in its marks; block children get the same treatment. */
    private function wrapContent(DOMElement $element, array $marks): void
    {
        if (in_array(strtolower($element->tagName), self::INLINE, true)) {
            [$outer, $inner] = $this->chain($element, $marks);
            $this->moveChildren($element, $inner);
            $element->appendChild($outer);

            return;
        }

        $run = [];
        foreach (iterator_to_array($element->childNodes) as $child) {
            if ($child instanceof DOMElement && ! in_array(strtolower($child->tagName), self::INLINE, true)) {
                $this->wrapRun($run, $marks);
                $run = [];
                if (! in_array(strtolower($child->tagName), ['br', 'img', 'hr'], true)) {
                    $this->wrapContent($child, $marks);
                }

                continue;
            }
            $run[] = $child;
        }
        $this->wrapRun($run, $marks);
    }

    /** @param  list<DOMNode>  $nodes */
    private function wrapRun(array $nodes, array $marks): void
    {
        $content = array_filter($nodes, fn (DOMNode $node) => ! ($node instanceof \DOMText && trim($node->data) === ''));
        if ($content === []) {
            return;
        }
        [$outer, $inner] = $this->chain($nodes[0], $marks);
        $nodes[0]->parentNode->insertBefore($outer, $nodes[0]);
        foreach ($nodes as $node) {
            $inner->appendChild($node);
        }
    }

    /**
     * Nested mark elements, outermost first.
     *
     * @return array{0: DOMElement|null, 1: DOMElement|null} outermost and innermost
     */
    private function chain(DOMNode $context, array $marks): array
    {
        $outer = $inner = null;
        foreach ($marks as [$tag, $class]) {
            $mark = $context->ownerDocument->createElement($tag);
            if ($class !== null) {
                $mark->setAttribute('class', $class);
            }
            $inner?->appendChild($mark);
            $outer ??= $mark;
            $inner = $mark;
        }

        return [$outer, $inner];
    }

    private function moveChildren(DOMElement $from, DOMNode $to, ?DOMNode $before = null): void
    {
        foreach (iterator_to_array($from->childNodes) as $child) {
            $before === null ? $to->appendChild($child) : $to->insertBefore($child, $before);
        }
    }

    private static function inside(DOMElement $element, string $tag): bool
    {
        for ($node = $element->parentNode; $node instanceof DOMElement; $node = $node->parentNode) {
            if (strtolower($node->tagName) === $tag) {
                return true;
            }
        }

        return false;
    }

    /** @return array<string, string> property => value */
    private static function parseStyle(string $style): array
    {
        $declarations = [];
        foreach (explode(';', $style) as $declaration) {
            [$property, $value] = array_pad(explode(':', $declaration, 2), 2, null);
            if ($value !== null && trim($property) !== '') {
                $declarations[strtolower(trim($property))] = trim(preg_replace('/!\s*important\s*$/i', '', $value));
            }
        }

        return $declarations;
    }

    /** `#abc`, `#aabbcc` or `rgb(r, g, b)` → `#aabbcc`, as the editor's normalizeColor(). */
    public static function normalizeColor(string $value): ?string
    {
        $value = strtolower(trim($value));

        if (preg_match('/^#([0-9a-f])([0-9a-f])([0-9a-f])$/', $value, $m)) {
            return "#{$m[1]}{$m[1]}{$m[2]}{$m[2]}{$m[3]}{$m[3]}";
        }
        if (preg_match('/^#[0-9a-f]{6}$/', $value)) {
            return $value;
        }
        if (preg_match('/^rgba?\(\s*(\d{1,3})\s*,\s*(\d{1,3})\s*,\s*(\d{1,3})\s*(?:,\s*(1|1\.0+)\s*)?\)$/', $value, $m)
            && max((int) $m[1], (int) $m[2], (int) $m[3]) <= 255) {
            return sprintf('#%02x%02x%02x', $m[1], $m[2], $m[3]);
        }

        return null;
    }
}

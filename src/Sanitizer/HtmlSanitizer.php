<?php

namespace Wysio\Laravel\Sanitizer;

use InvalidArgumentException;
use Symfony\Component\HtmlSanitizer\HtmlSanitizer as SymfonySanitizer;
use Symfony\Component\HtmlSanitizer\HtmlSanitizerAction;
use Symfony\Component\HtmlSanitizer\HtmlSanitizerConfig;
use Wysio\Laravel\Sanitizer\AttributeSanitizers\ClassAttributeSanitizer;
use Wysio\Laravel\Sanitizer\AttributeSanitizers\ImageSourceAttributeSanitizer;
use Wysio\Laravel\Sanitizer\AttributeSanitizers\IntegerAttributeSanitizer;
use Wysio\Laravel\Sanitizer\AttributeSanitizers\LinkAttributeSanitizer;

/**
 * Server-side allow-list sanitiser for editor HTML, built on symfony/html-sanitizer.
 *
 * Immutable: every fluent method returns a copy, so one-off overrides never leak:
 *
 *     Wysio::sanitizer()->allowElement('sup')->sanitize($html);
 *
 * Elements that are not allowed are removed with their content, except for
 * BLOCKED_ELEMENTS (harmless wrappers, e.g. from content written in another
 * editor): those are removed but their content is kept.
 */
class HtmlSanitizer
{
    /** Not allowed, removed with their content: scripting, embedded documents and raw-text elements. */
    public const FORBIDDEN_ELEMENTS = [
        'script', 'noscript', 'style', 'template', 'iframe', 'frame', 'frameset', 'object', 'embed',
        'applet', 'portal', 'svg', 'math', 'noembed', 'noframes', 'xmp', 'plaintext', 'title', 'head',
        'meta', 'link', 'base', 'html', 'body',
    ];

    /** Removed but their content kept, when not allowed. */
    public const BLOCKED_ELEMENTS = [
        // The editor's own elements, for when config removes them
        'p', 'h1', 'h2', 'h3', 'h4', 'strong', 'em', 'u', 's', 'code', 'span', 'mark', 'a',
        'ul', 'ol', 'li', 'blockquote', 'table', 'thead', 'tbody', 'tr', 'th', 'td',
        // Wrappers and formatting from other editors and pasted pages
        'div', 'section', 'article', 'header', 'footer', 'main', 'nav', 'aside', 'address',
        'figure', 'figcaption', 'center', 'font', 'small', 'big', 'sub', 'sup', 'b', 'i', 'del',
        'ins', 'strike', 'tt', 'abbr', 'acronym', 'cite', 'q', 'dfn', 'kbd', 'samp', 'var', 'time',
        'label', 'pre', 'h5', 'h6', 'dl', 'dt', 'dd', 'caption', 'tfoot', 'details', 'summary',
        'form', 'fieldset', 'legend', 'picture', 'bdi', 'bdo', 'data', 'wbr',
    ];

    /** The editor's schema: allowed elements and their attributes (config('wysio.sanitizer.elements')). */
    public const DEFAULT_ELEMENTS = [
        'p' => ['class'],
        'h1' => ['class'],
        'h2' => ['class'],
        'h3' => ['class'],
        'h4' => ['class'],
        'strong' => [],
        'em' => [],
        'u' => [],
        's' => [],
        'code' => [],
        'span' => ['class'],
        'mark' => ['class'],
        'a' => ['href', 'target', 'rel'],
        'ul' => [],
        'ol' => ['start'],
        'li' => [],
        'blockquote' => [],
        'br' => [],
        'hr' => [],
        'img' => ['src', 'alt', 'title', 'width', 'height', 'class'],
        'table' => [],
        'thead' => [],
        'tbody' => [],
        'tr' => [],
        'th' => ['colspan', 'rowspan'],
        'td' => ['colspan', 'rowspan'],
    ];

    /** Elements that carry the editor's alignment classes. */
    public const ALIGNABLE_ELEMENTS = ['p', 'h1', 'h2', 'h3', 'h4'];

    /** Largest accepted value per numeric attribute. */
    public const INTEGER_ATTRIBUTES = [
        'start' => 1_000_000,
        'width' => 10_000,
        'height' => 10_000,
        'colspan' => 1_000,
        'rowspan' => 1_000,
    ];

    /** @var array<string, list<string>> element => allowed attributes */
    private array $elements;

    /** @var array<string, list<string>> element => allowed class names */
    private array $classes;

    /** @var list<string> */
    private array $linkSchemes;

    /** @var list<string> */
    private array $imageHosts;

    private bool $allowDataImages;

    private InlineStyles $inlineStyles;

    private int $maxInputLength;

    private ?SymfonySanitizer $sanitizer = null;

    /**
     * @param  array<string, mixed>  $config  The shape of config('wysio.sanitizer'), where a
     *                                        missing `elements` means DEFAULT_ELEMENTS, plus
     *                                        `text_colors` / `highlight_colors`: palette
     *                                        names, or name => hex to also convert inline
     *                                        `color` / `background-color` with those values.
     */
    public function __construct(array $config = [])
    {
        $this->elements = [];
        foreach ($config['elements'] ?? self::DEFAULT_ELEMENTS as $element => $attributes) {
            $this->elements[self::allowable($element)] = array_values(array_map(strtolower(...), $attributes));
        }
        foreach ($config['remove_elements'] ?? [] as $element) {
            unset($this->elements[strtolower($element)]);
        }
        $this->linkSchemes = array_values($config['link_schemes'] ?? ['http', 'https', 'mailto', 'tel']);
        $this->imageHosts = array_values($config['image_hosts'] ?? []);
        $this->allowDataImages = (bool) ($config['allow_data_images'] ?? false);
        $this->maxInputLength = (int) ($config['max_input_length'] ?? 1_000_000);
        $text = $config['text_colors'] ?? [];
        $highlight = $config['highlight_colors'] ?? [];
        $this->classes = self::editorClasses(
            array_is_list($text) ? $text : array_keys($text),
            array_is_list($highlight) ? $highlight : array_keys($highlight),
        );
        $this->inlineStyles = new InlineStyles(
            array_is_list($text) ? [] : self::byValue($text),
            array_is_list($highlight) ? [] : self::byValue($highlight),
        );
    }

    /**
     * Sanitises HTML into what the editor would output for it: inline formatting from
     * other editors is converted first (see InlineStyles), and the result is written
     * the way the editor's getHTML() writes it (see Serialization).
     */
    public function sanitize(string $html): string
    {
        $html = $this->sanitizer()->sanitize($this->inlineStyles->convert($html, array_keys($this->elements)));

        // An image whose src was rejected would remain as an empty <img />. The
        // sanitiser's output is well-formed with double-quoted, escaped attribute
        // values, so a strict pattern is enough to find those.
        $html = preg_replace('#<img(?: (?!src=)[a-z-]+(?:="[^"]*")?)* />#', '', $html) ?? $html;

        return Serialization::likeEditor($html);
    }

    /**
     * @param  array<string, string>  $palette  name => hex
     * @return array<string, string> hex => name
     */
    private static function byValue(array $palette): array
    {
        $byValue = [];
        foreach ($palette as $name => $hex) {
            $hex = InlineStyles::normalizeColor((string) $hex);
            if ($hex !== null) {
                $byValue[$hex] ??= $name;
            }
        }

        return $byValue;
    }

    /**
     * Allows an element (or adds attributes to an allowed one).
     *
     * @throws InvalidArgumentException for FORBIDDEN_ELEMENTS
     */
    public function allowElement(string $element, array $attributes = []): static
    {
        $element = self::allowable($element);

        return $this->with(function () use ($element, $attributes) {
            $this->elements[$element] = array_values(array_unique([
                ...$this->elements[$element] ?? [],
                ...array_map(strtolower(...), $attributes),
            ]));
        });
    }

    /** Disallows an element; its content is kept if it is in BLOCKED_ELEMENTS. */
    public function removeElement(string $element): static
    {
        return $this->with(function () use ($element) {
            unset($this->elements[strtolower($element)]);
        });
    }

    /**
     * Allows class names on an element. Also allows its `class` attribute; class names
     * that are not allowed are removed from it.
     *
     * @param  list<string>  $classes
     */
    public function allowClasses(string $element, array $classes): static
    {
        $element = strtolower($element);

        return $this->allowElement($element, ['class'])->with(function () use ($element, $classes) {
            $this->classes[$element] = array_values(array_unique([...$this->classes[$element] ?? [], ...$classes]));
        });
    }

    /** @param  list<string>  $schemes */
    public function allowLinkSchemes(array $schemes): static
    {
        return $this->with(fn () => $this->linkSchemes = array_values($schemes));
    }

    /** @param  list<string>  $hosts  Empty allows any host. */
    public function allowImageHosts(array $hosts): static
    {
        return $this->with(fn () => $this->imageHosts = array_values($hosts));
    }

    public function allowDataImages(bool $allow = true): static
    {
        return $this->with(fn () => $this->allowDataImages = $allow);
    }

    /** Longest input in bytes (-1: no limit); longer input is cut off. */
    public function maxInputLength(int $bytes): static
    {
        return $this->with(fn () => $this->maxInputLength = $bytes);
    }

    public function getMaxInputLength(): int
    {
        return $this->maxInputLength;
    }

    /** @return array<string, list<string>> */
    public function getAllowedElements(): array
    {
        return $this->elements;
    }

    public function toSymfonyConfig(): HtmlSanitizerConfig
    {
        $config = (new HtmlSanitizerConfig)
            ->defaultAction(HtmlSanitizerAction::Drop)
            ->allowLinkSchemes($this->linkSchemes)
            ->allowRelativeLinks()
            ->allowMediaSchemes($this->allowDataImages ? ['http', 'https', 'data'] : ['http', 'https'])
            ->allowMediaHosts($this->imageHosts === [] ? null : $this->imageHosts)
            ->allowRelativeMedias()
            ->withMaxInputLength($this->maxInputLength)
            ->withAttributeSanitizer(new ClassAttributeSanitizer($this->classes))
            ->withAttributeSanitizer(new IntegerAttributeSanitizer(self::INTEGER_ATTRIBUTES))
            ->withAttributeSanitizer(new LinkAttributeSanitizer)
            ->withAttributeSanitizer(new ImageSourceAttributeSanitizer);

        // Symfony applies blocked after allowed elements, so only block what isn't allowed.
        foreach (self::BLOCKED_ELEMENTS as $element) {
            if (! isset($this->elements[$element])) {
                $config = $config->blockElement($element);
            }
        }

        foreach ($this->elements as $element => $attributes) {
            $config = $config->allowElement($element, $attributes);
        }

        return $config;
    }

    /**
     * The classes the editor writes: alignment on blocks, palette colours on span/mark,
     * image alignment on img.
     *
     * @param  list<string>  $textColors
     * @param  list<string>  $highlightColors
     * @return array<string, list<string>>
     */
    public static function editorClasses(array $textColors, array $highlightColors): array
    {
        $align = ['wysio-align-left', 'wysio-align-center', 'wysio-align-right', 'wysio-align-justify'];

        return [
            ...array_fill_keys(self::ALIGNABLE_ELEMENTS, $align),
            'span' => array_map(fn ($name) => "wysio-color-$name", array_values($textColors)),
            'mark' => array_map(fn ($name) => "wysio-highlight-$name", array_values($highlightColors)),
            'img' => ['wysio-image-left', 'wysio-image-center', 'wysio-image-right'],
        ];
    }

    private static function allowable(string $element): string
    {
        $element = strtolower($element);

        if (in_array($element, self::FORBIDDEN_ELEMENTS, true)) {
            throw new InvalidArgumentException("Wysio: the <$element> element can not be allowed.");
        }

        return $element;
    }

    private function sanitizer(): SymfonySanitizer
    {
        return $this->sanitizer ??= new SymfonySanitizer($this->toSymfonyConfig());
    }

    private function with(\Closure $change): static
    {
        $clone = clone $this;
        $clone->sanitizer = null;
        $change->call($clone);

        return $clone;
    }
}

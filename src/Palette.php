<?php

namespace Wysio\Laravel;

use InvalidArgumentException;

/**
 * A text or highlight palette: the only colours the editor offers. One definition
 * (config('wysio.palettes')) feeds the editor options, the sanitiser's allowed
 * classes and the CSS for pages that display the content.
 */
final class Palette
{
    /** The editor's built-in palettes (wysio DEFAULT_TEXT_COLORS / DEFAULT_HIGHLIGHT_COLORS). */
    public const DEFAULTS = [
        'text' => [
            'gray' => '#868e96', 'red' => '#e03131', 'orange' => '#e8590c', 'green' => '#2f9e44',
            'teal' => '#0c8599', 'blue' => '#1971c2', 'violet' => '#6741d9', 'pink' => '#c2255c',
        ],
        'highlight' => [
            'yellow' => '#ffec99', 'green' => '#b2f2bb', 'blue' => '#a5d8ff', 'pink' => '#fcc2d7',
            'orange' => '#ffd8a8', 'violet' => '#d0bfff', 'red' => '#ffc9c9', 'gray' => '#e9ecef',
        ],
    ];

    /** @param  list<array{name: string, value: string, label?: string}>  $colors */
    private function __construct(public readonly string $kind, public readonly array $colors) {}

    /**
     * @param  'text'|'highlight'  $kind
     * @param  array<string, string|array{value: string, label?: string}>|null  $colors  name => hex, or name => [value, label]; null for the default
     */
    public static function make(string $kind, ?array $colors): self
    {
        if (! isset(self::DEFAULTS[$kind])) {
            throw new InvalidArgumentException("Wysio: unknown palette [$kind]; use text or highlight.");
        }

        $list = [];
        foreach ($colors ?? self::DEFAULTS[$kind] as $name => $color) {
            $value = is_array($color) ? ($color['value'] ?? null) : $color;
            $label = is_array($color) ? ($color['label'] ?? null) : null;
            $hex = is_string($value) ? self::normalize($value) : null;

            if (! is_string($name) || ! preg_match('/^[a-z][a-z0-9-]*$/', $name) || $hex === null) {
                throw new InvalidArgumentException(sprintf(
                    'Wysio: invalid %s palette colour [%s]: use a name of a-z, digits and - with a hex value like #0a7 or #00aa77.',
                    $kind,
                    is_string($name) ? $name : var_export($name, true),
                ));
            }

            $list[] = ['name' => $name, 'value' => $hex] + (is_string($label) && $label !== '' ? ['label' => $label] : []);
        }

        return new self($kind, $list);
    }

    /** @return list<string> */
    public function names(): array
    {
        return array_column($this->colors, 'name');
    }

    /** Whether this is the editor's built-in palette, which needs no editor option. */
    public function isDefault(): bool
    {
        return $this->colors === self::make($this->kind, null)->colors;
    }

    /**
     * The palette as the editor's `textColors` / `highlightColors` option.
     *
     * @return list<array{name: string, value: string, label?: string}>
     */
    public function toEditorOption(): array
    {
        return $this->colors;
    }

    /** CSS rules for the palette's classes, as the editor's paletteCSS() writes them. */
    public function css(): string
    {
        return implode("\n", array_map(
            fn (array $c) => $this->kind === 'text'
                ? ".wysio-color-{$c['name']} { color: {$c['value']}; }"
                : ".wysio-highlight-{$c['name']} { background-color: {$c['value']}; }",
            $this->colors,
        ));
    }

    /** `#abc` or `#aabbcc` (any case) → `#aabbcc`; anything else → null. */
    private static function normalize(string $value): ?string
    {
        $value = strtolower(trim($value));

        if (preg_match('/^#([0-9a-f])([0-9a-f])([0-9a-f])$/', $value, $m)) {
            return "#{$m[1]}{$m[1]}{$m[2]}{$m[2]}{$m[3]}{$m[3]}";
        }

        return preg_match('/^#[0-9a-f]{6}$/', $value) ? $value : null;
    }
}

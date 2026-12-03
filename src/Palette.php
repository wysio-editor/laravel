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
    /** The editor's built-in palettes (wysio DEFAULT_TEXT_COLORS / DEFAULT_HIGHLIGHT_COLORS), light values. */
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

    /** Dark-theme values of the built-in text colours (wysio DEFAULT_TEXT_COLORS `dark`). */
    public const DEFAULT_DARK = [
        'text' => [
            'gray' => '#adb5bd', 'red' => '#ff6b6b', 'orange' => '#ff922b', 'green' => '#51cf66',
            'teal' => '#22b8cf', 'blue' => '#4dabf7', 'violet' => '#9775fa', 'pink' => '#f06595',
        ],
        'highlight' => [],
    ];

    /** @param  list<array{name: string, value: string, label?: string, dark?: string}>  $colors */
    private function __construct(public readonly string $kind, public readonly array $colors) {}

    /**
     * @param  'text'|'highlight'  $kind
     * @param  array<string, string|array{value: string, label?: string, dark?: string}>|null  $colors  name => hex, or name => [value, label, dark]; null for the default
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
            $darkValue = is_array($color) ? ($color['dark'] ?? null) : null;
            $dark = is_string($darkValue) ? self::normalize($darkValue) : null;

            if (! is_string($name) || ! preg_match('/^[a-z][a-z0-9-]*$/', $name) || $hex === null || ($darkValue !== null && $dark === null)) {
                throw new InvalidArgumentException(sprintf(
                    'Wysio: invalid %s palette colour [%s]: use a name of a-z, digits and - with a hex value like #0a7 or #00aa77.',
                    $kind,
                    is_string($name) ? $name : var_export($name, true),
                ));
            }

            // A built-in colour keeps its built-in dark value unless one is given.
            if ($dark === null && (self::DEFAULTS[$kind][$name] ?? null) === $hex) {
                $dark = self::DEFAULT_DARK[$kind][$name] ?? null;
            }

            $list[] = ['name' => $name, 'value' => $hex]
                + (is_string($label) && $label !== '' ? ['label' => $label] : [])
                + ($dark !== null ? ['dark' => $dark] : []);
        }

        return new self($kind, $list);
    }

    /** @return list<string> */
    public function names(): array
    {
        return array_column($this->colors, 'name');
    }

    /** @return array<string, string> name => light hex value */
    public function values(): array
    {
        return array_column($this->colors, 'value', 'name');
    }

    /** Whether this is the editor's built-in palette, which needs no editor option. */
    public function isDefault(): bool
    {
        return $this->colors === self::make($this->kind, null)->colors;
    }

    /**
     * The palette as the editor's `textColors` / `highlightColors` option.
     *
     * @return list<array{name: string, value: string, label?: string, dark?: string}>
     */
    public function toEditorOption(): array
    {
        return $this->colors;
    }

    /**
     * CSS rules for the palette's classes, exactly as the editor's paletteCSS() writes
     * them: the light rules, then for colours with a dark value a rule for
     * data-theme="dark" and one for data-theme="auto" with a dark OS setting, then
     * rules that restore the light value under a nested data-theme="light".
     */
    public function css(): string
    {
        $prefix = $this->kind === 'text' ? 'wysio-color-' : 'wysio-highlight-';
        $rules = [];

        foreach ($this->colors as $c) {
            $rules[] = ".{$prefix}{$c['name']} { {$this->declarations($c['value'])} }";
        }

        foreach ($this->colors as $c) {
            if (isset($c['dark'])) {
                $rules[] = "[data-theme='dark'] .{$prefix}{$c['name']} { {$this->declarations($c['dark'])} }";
                $rules[] = "@media (prefers-color-scheme: dark) { [data-theme='auto'] .{$prefix}{$c['name']} { {$this->declarations($c['dark'])} } }";
            }
        }

        // data-theme="light" inside a dark or auto theme: back to the light value.
        foreach ($this->colors as $c) {
            if (isset($c['dark'])) {
                $rules[] = "[data-theme='dark'] [data-theme='light'] .{$prefix}{$c['name']} { {$this->declarations($c['value'])} }";
                $rules[] = "@media (prefers-color-scheme: dark) { [data-theme='auto'] [data-theme='light'] .{$prefix}{$c['name']} { {$this->declarations($c['value'])} } }";
            }
        }

        return implode("\n", $rules);
    }

    /**
     * Dark text on light highlights, white on dark ones, by WCAG relative luminance
     * (the editor's highlightTextColor()).
     */
    public static function highlightTextColor(string $background): string
    {
        $hex = self::normalize($background) ?? '#ffffff';
        $channel = function (int $offset) use ($hex): float {
            $c = hexdec(substr($hex, $offset, 2)) / 255;

            return $c <= 0.04045 ? $c / 12.92 : (($c + 0.055) / 1.055) ** 2.4;
        };
        $luminance = 0.2126 * $channel(1) + 0.7152 * $channel(3) + 0.0722 * $channel(5);

        return ($luminance + 0.05) / 0.066 >= 1.05 / ($luminance + 0.05) ? '#1f2328' : '#ffffff';
    }

    private function declarations(string $value): string
    {
        return $this->kind === 'text'
            ? "color: {$value};"
            : "background-color: {$value}; --wysio-highlight-fg: ".self::highlightTextColor($value).';';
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

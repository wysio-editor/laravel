<?php

namespace Wysio\Laravel;

use Illuminate\Contracts\Config\Repository as Config;
use Illuminate\Contracts\Foundation\Application;
use InvalidArgumentException;
use Wysio\Laravel\Rendering\JsonDocument;
use Wysio\Laravel\Rendering\JsonRenderer;
use Wysio\Laravel\Rendering\MarkdownRenderer;
use Wysio\Laravel\Rendering\PlainText;
use Wysio\Laravel\Sanitizer\HtmlSanitizer;

/**
 * Entry point behind the Wysio facade: sanitising, rendering and plain-text helpers.
 */
class Wysio
{
    private ?MarkdownRenderer $markdown = null;

    public function __construct(
        private readonly Application $app,
        private readonly Config $config,
        private readonly Assets $assets,
    ) {}

    /**
     * Sanitises editor HTML against config('wysio.sanitizer'). Run everything that
     * comes from the editor through this before storing or rendering it.
     */
    public function sanitize(string $html): string
    {
        return $this->sanitizer()->sanitize($html);
    }

    /**
     * A sanitiser configured from config('wysio.sanitizer') and the palettes, for
     * one-off overrides.
     */
    public function sanitizer(): HtmlSanitizer
    {
        return new HtmlSanitizer([
            ...$this->config->get('wysio.sanitizer', []),
            'text_colors' => $this->palette('text')->values(),
            'highlight_colors' => $this->palette('highlight')->values(),
        ]);
    }

    /** @param  'text'|'highlight'  $kind  A palette from config('wysio.palettes'). */
    public function palette(string $kind): Palette
    {
        return Palette::make($kind, $this->config->get("wysio.palettes.$kind"));
    }

    /**
     * CSS for the configured palettes' classes, for pages that display editor content
     * without loading the editor's stylesheet (which only has the default palettes).
     */
    public function paletteCss(): string
    {
        return $this->palette('text')->css()."\n".$this->palette('highlight')->css();
    }

    /**
     * ProseMirror JSON from the editor (array or JSON string) to sanitised HTML, the
     * same as the editor's getHTML(). Unknown nodes are dropped.
     *
     * @throws InvalidArgumentException when the value is not a ProseMirror document
     */
    public function renderJson(array|string $json): string
    {
        $document = JsonDocument::parse($json)
            ?? throw new InvalidArgumentException('Wysio: the value is not a ProseMirror JSON document.');

        return $this->sanitize((new JsonRenderer)->render($document));
    }

    /** Markdown (CommonMark + GFM tables) to sanitised HTML. */
    public function renderMarkdown(string $markdown): string
    {
        $this->markdown ??= new MarkdownRenderer;

        return $this->sanitize($this->markdown->toHtml($markdown));
    }

    /**
     * Plain text of editor HTML, one line per block: for excerpts, search indexes and
     * length checks. The HTML is sanitised first, so script contents never leak in.
     */
    public function toText(string $html): string
    {
        return PlainText::fromHtml($this->sanitize($html));
    }

    /** The editor version in use: config('wysio.version'), else the bundled build. */
    public function version(): string
    {
        return $this->config->get('wysio.version') ?: $this->assets->version();
    }

    /**
     * Editor options for createEditor() / data-wysio-options: config('wysio.defaults')
     * with $options on top. Null values fall back to the default, a toolbar preset name
     * becomes its item list, a null locale becomes the app locale, and custom palettes
     * from config('wysio.palettes') are added as textColors / highlightColors.
     *
     * @param  array<string, mixed>  $options
     * @return array<string, mixed>
     */
    public function editorOptions(array $options = []): array
    {
        $options = array_merge(
            $this->config->get('wysio.defaults', []),
            array_filter($options, fn ($value) => $value !== null),
        );

        $options['locale'] ??= $this->app->getLocale();

        if (array_key_exists('toolbar', $options)) {
            $options['toolbar'] = $this->toolbar($options['toolbar']);
        }

        foreach (['text' => 'textColors', 'highlight' => 'highlightColors'] as $kind => $option) {
            $palette = $this->palette($kind);
            if (! isset($options[$option]) && ! $palette->isDefault()) {
                $options[$option] = $palette->toEditorOption();
            }
        }

        return array_filter($options, fn ($value) => $value !== null);
    }

    /**
     * Resolves a toolbar: a preset name from config('wysio.toolbars'), an item list,
     * or false (no toolbar). Null means the editor's built-in default.
     *
     * @param  string|list<string>|false|null  $toolbar
     * @return list<string>|false|null
     */
    public function toolbar(string|array|false|null $toolbar): array|false|null
    {
        if (! is_string($toolbar)) {
            return $toolbar;
        }

        $presets = $this->config->get('wysio.toolbars', []);

        if (! array_key_exists($toolbar, $presets)) {
            throw new InvalidArgumentException(
                "Wysio: unknown toolbar preset [$toolbar]. Define it in config('wysio.toolbars')."
            );
        }

        return $presets[$toolbar];
    }
}

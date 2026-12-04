<?php

namespace Wysio\Laravel\View\Components;

use Illuminate\Contracts\Support\Arrayable;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Contracts\View\View;
use Illuminate\View\Component;
use InvalidArgumentException;
use JsonSerializable;
use Wysio\Laravel\Rules\WysioContent;
use Wysio\Laravel\View\PageAssets;
use Wysio\Laravel\Wysio;

/**
 * <x-wysio-editor name="body" :value="$post->body" />
 *
 * Renders a textarea that Wysio.autoInit() turns into an editor. The value sits in
 * the textarea (escaped, never parsed as HTML before the editor sanitises it), the
 * form submits it in `format`, and without JavaScript the textarea still works.
 */
class Editor extends Component
{
    /** Dot notation of `name` for old() and $errors (`items[0][body]` → `items.0.body`). */
    public string $key;

    public string $content;

    /** @var array<string, mixed> */
    public array $editorOptions;

    /** @var array{styles: string, scripts: string} */
    public array $assets;

    /**
     * @param  string|list<string>|false|null  $toolbar  A preset name from config('wysio.toolbars') or item names.
     * @param  string|null  $id  Id of the editing area, so `<label for="…">` names and focuses the editor.
     * @param  int|string|null  $minHeight  Minimum height of the editing area: pixels or a CSS length.
     * @param  array<string, mixed>  $options  Any other editor options that JSON can hold.
     */
    public function __construct(
        public string $name,
        mixed $value = null,
        public string $format = 'html',
        string|array|false|null $toolbar = null,
        ?string $placeholder = null,
        ?string $locale = null,
        ?string $label = null,
        ?string $id = null,
        int|string|null $minHeight = null,
        array $options = [],
    ) {
        if (! in_array($format, WysioContent::FORMATS, true)) {
            throw new InvalidArgumentException("Wysio: unknown format [$format] for <x-wysio-editor name=\"$name\">.");
        }

        $this->key = trim(str_replace(['[]', '[', ']'], ['', '.', ''], $name), '.');
        $this->content = $this->stringify(old($this->key, $value));

        $editorOptions = [...$options, 'format' => $format];
        // min-height="300" arrives as a string: pixels, as in the editor ('20rem' stays a CSS length).
        if (is_string($minHeight) && is_numeric($minHeight)) {
            $minHeight = (int) $minHeight;
        }
        foreach (['toolbar' => $toolbar, 'placeholder' => $placeholder, 'locale' => $locale, 'ariaLabel' => $label, 'id' => $id, 'minHeight' => $minHeight] as $option => $given) {
            if ($given !== null) {
                $editorOptions[$option] = $given;
            }
        }
        // The error state belongs on the editing area, where screen readers are.
        if ($this->hasError()) {
            $editorOptions['attributes'] = ['aria-invalid' => 'true', ...$options['attributes'] ?? []];
        }
        if ($format === 'markdown') {
            $editorOptions['plugins'] = array_values(array_unique([...$options['plugins'] ?? [], 'markdown']));
        }

        $this->editorOptions = app(Wysio::class)->editorOptions($editorOptions);

        $this->assets = app(PageAssets::class)->claim(
            in_array('markdown', $this->editorOptions['plugins'] ?? [], true),
        );
    }

    public function optionsJson(): string
    {
        return json_encode($this->editorOptions, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
    }

    public function hasError(): bool
    {
        $errors = view()->shared('errors');

        return $errors !== null && $errors->has($this->key);
    }

    public function render(): View
    {
        return view('wysio::components.editor', [
            'stacks' => config('wysio.stacks'),
        ]);
    }

    private function stringify(mixed $value): string
    {
        return match (true) {
            $value === null => '',
            is_string($value) => $value,
            $value instanceof Htmlable => $value->toHtml(),
            is_array($value), $value instanceof JsonSerializable, $value instanceof Arrayable => json_encode(
                $value instanceof Arrayable ? $value->toArray() : $value,
                JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR,
            ),
            default => (string) $value,
        };
    }
}

# Wysio Editor for Laravel

Laravel integration for Wysio Editor: Blade component, Livewire and Filament support, and a server-side HTML sanitiser.

Work in progress towards `v0.1.0-alpha.1`. Follow the project at https://www.wysio-editor.com

Requires PHP 8.2+ and Laravel 12 or 13.

## Installation

```sh
composer require wysio/laravel
```

### Configuration

```sh
php artisan vendor:publish --tag=wysio-config
```

Publishes `config/wysio.php`: where the editor assets come from, default editor options, toolbar presets and the sanitiser's allow-list. See the comments in that file.

### Editor assets (Blade only)

The Blade component needs the editor's script and stylesheet. Either publish them to `public/vendor/wysio`:

```sh
php artisan vendor:publish --tag=wysio-assets
```

or load them from jsDelivr with `WYSIO_ASSETS=cdn` in `.env`.

The published files are also tagged `laravel-assets`. The default Laravel `composer.json` runs `vendor:publish --tag=laravel-assets --force` after `composer update`, so the published editor stays in step with the package. If your app doesn't have that hook, add it or republish `wysio-assets` after updating.

Vue / Inertia apps don't need either: they load the editor from npm (`wysio`, `@wysio/vue`) and use only the PHP helpers from this package.

## Blade component

```blade
<form method="POST" action="{{ route('posts.update', $post) }}">
    @csrf
    <x-wysio-editor
        name="body"
        :value="$post->body"
        format="html"
        toolbar="default"
        placeholder="Start writing…"
        label="Body"
    />
    <button>Save</button>
</form>
```

- Renders a `<textarea>` that the editor replaces. The form submits the content in `format` (`html`, `json` or `markdown`), and without JavaScript the textarea still works.
- The value comes from `old()` first, so it survives a failed validation. When the field has errors, the wrapper gets the `wysio-field-invalid` class and the textarea gets `aria-invalid`. Array names such as `items[0][body]` work.
- `toolbar` takes a preset from `config('wysio.toolbars')` or an array of item names. Other editor options (anything JSON can hold) go in `:options="['sticky' => true]"`. Custom palettes from the config are passed on automatically.
- Other attributes (`class`, `id`, …) go on the wrapper `div`.

The component pushes the editor's stylesheet and script to the `styles` and `scripts` stacks, once per page and only on pages with an editor. The stack names are configurable in `config('wysio.stacks')`:

```blade
<head>
    …
    @stack('styles')
</head>
<body>
    …
    @stack('scripts')
</body>
```

Layouts without stacks can use `@wysioAssets` instead. Place it after the editors (for example at the end of the body), so it knows whether a Markdown editor needs the larger bundle, or use `@wysioAssets('full')`.

The script tag is `defer`; a small inline script creates the editors once it has loaded, and carries Laravel's CSP nonce (`Vite::useCspNonce()`) when you use one. With `WYSIO_ASSETS=cdn`, the tags point to jsDelivr with Subresource Integrity.

## Sanitising

Never trust what the browser sends: run all editor content through the sanitiser before storing or rendering it.

```php
use Wysio\Laravel\Facades\Wysio;

$post->body = Wysio::sanitize($request->input('body'));
```

The allow-list in `config/wysio.php` (`sanitizer`) mirrors the editor's schema:

- Elements outside the allow-list are removed with their content. Harmless wrappers such as `div`, `font`, `b` or `section` (common in content from other editors) are removed but keep their content.
- `class` only keeps the editor's own classes (alignment, image alignment, and the colours of the configured [palettes](#colour-palettes)).
- URLs are limited to the configured link schemes, and image sources to `http`, `https` and relative URLs. Base64 images need `allow_data_images`, and an image without a valid `src` is removed.
- Event handlers, `style`, `id` and other attributes are removed.

For one-off changes, use the fluent API. Each call returns a copy, so the configured sanitiser stays unchanged:

```php
Wysio::sanitizer()
    ->allowElement('sup')
    ->allowClasses('p', ['lead'])
    ->allowImageHosts(['cdn.example.com'])
    ->sanitize($html);
```

Elements that can run scripts or embed documents (`script`, `style`, `iframe`, `svg`, …) can't be allowed.

## Colour palettes

The text colour and highlight pickers only offer the colours in `config/wysio.php`:

```php
'palettes' => [
    'text' => [
        'brand' => '#0a7',
        'ink' => ['value' => '#343a40', 'label' => 'Ink'],
    ],
    'highlight' => [ /* … */ ],
],
```

This one definition drives the editor (the Blade component passes custom palettes as the editor's `textColors` / `highlightColors` options), the sanitiser (only these `wysio-color-*` / `wysio-highlight-*` classes survive) and the CSS. The defaults are the editor's own 8 + 8 colours.

The editor's stylesheet only contains the default palettes. Pages that show the content with custom palettes need the CSS for their classes:

```php
Wysio::paletteCss(); // .wysio-color-brand { color: #00aa77; } …
```

Add the output to your stylesheet, or inline it in your layout.

For Vue / Inertia apps that use `@wysio/vue`, pass the same palettes to the editor yourself, for example by sharing `Wysio::palette('text')->toEditorOption()` as an Inertia prop.

## Validation

```php
use Wysio\Laravel\Rules\WysioContent;

$request->validate([
    'body' => [new WysioContent(format: 'html', maxLength: 5000, required: true)],
    // or as a string rule; parameters in any order
    'intro' => 'wysio:html,500',
    'data' => 'wysio:json,required',
]);
```

- `format`: `html` (default), `json` (ProseMirror JSON, as an array or a string) or `markdown`.
- `required`: there must be text or an image after sanitising. `<p></p>`, whitespace or `<p><script>…</script></p>` don't count as content. Use this instead of Laravel's `required`, which accepts `<p></p>`.
- `maxLength`: counted on the plain text, in characters, not counting line breaks.
- Input larger than `sanitizer.max_input_length` (default 1 MB) fails validation instead of being cut off by the sanitiser.

Validation doesn't change the value: sanitise it before storing it.

Messages use Laravel's `validation.required` and `validation.max.string` where they fit. The package's own messages are in English and Dutch; publish them with `php artisan vendor:publish --tag=wysio-lang`.

## Eloquent cast

```php
use Wysio\Laravel\Casts\WysioHtml;

protected function casts(): array
{
    return ['body' => WysioHtml::class];
}
```

The cast sanitises HTML when you set the attribute (`$post->body = …`, `fill()`, `create()`), so only sanitised HTML reaches the database. Reading returns the stored value unchanged. Content stored before you added the cast (for example from TinyMCE) isn't sanitised until it's saved again: re-save those records once, or render them through `Wysio::sanitize()`.

```blade
{!! $post->body !!}
```

## Rendering

```php
Wysio::renderJson($json);         // ProseMirror JSON (array or string) to sanitised HTML
Wysio::renderMarkdown($markdown); // CommonMark + GFM tables, sanitised
Wysio::toText($html);             // one line per block, for excerpts and search indexes
```

`renderJson()` produces the same HTML as the editor's `getHTML()`, so you can store the editor's JSON (`format="json"`) and render it on the server. Unknown nodes are dropped; an invalid document throws an `InvalidArgumentException` (validate it with `WysioContent` first).

## Development

PHP and Composer run in Docker via `bin/dev`:

```sh
bin/dev composer install
bin/dev test              # Pest
bin/dev lint              # Pint (check); bin/dev format to fix
PHP=8.4 bin/dev test      # another PHP version
```

### Updating the bundled editor

`resources/dist/` holds the editor's browser build, copied from the `wysio` npm package. After an editor release:

```sh
bin/sync-assets.sh 0.2.0-alpha.1   # or a dist-tag: bin/sync-assets.sh alpha
bin/dev test
```

and commit the result. When the editor's schema changes, also regenerate `tests/fixtures/core-json-html.json` (the editor's `getJSON()` / `getHTML()` for an HTML corpus); the JSON renderer is tested against it. The script needs Node and npm on the host (npm verifies the download). It writes `resources/dist/manifest.json` with the exact version and a sha384 hash per file. The package reads the bundled version from that manifest, and the hashes double as Subresource Integrity values for the jsDelivr copies, which are byte-identical. A test checks that the files still match the manifest.

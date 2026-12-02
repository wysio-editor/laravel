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

## Sanitising

Never trust what the browser sends: run all editor content through the sanitiser before storing or rendering it.

```php
use Wysio\Laravel\Facades\Wysio;

$post->body = Wysio::sanitize($request->input('body'));
```

The allow-list in `config/wysio.php` (`sanitizer`) mirrors the editor's schema:

- Elements outside the allow-list are removed with their content. Harmless wrappers such as `div`, `font`, `b` or `section` (common in content from other editors) are removed but keep their content.
- `class` only keeps the editor's own classes (alignment, palette colours, image alignment).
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

and commit the result. The script needs Node and npm on the host (npm verifies the download). It writes `resources/dist/manifest.json` with the exact version and a sha384 hash per file. The package reads the bundled version from that manifest, and the hashes double as Subresource Integrity values for the jsDelivr copies, which are byte-identical. A test checks that the files still match the manifest.

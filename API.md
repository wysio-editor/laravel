# wysio/laravel 1.0: what is stable

From 1.0.0, `wysio/laravel` follows [Semantic Versioning](https://semver.org/). This document lists what the version number protects. A breaking change to anything here needs a new major version; anything not listed here can change in a minor release. Classes and methods marked `@internal` are never covered.

The editor itself (stored HTML and JSON, the JavaScript API, CSS) is covered by the `wysio` repository's `API.md`.

## 1. Sanitised output

This is the most important promise, because the output is what apps store and render.

- Everything `Wysio::sanitize()` returns is safe to render with `{!! !!}`: only the allow-listed elements and attributes, links limited to the configured schemes, image sources limited to `http`, `https` and relative URLs (plus configured data images), and only the editor's own classes.
- For content the editor can produce, the output is what the editor's `getHTML()` writes for the same input, byte for byte. `tests/fixtures/core-sanitize-parity*.json` (inputs with the editor's real output) enforce this. A difference is a bug in a patch release, not a breaking change.
- Inline formatting from other editors (TinyMCE, Word, Google Docs) is converted as the editor converts it (alignment, bold/italic/underline/strike, palette colours).
- Within 1.x the output can only get closer to the editor's. Content that is already in the editor's format never changes.

## 2. PHP API

### `Wysio` facade (`Wysio\Laravel\Facades\Wysio`, backed by `Wysio\Laravel\Wysio`)

`sanitize()`, `sanitizer()`, `palette()`, `paletteCss()`, `renderJson()`, `renderMarkdown()`, `toText()`, `version()`, `editorOptions()`, `toolbar()`.

### `Wysio\Laravel\Sanitizer\HtmlSanitizer`

- Immutable fluent API: `allowElement()`, `removeElement()`, `allowClasses()`, `allowLinkSchemes()`, `allowImageHosts()`, `allowDataImages()`, `maxInputLength()`, then `sanitize()`.
- Getters: `getMaxInputLength()`, `getAllowedElements()`.
- Constants: `DEFAULT_ELEMENTS`, `FORBIDDEN_ELEMENTS`, `BLOCKED_ELEMENTS`, `ALIGNABLE_ELEMENTS`, `INTEGER_ATTRIBUTES`; `editorClasses()`.
- The constructor's `$config` (the shape of `config('wysio.sanitizer')`).
- `toSymfonyConfig()` returns symfony/html-sanitizer's own type: it follows the symfony major versions this package supports.

### `Wysio\Laravel\Palette`

`make()`, `names()`, `values()`, `isDefault()`, `toEditorOption()`, `css()`, `highlightTextColor()`, the `kind` and `colors` properties, and the constants `DEFAULTS` and `DEFAULT_DARK`.

### Validation

- `Wysio\Laravel\Rules\WysioContent` (`format`, `maxLength`, `required`; `FORMATS`; `fromParameters()`).
- The string rule `wysio` with parameters in any order: a format, a maximum length and `required` (`wysio:json,5000,required`).
- Translation keys `wysio::validation.invalid` (`:attribute`, `:format`) and `wysio::validation.too_large` (`:attribute`). The `en`, `nl` and `fr` translations ship with the package; their wording may improve.

### Eloquent

`Wysio\Laravel\Casts\WysioHtml`: sanitises on set (inbound only), keeps `null`, rejects non-strings.

## 3. Blade

- `<x-wysio-editor>` with `name`, `value`, `format`, `toolbar` (a preset name or item names), `placeholder`, `locale`, `label`, `id` (the editing area's id, for `<label for>`), `min-height`, `options`. Other attributes go on the wrapper.
- It reads `old()` input and `$errors` for its name. With an error it sets `aria-invalid` on the editing area and the class `wysio-blade-invalid` on the wrapper.
- The wrapper classes `wysio-blade` and `wysio-blade-invalid`.
- Directives: `@wysioAssets` (optionally `@wysioAssets('full')`) and `@wysioProseStyles`.
- Which Blade stacks it pushes to (`config('wysio.stacks')`), once per page, with the CSP nonce from `Vite::cspNonce()`.

The rendered markup (textarea, inline script) is not covered beyond this.

## 4. Configuration

Every key in `config/wysio.php`, with its meaning and default: `assets`, `asset_path`, `version`, `cdn_url`, `stacks`, `defaults`, `toolbars`, `palettes` (including `dark`), and `sanitizer` (`elements`, `remove_elements`, `link_schemes`, `image_hosts`, `allow_data_images`, `max_input_length`). New keys may be added in a minor release, with a default that keeps the old behaviour. A partial config file is merged with the defaults one level deep, as Laravel does; without `sanitizer.elements`, `DEFAULT_ELEMENTS` applies.

Publish tags: `wysio-config`, `wysio-lang`, `wysio-assets`. Published assets are refreshed under `laravel-assets` only after the app published `wysio-assets` itself.

## 5. The bundled editor

The package ships a build of `wysio` (`Wysio::version()`). A minor or patch release may update it within the same major version of `wysio`; moving to a new `wysio` major version is a major release of this package.

## 6. Supported versions

PHP 8.2–8.5 and Laravel 12 and 13. Support for a PHP or Laravel version is only dropped in a minor release after that version's upstream end of life; otherwise it needs a major release.

## Not covered

Everything marked `@internal`: `Assets`, `View\PageAssets`, the classes in `Rendering`, `Sanitizer\InlineStyles`, `Sanitizer\Serialization` and `Sanitizer\AttributeSanitizers`, the Blade component's PHP class (use it through `<x-wysio-editor>`), and the service provider's internals.

## Deprecations

Something that is going away is marked `@deprecated` and keeps working until the next major version. The CHANGELOG lists every deprecation.

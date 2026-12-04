# Changelog

All notable changes to `wysio/laravel` are documented here. The format follows [Keep a Changelog](https://keepachangelog.com/en/1.1.0/), and the project uses [Semantic Versioning](https://semver.org/) with alpha pre-releases (`0.1.0-alpha.1`).

## [Unreleased]

## [1.0.0] - 2026-12-04

The first stable release, for use next to `wysio`, `@wysio/vue` and `@wysio/react` 1.0. [API.md](API.md) lists what 1.x keeps stable.

What's in it:

- **Blade:** `<x-wysio-editor>` (old input, validation errors, `id` and labels, `min-height`, toolbar presets), assets loaded once per page from `public/vendor/wysio` or jsDelivr with Subresource Integrity, `@wysioAssets` and `@wysioProseStyles`, and CSP nonces.
- **Sanitiser:** `Wysio::sanitize()`, safe to render. Its output matches the editor's own `getHTML()` byte for byte, it converts inline formatting from TinyMCE, Word and Google Docs, and its allow-list can be adjusted (`remove_elements`, the fluent API).
- **Validation and storage:** the `wysio` rule / `WysioContent` (HTML, JSON or Markdown, maximum length, required) with English, Dutch and French messages, and the `WysioHtml` Eloquent cast.
- **Rendering:** `renderJson()`, `renderMarkdown()` and `toText()` on the server.
- **Palettes:** one definition for the editor, the sanitiser and display CSS, with dark-theme values.
- **Bundled editor:** `wysio@1.0.0`.

The versions below are the pre-releases that led up to 1.0.0.

## [1.0.0-rc.1] - 2026-12-04

First release candidate for 1.0, for use next to `wysio`, `@wysio/vue` and `@wysio/react` `1.0.0-rc.0`. The API is frozen: [API.md](API.md) lists what 1.x keeps stable. Until 1.0.0 only fixes go in.

### Changed

- Bundled editor build updated to `wysio@1.0.0-rc.0` (no changes since `0.2.0-alpha.7` apart from the version).
- Install with `composer require wysio/laravel:^1.0@RC`.

## [0.1.0-alpha.8] - 2026-12-04

For use next to `wysio@0.2.0-alpha.7`, `@wysio/vue@0.1.0-alpha.3` and `@wysio/react@0.1.0-alpha.1`.

### Added

- `API.md`: what 1.0 keeps stable. Implementation classes (`Assets`, `View\PageAssets`, `Rendering\*`, `Sanitizer\InlineStyles`, `Sanitizer\Serialization`, the attribute sanitisers) are marked `@internal`.
- `<x-wysio-editor min-height="300">`: minimum height of the editing area, in pixels or as a CSS length (`20rem`).

### Changed

- `<x-wysio-editor id="…">` now sets the editing area's id, so `<label for="…">` names the editor and focuses it. Before, the id went on the wrapper `div`.
- With validation errors, `<x-wysio-editor>` puts `aria-invalid` on the editing area, where screen readers are. Add `aria-describedby` through `:options="['attributes' => [...]]"`.
- Bundled editor build updated to `wysio@0.2.0-alpha.7`:
  - the `attributes` option;
  - web component labels, the `options` attribute, `ready`/`error` events;
  - security: `formatHTML()` parses in an inert document (not used by this package).

## [0.1.0-alpha.7] - 2026-12-04

For use next to `wysio@0.2.0-alpha.6` and `@wysio/vue@0.1.0-alpha.2`.

### Fixed

- `Wysio::sanitize()` failed with `Class "Masterminds\HTML5" not found` on PHP 8.4 and 8.5 (since 0.1.0-alpha.5) for input with `style`/`align` attributes or tags such as `<b>`, `<div>` or `<h5>`, unless another package happened to install `masterminds/html5`. It is now a direct dependency.
- `Wysio::sanitize()` handles whitespace the way the editor does: in paragraphs and headings, runs of whitespace collapse and spaces are trimmed at block edges and after line breaks, so removing an inline element no longer leaves a double space. `&nbsp;` and code are kept.
- An `<a>` whose `href` was removed (such as a `javascript:` link) becomes plain text instead of a bare `<a>`, and a document that is only one empty paragraph is `''`, as with the editor's `getHTML()`.

## [0.1.0-alpha.6] - 2026-12-03

> **Broken on PHP 8.4 and 8.5:** `Wysio::sanitize()` fails with `Class "Masterminds\HTML5" not found` for input with styles or wrapper tags, unless another package installs `masterminds/html5`. Use 0.1.0-alpha.7 or later.

For use next to `wysio@0.2.0-alpha.6` and `@wysio/vue@0.1.0-alpha.2`.

### Added

- `sanitizer.remove_elements` config, applied on top of the allow-list: for example `['img']` when the editor runs with `removePlugins: ['image']`.
- `HtmlSanitizer::DEFAULT_ELEMENTS`, the default allow-list (the editor's schema). It applies when the config has no `elements`, so an app's `config/wysio.php` can hold only its differences. The shipped config references it, so a published config follows future versions.

### Changed

- `Wysio::sanitize()` output has the editor's block structure:
  - inline content at the top level and in `li`, `td`, `th` and `blockquote` is wrapped in `<p>`, and whitespace between blocks is removed;
  - a mark nested in the same mark is unwrapped;
  - `h5`/`h6` become `h4`, and `div`/`section`/… wrappers that hold only inline content become paragraphs.

  A record opened and saved in the editor without changes now stays byte-for-byte the same as sanitised content.
- Links: `rel` follows `target` as in the editor. Links with `target="_blank"` get `rel="noopener noreferrer"`, and other links get no `rel`, so `nofollow`, `ugc` and `sponsored` are no longer kept.
- `Wysio::renderMarkdown()` keeps spaces and tabs in code lines, as the editor does now. Its output no longer has newlines between blocks.
- Bundled editor build updated to `wysio@0.2.0-alpha.6`: inline code keeps its spaces, `.wysio-prose` shows them, and `text-decoration: underline line-through` gives both marks.

## [0.1.0-alpha.5] - 2026-12-03

> **Broken on PHP 8.4 and 8.5:** `Wysio::sanitize()` fails with `Class "Masterminds\HTML5" not found` for input with styles or wrapper tags, unless another package installs `masterminds/html5`. Use 0.1.0-alpha.7 or later.

For use next to `wysio@0.2.0-alpha.5` and `@wysio/vue@0.1.0-alpha.2`.

### Changed

- `Wysio::sanitize()` (and so the cast, the validation rule and the renderers) converts inline formatting from other editors the way the editor does:
  - `text-align` and `align` become alignment classes;
  - `font-weight`, `font-style`, `text-decoration`, `<b>`, `<i>`, `<del>` and `<strike>` become `<strong>`, `<em>`, `<u>` and `<s>`;
  - `color` and `background-color` with an exact palette value become the palette's classes.

  Before, older TinyMCE content lost its alignment, its colours and any bold set through `style`.
- `Wysio::sanitize()` writes its output the way the editor's `getHTML()` does:
  - `'`, `"`, `` ` ``, `+`, `=` and `@` are no longer numeric entities;
  - non-breaking spaces become `&nbsp;`;
  - void elements end in `>`, and empty attributes are written as `=""`;
  - bare `<span>`s are unwrapped, and empty inline formatting is removed.

  Sanitising the editor's own output now changes nothing, byte for byte.
- The editor's browser build is only republished under `laravel-assets` (the default `composer update` hook) once the app has published it with `--tag=wysio-assets`. Vue / Inertia apps no longer get `public/vendor/wysio` on `composer require` or `update`; apps that already have that folder from an earlier install can delete it.
- `Wysio::paletteCss()` restores the light colour values under a nested `data-theme="light"`, like the editor's `paletteCSS()`.
- Bundled editor build updated to `wysio@0.2.0-alpha.5`:
  - a nested `data-theme="light"` keeps the light colours;
  - new `id`, `ariaLabelledby` and `minHeight` options;
  - `--wysio-min-height` can be set on an ancestor.

### Fixed

- `Wysio::renderMarkdown()` renders fenced and indented code as the editor does: a paragraph with one inline code per line, separated by `<br>`. Before, it wrote a bare `<code>` outside any block, and the line breaks were lost.
- Dutch validation messages follow Laravel's Dutch word order: "Het veld :attribute …".

## [0.1.0-alpha.4] - 2026-12-03

For use next to `wysio@0.2.0-alpha.4` and `@wysio/vue@0.1.0-alpha.1`.

### Added

- French validation messages.
- Palette colours accept a `dark` value (`'ink' => ['value' => '#343a40', 'dark' => '#ced4da']`) for the editor's dark theme. The built-in text colours keep their own dark values.

### Changed

- `Wysio::paletteCss()` writes the same CSS as the editor's `paletteCSS()`: highlights also set a readable text colour (`--wysio-highlight-fg`), and colours with a dark value get rules for `data-theme="dark"` and `data-theme="auto"`.
- Bundled editor build updated to `wysio@0.2.0-alpha.4`: built-in French locale (the Blade component's `locale` follows a French app locale), `data-theme="auto"` for dark mode that follows the OS setting, readable highlight text and lighter text colours in the dark theme. Republish local assets as before (`laravel-assets` tag on `composer update`, or `--tag=wysio-assets --force`).

## [0.1.0-alpha.3] - 2026-12-03

For use next to `wysio@0.2.0-alpha.3` and `@wysio/vue@0.1.0-alpha.0`.

### Fixed

- Bundled editor build updated to `wysio@0.2.0-alpha.3`: lists keep their bullets and numbers under CSS resets such as Tailwind's preflight, in the editor and in `wysio-prose` content. Apps that publish the assets locally get the new files on `composer update` through the `laravel-assets` tag; otherwise run `php artisan vendor:publish --tag=wysio-assets --force`.

## [0.1.0-alpha.2] - 2026-12-03

For use next to `wysio@0.2.0-alpha.2` and `@wysio/vue@0.1.0-alpha.0`.

### Added

- `@wysioProseStyles` for pages that display stored content: loads the editor's `prose.css` (for the `wysio-prose` class) and prints the palette CSS in a `<style>` block with Laravel's CSP nonce.
- `prose.css` in the bundled editor build and the published assets.

### Changed

- Bundled editor build updated to `wysio@0.2.0-alpha.2`. Apps that publish the assets locally get the new files on `composer update` through the `laravel-assets` tag; otherwise run `php artisan vendor:publish --tag=wysio-assets --force`.

## [0.1.0-alpha.1] - 2026-12-02

First alpha, for use next to `wysio@0.2.0-alpha.1` and `@wysio/vue@0.1.0-alpha.0`.

### Added

- `<x-wysio-editor>` Blade component.
  - Renders a textarea that the editor replaces, and submits HTML, ProseMirror JSON or Markdown.
  - Supports `old()` input and validation errors (`wysio-blade-invalid`, `aria-invalid`), including array names.
  - Accepts toolbar presets, locale, label and other editor options.
- Editor assets.
  - Pushed once per page to configurable stacks, only on pages with an editor.
  - The larger bundle with Markdown loads only when needed.
  - Local assets (`vendor:publish --tag=wysio-assets`, also tagged `laravel-assets`) or jsDelivr with Subresource Integrity.
  - The inline init script carries Laravel's CSP nonce.
  - `@wysioAssets` for layouts without stacks.
- Bundled editor build `wysio@0.2.0-alpha.1` in `resources/dist`, with `bin/sync-assets.sh` to update it from npm.
- `Wysio::sanitize()` and a fluent, immutable `Wysio::sanitizer()`, built on `symfony/html-sanitizer`.
  - The allow-list mirrors the editor's schema.
  - Unknown elements are removed with their content. Wrappers from other editors keep their content.
  - Scripting elements can't be allowed.
  - Restricted to editor classes, URL schemes, image hosts and base64 images.
  - Images without a valid `src` are removed.
- `WysioContent` validation rule and the `wysio` string rule (`wysio:html,5000,required`).
  - Format check, content-after-sanitising for `required`, and plain-text `maxLength`.
  - Rejects input over the sanitiser's limit instead of truncating it.
  - English and Dutch messages (`--tag=wysio-lang`).
- `WysioHtml` Eloquent cast: sanitises on set.
- `Wysio::renderJson()`: ProseMirror JSON to sanitised HTML, identical to the editor's `getHTML()`.
- `Wysio::renderMarkdown()`: CommonMark + GFM to sanitised HTML.
- `Wysio::toText()`: plain text from editor HTML.
- Colour palettes in `config('wysio.palettes')`: one definition for the editor, the sanitiser and `Wysio::paletteCss()`.
- Configuration (`--tag=wysio-config`): assets, version, CDN URL, stacks, editor defaults, toolbar presets, palettes, sanitiser.
- Support for PHP 8.2–8.5 and Laravel 12 and 13. Requires `symfony/html-sanitizer` 7.4.23+ or 8.1.11+.

## 0.0.1

- Placeholder release to claim the package name.

[Unreleased]: https://github.com/wysio-editor/laravel/compare/v1.0.0...HEAD
[1.0.0]: https://github.com/wysio-editor/laravel/compare/v1.0.0-rc.1...v1.0.0
[1.0.0-rc.1]: https://github.com/wysio-editor/laravel/compare/v0.1.0-alpha.8...v1.0.0-rc.1
[0.1.0-alpha.8]: https://github.com/wysio-editor/laravel/compare/v0.1.0-alpha.7...v0.1.0-alpha.8
[0.1.0-alpha.7]: https://github.com/wysio-editor/laravel/compare/v0.1.0-alpha.6...v0.1.0-alpha.7
[0.1.0-alpha.6]: https://github.com/wysio-editor/laravel/compare/v0.1.0-alpha.5...v0.1.0-alpha.6
[0.1.0-alpha.5]: https://github.com/wysio-editor/laravel/compare/v0.1.0-alpha.4...v0.1.0-alpha.5
[0.1.0-alpha.4]: https://github.com/wysio-editor/laravel/compare/v0.1.0-alpha.3...v0.1.0-alpha.4
[0.1.0-alpha.3]: https://github.com/wysio-editor/laravel/compare/v0.1.0-alpha.2...v0.1.0-alpha.3
[0.1.0-alpha.2]: https://github.com/wysio-editor/laravel/compare/v0.1.0-alpha.1...v0.1.0-alpha.2
[0.1.0-alpha.1]: https://github.com/wysio-editor/laravel/compare/v0.0.1...v0.1.0-alpha.1

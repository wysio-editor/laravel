# Wysio Editor for Laravel: project context for Claude

This file gives Claude Code what it needs to build the Laravel package of Wysio Editor. Place it in the root of this repo (~/code/wysio-laravel/CLAUDE.md).

## Context

**Wysio Editor** (short: **Wysio**) is a ProseMirror-based WYSIWYG editor, built as a self-hosted, MIT-licensed replacement for TinyMCE. The editor itself is a JavaScript/TypeScript monorepo in `~/code/wysio` (GitHub `wysio-editor/wysio`, npm package `wysio`). Its CLAUDE.md holds the full product context, decisions and roadmap; read it when you need background.

This repo is the **Laravel integration**: Composer package `wysio/laravel`, GitHub `wysio-editor/laravel` (public), published on Packagist with an auto-update webhook. Currently a placeholder (composer.json, README, MIT LICENSE, empty `src/`, tag v0.0.1).

Owner: Rens Verhaeven, an experienced Laravel/Vue developer. Website: www.wysio-editor.com.

## Role of this package

- First-class Laravel support is a key differentiator of Wysio. This package is what makes Laravel developers pick Wysio over TinyMCE.
- It is an add-on, not a replacement for the npm packages:
  - **Blade / server-rendered apps** use the Blade component, which loads the editor's JS/CSS shipped with or referenced by this package.
  - **Vue / Inertia apps** load the editor from npm (`@wysio/vue`) via Vite and use only the PHP helpers from this package (sanitiser, validation rule, cast, renderers). The package must never inject its own JS/CSS unless the Blade component is used.
- Free and MIT. Paid extras (Pro Filament field, media manager backend) come later in a separate private package.

## Development environment

- Windows laptop with WSL Ubuntu; code in `~/code/` inside Ubuntu; VS Code connected to WSL.
- PHP and Composer are **not** installed in Ubuntu; run them through Docker:
  - Composer: `docker run --rm --user "$(id -u):$(id -g)" -e COMPOSER_HOME=/tmp/composer -v "$PWD":/app -w /app composer:2 <command>`
  - Tests: same image, `vendor/bin/pest`. If an extension is missing, create a small `docker/Dockerfile` (php:8.3-cli + composer + needed extensions) and a `Makefile` or composer scripts so `make test` / `make composer ARGS="..."` work.
- GitHub CLI (`gh`) is logged in. Packagist updates automatically on push and tags.

## Status

**1.0.0 released on 2026-12-04**, next to `wysio` 1.0.0 on npm. What 1.x keeps stable is in `API.md`; anything listed there only changes in a major version. The parity fixtures (`tests/fixtures/core-sanitize-parity*.json`, generated with the editor's real `getHTML()`) enforce that `Wysio::sanitize()` writes what the editor writes; regenerate them after every editor sync and expect no differences. CI runs PHP 8.2–8.5 × Laravel 12/13: check its result on every PR (local `bin/dev` is PHP 8.3 only).

The phase 2 spec below is kept as reference; the code is the source of truth.

## Phase 2 scope (completed)

Target: `wysio/laravel` v0.1.0-alpha, usable in Rens's own projects next to the `wysio` npm alpha.

Dependencies on the core (built in parallel in `~/code/wysio`, phase 2 items 9 and 12 there):

- IIFE build with global `Wysio` and a CSS file.
- `name` / `format` options that sync a hidden input, and `Wysio.autoInit()` reading `data-wysio` / `data-wysio-options`.

Until those exist, build against a pinned alpha or a local build; keep the integration points in one place so they are easy to adjust.

### 1. Package skeleton

```
src/
  WysioServiceProvider.php
  Wysio.php                     # main class behind the facade
  Facades/Wysio.php
  View/Components/Editor.php
  Sanitizer/HtmlSanitizer.php
  Rendering/JsonRenderer.php    # ProseMirror JSON -> HTML
  Rendering/MarkdownRenderer.php
  Rules/WysioContent.php
  Casts/WysioHtml.php
config/wysio.php
resources/views/components/editor.blade.php
resources/dist/                 # wysio.iife.js + wysio.css, copied from the npm release
tests/                          # Pest + Orchestra Testbench
.github/workflows/tests.yml
```

- PHP `^8.2`; support the Laravel versions that are currently maintained (check laravel.com/docs/releases at the time of building; at least the latest two majors).
- Auto-discovery of the service provider and facade via `extra.laravel` in composer.json.
- Dependencies: `symfony/html-sanitizer` (MIT) for sanitising, `league/commonmark` (BSD-3) for Markdown. No GPL dependencies.

### 2. Config (`config/wysio.php`, publish tag `wysio-config`)

- `assets`: `'local'` (default, served from `public/vendor/wysio` after `vendor:publish --tag=wysio-assets`) or `'cdn'` (jsDelivr URL of the pinned `wysio` version).
- `version`: the pinned npm version of the editor that matches `resources/dist`.
- `defaults`: default editor options (toolbar preset, locale from `app()->getLocale()`, placeholder).
- `sanitizer`: allowed elements/attributes (defaults match the editor schema), allowed link schemes (`http`, `https`, `mailto`, `tel`), allowed image hosts (empty = any), `allow_data_images` (false).
- `upload` (optional, later): disk and path for the image upload endpoint. Not required for v0.1.

### 3. Blade component

```blade
<x-wysio-editor
    name="body"
    :value="old('body', $post->body)"
    format="html"
    toolbar="default"
    placeholder="Start writing…"
/>
```

- Renders a wrapper `div` with `data-wysio` and `data-wysio-options` (JSON-encoded, escaped), plus the hidden input via the core's `name` option.
- Pushes the script and stylesheet **once per page**, only when the component is used (`@once` + `@push('scripts')` / `@push('styles')`, with a documented fallback directive `@wysioAssets` for layouts without stacks).
- Calls `Wysio.autoInit()` once after the script loads.
- Works with Laravel's `old()` input and validation errors (adds an error class when `$errors->has($name)`).

### 4. Assets

- A small script (`bin/sync-assets.sh` or a composer script) that downloads the pinned `wysio` version's IIFE + CSS from npm (via `npm pack` in Docker or the registry tarball) into `resources/dist/`. Run on each editor release; commit the result.
- `vendor:publish --tag=wysio-assets` copies them to `public/vendor/wysio/`.
- With `assets = 'cdn'`, the component uses the jsDelivr URL for `config('wysio.version')` instead.

### 5. Sanitiser

- `Wysio::sanitize(string $html): string`, built on `symfony/html-sanitizer`.
- Default allow-list mirrors the editor schema: p, h1 to h4, strong, em, u, s, code, a, ul, ol, li, blockquote, br, hr, img, table, thead, tbody, tr, th, td, plus the class names the editor uses for alignment and colours.
- Strips `javascript:` and other disallowed URL schemes, event handlers, `style` (except palette values if the editor uses validated styles), and unknown elements.
- Configurable via config and a fluent API for one-off overrides.
- This is the security boundary: **never trust client-side output**. Every value that comes from the editor must go through the sanitiser before storage or rendering.

### 6. Validation rule

- `new WysioContent(format: 'html', maxLength: null, required: false)`: valid when the content parses, is non-empty after sanitising (if required), and is within the max text length (counted on plain text, not HTML).
- Also usable as string rule `wysio` via a registered rule extension, if clean to implement.

### 7. Eloquent cast

- `WysioHtml::class`: sanitises on set, returns the stored HTML on get. Example: `protected $casts = ['body' => WysioHtml::class];`.

### 8. Renderers

- `Wysio::renderJson(array|string $json): string`: ProseMirror JSON (as produced by the editor) to HTML, node by node, matching the editor's schema; unknown nodes are dropped. Output goes through the sanitiser.
- `Wysio::renderMarkdown(string $md): string`: Markdown to HTML via `league/commonmark` (GFM tables), then sanitised.
- `Wysio::toText(string $html): string`: plain text, for excerpts and search indexes.

### 9. Tests and CI

- Pest + Orchestra Testbench.
- Sanitiser: XSS cases (OWASP cheat sheet payloads, `javascript:` links, event handlers, SVG tricks), allow-list round-trips.
- Blade component: renders expected markup, escapes options, pushes assets once even with two editors on a page, no assets when the component isn't used.
- Rule, cast and renderers: happy paths and edge cases.
- GitHub Actions matrix: supported PHP versions x supported Laravel versions.

### 10. Docs and release

- README: install, quick start for Blade, quick start for Vue/Inertia (npm editor + PHP helpers), config reference, security note.
- CHANGELOG.md.
- Tag `v0.1.0-alpha.1` when Rens has it running in one of his own projects; Packagist picks it up automatically.

### Acceptance criteria for phase 2

Status: **met** with 0.1.0-alpha.7 (Indigo, a Laravel + Inertia + Vue app, runs on `@wysio/vue` with this package's PHP helpers).

- A fresh Laravel app can `composer require wysio/laravel`, publish assets, drop `<x-wysio-editor name="body" />` in a form, submit, validate with `WysioContent`, store via the `WysioHtml` cast, and render safely.
- A Laravel + Inertia + Vue app uses `@wysio/vue` from npm with only the PHP helpers from this package, and no extra editor JS/CSS is loaded from the package.
- All tests pass in CI.

## Next (1.x)

New features are minor releases (see `API.md`), in order:

- Image upload endpoint (route + controller, configurable disk) for the editor's upload adapter.
- Livewire binding (`wire:model` support).
- Filament form field (free basic field; richer field as Pro).
- Pro integrations from the private package.

## Conventions

- PSR-12 / Laravel Pint for code style.
- Small, focused commits; tags follow the version scheme above.
- MIT-compatible dependencies only.
- Ask before deleting or overwriting files.
- Rens is an experienced Laravel developer: skip beginner explanations; English or Dutch is fine.

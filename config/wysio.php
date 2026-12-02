<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Editor assets (Blade component only)
    |--------------------------------------------------------------------------
    |
    | Where <x-wysio-editor> loads the editor's script and stylesheet from.
    | Vue / Inertia apps load the editor from npm and never use these.
    |
    | "local": public/vendor/wysio, after `php artisan vendor:publish --tag=wysio-assets`.
    | "cdn":   jsDelivr, at `cdn_url` for `version`.
    |
    */

    'assets' => env('WYSIO_ASSETS', 'local'),

    // Public path of the published assets, for "local".
    'asset_path' => 'vendor/wysio',

    // npm version of the editor for "cdn". Null uses the version bundled with this
    // package (resources/dist), which also enables Subresource Integrity checks.
    'version' => env('WYSIO_VERSION'),

    'cdn_url' => 'https://cdn.jsdelivr.net/npm/wysio@{version}/dist/{file}',

    /*
    |--------------------------------------------------------------------------
    | Editor defaults
    |--------------------------------------------------------------------------
    |
    | Default options for <x-wysio-editor>; attributes on the component win.
    | Any option the editor accepts as JSON can go here (e.g. "sticky",
    | "toolbarMode"). A null locale follows app()->getLocale() per request.
    |
    */

    'defaults' => [
        'toolbar' => 'default',
        'locale' => null,
        'placeholder' => null,
        'format' => 'html',
    ],

    /*
    |--------------------------------------------------------------------------
    | Toolbar presets
    |--------------------------------------------------------------------------
    |
    | Named toolbars for the `toolbar` option: item names as in the editor,
    | with "|" as separator. Null uses the editor's built-in default toolbar.
    |
    */

    'toolbars' => [
        'default' => null,

        'minimal' => [
            'bold', 'italic', '|', 'bulletList', 'orderedList', '|', 'link', '|', 'undo', 'redo',
        ],

        'full' => [
            'heading', '|', 'bold', 'italic', 'underline', 'strike', 'code', '|',
            'textColor', 'highlight', 'clearFormatting', '|',
            'align', 'bulletList', 'orderedList', 'blockquote', 'horizontalRule', 'table', '|',
            'link', 'image', '|', 'source', '|', 'undo', 'redo',
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | Sanitiser
    |--------------------------------------------------------------------------
    |
    | Wysio::sanitize() is the security boundary for everything the editor
    | sends. The defaults mirror the editor's schema; anything else is removed.
    |
    */

    'sanitizer' => [

        // Allowed elements and their allowed attributes. `class` is further limited
        // to the editor's own classes: wysio-align-* (p, h1-h4), wysio-color-* (span),
        // wysio-highlight-* (mark) and wysio-image-* (img).
        'elements' => [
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
        ],

        // Palette names allowed in wysio-color-{name} / wysio-highlight-{name}.
        // Keep in sync with custom palettes passed to the editor's colour plugins.
        'text_colors' => ['gray', 'red', 'orange', 'green', 'teal', 'blue', 'violet', 'pink'],
        'highlight_colors' => ['yellow', 'green', 'blue', 'pink', 'orange', 'violet', 'red', 'gray'],

        // URL schemes allowed in links. Relative links are allowed too.
        'link_schemes' => ['http', 'https', 'mailto', 'tel'],

        // Hosts allowed for image sources; empty allows any host. Relative URLs
        // are always allowed.
        'image_hosts' => [],

        // Allow base64 raster images (data:image/png etc.) in img src.
        'allow_data_images' => false,

        // Longest input in bytes; longer input is cut off before sanitising.
        // -1 means no limit. (Symfony's own default, 20 000, is too low for articles.)
        'max_input_length' => 1_000_000,
    ],

];

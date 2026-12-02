# Wysio Editor for Laravel

Laravel integration for Wysio Editor: Blade component, Livewire and Filament support, and a server-side HTML sanitiser.

Coming soon. Follow the project at https://www.wysio-editor.com

## Development

PHP and Composer run in Docker via `bin/dev`:

```sh
bin/dev composer install
bin/dev test              # Pest
bin/dev lint              # Pint (check); bin/dev format to fix
PHP=8.4 bin/dev test      # another PHP version
```

The editor's browser build in `resources/dist/` comes from npm. After an editor release, update it with `bin/sync-assets.sh <version>` (needs Node/npm) and commit the result.

Supports PHP 8.2+ and Laravel 12 and 13.

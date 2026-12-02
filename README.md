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

Supports PHP 8.2+ and Laravel 12 and 13.

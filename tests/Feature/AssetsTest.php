<?php

use Illuminate\Support\Facades\File;
use Wysio\Laravel\Assets;

it('reads the bundled version and integrity hashes from the manifest', function () {
    $assets = app(Assets::class);

    expect($assets->version())->toMatch('/^\d+\.\d+\.\d+(-[\w.]+)?$/')
        ->and($assets->files())->toEqualCanonicalizing(['wysio.iife.js', 'wysio.full.iife.js', 'style.css', 'prose.css'])
        ->and($assets->integrity('style.css'))->toStartWith('sha384-');
});

it('ships files that match the manifest hashes', function () {
    $assets = app(Assets::class);

    foreach ($assets->files() as $file) {
        $hash = 'sha384-'.base64_encode(hash_file('sha384', $assets->distPath($file), true));

        expect($hash)->toBe($assets->integrity($file), "$file does not match manifest.json");
    }
});

it('throws for files outside the build', function () {
    app(Assets::class)->integrity('evil.js');
})->throws(RuntimeException::class);

it('throws a helpful error when the manifest is missing', function () {
    (new Assets(sys_get_temp_dir().'/wysio-missing'))->version();
})->throws(RuntimeException::class, 'bin/sync-assets.sh');

describe('vendor:publish', function () {
    beforeEach(fn () => File::deleteDirectory(public_path('vendor/wysio')));
    afterEach(fn () => File::deleteDirectory(public_path('vendor/wysio')));

    it('publishes the assets under wysio-assets', function () {
        $this->artisan('vendor:publish', ['--tag' => 'wysio-assets', '--force' => true])->assertSuccessful();

        foreach ([...app(Assets::class)->files(), 'manifest.json', 'LICENSE'] as $file) {
            expect(public_path("vendor/wysio/$file"))->toBeFile();
        }
    });

    it('leaves apps that never published the assets alone under laravel-assets', function () {
        $this->refreshApplication();
        $this->artisan('vendor:publish', ['--tag' => 'laravel-assets', '--force' => true])->assertSuccessful();

        expect(public_path('vendor/wysio'))->not->toBeDirectory();
    });

    it('updates published assets under laravel-assets (composer update)', function () {
        File::ensureDirectoryExists(public_path('vendor/wysio'));
        File::put(public_path('vendor/wysio/style.css'), 'outdated');
        $this->refreshApplication();

        $this->artisan('vendor:publish', ['--tag' => 'laravel-assets', '--force' => true])->assertSuccessful();

        expect(File::get(public_path('vendor/wysio/style.css')))->not->toBe('outdated')
            ->and(public_path('vendor/wysio/wysio.iife.js'))->toBeFile();
    });
});

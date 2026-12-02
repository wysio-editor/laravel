<?php

use Illuminate\Support\Facades\File;
use Wysio\Laravel\Assets;
use Wysio\Laravel\Facades\Wysio;

it('merges the package config', function () {
    expect(config('wysio.assets'))->toBe('local')
        ->and(config('wysio.sanitizer.link_schemes'))->toBe(['http', 'https', 'mailto', 'tel'])
        ->and(config('wysio.sanitizer.allow_data_images'))->toBeFalse();
});

it('publishes the config with the wysio-config tag', function () {
    File::delete(config_path('wysio.php'));

    $this->artisan('vendor:publish', ['--tag' => 'wysio-config'])->assertSuccessful();

    expect(config_path('wysio.php'))->toBeFile();
    File::delete(config_path('wysio.php'));
});

describe('version', function () {
    it('defaults to the bundled build', function () {
        expect(Wysio::version())->toBe(app(Assets::class)->version());
    });

    it('can be pinned in config', function () {
        config(['wysio.version' => '9.9.9']);

        expect(Wysio::version())->toBe('9.9.9');
    });
});

describe('editorOptions', function () {
    it('starts from the defaults with the app locale', function () {
        app()->setLocale('nl');

        expect(Wysio::editorOptions())->toEqual(['format' => 'html', 'locale' => 'nl']);
    });

    it('lets given options win and ignores nulls', function () {
        $options = Wysio::editorOptions([
            'placeholder' => 'Start writing…',
            'format' => null,
            'locale' => 'en',
            'sticky' => true,
        ]);

        expect($options)->toBe([
            'locale' => 'en',
            'placeholder' => 'Start writing…',
            'format' => 'html',
            'sticky' => true,
        ]);
    });

    it('resolves toolbar presets', function () {
        expect(Wysio::editorOptions(['toolbar' => 'minimal'])['toolbar'])
            ->toBe(config('wysio.toolbars.minimal'));
    });

    it('passes item lists and false through', function () {
        expect(Wysio::editorOptions(['toolbar' => ['bold', 'italic']])['toolbar'])->toBe(['bold', 'italic'])
            ->and(Wysio::editorOptions(['toolbar' => false])['toolbar'])->toBeFalse();
    });

    it('omits the toolbar for a preset that uses the editor default', function () {
        expect(Wysio::editorOptions(['toolbar' => 'default']))->not->toHaveKey('toolbar');
    });

    it('rejects unknown presets', function () {
        Wysio::editorOptions(['toolbar' => 'nope']);
    })->throws(InvalidArgumentException::class, 'unknown toolbar preset [nope]');
});

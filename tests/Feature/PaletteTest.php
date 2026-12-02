<?php

use Wysio\Laravel\Facades\Wysio;
use Wysio\Laravel\Palette;

it('defaults to the editor palettes', function () {
    expect(Wysio::palette('text')->isDefault())->toBeTrue()
        ->and(Wysio::palette('highlight')->isDefault())->toBeTrue()
        ->and(Wysio::palette('text')->names())->toBe(array_keys(Palette::DEFAULTS['text']))
        ->and(Palette::make('text', null)->colors)->toBe(Wysio::palette('text')->colors);
});

it('adds no palette options to the editor for the defaults', function () {
    expect(Wysio::editorOptions())->not->toHaveKeys(['textColors', 'highlightColors']);
});

it('passes custom palettes to the editor', function () {
    config(['wysio.palettes.text' => ['brand' => '#0A7', 'ink' => ['value' => '#343a40', 'label' => 'Ink']]]);

    expect(Wysio::editorOptions())
        ->toHaveKey('textColors', [
            ['name' => 'brand', 'value' => '#00aa77'],
            ['name' => 'ink', 'value' => '#343a40', 'label' => 'Ink'],
        ])
        ->not->toHaveKey('highlightColors');
});

it('lets an explicit option win over the config', function () {
    config(['wysio.palettes.text' => ['brand' => '#0a7']]);
    $own = [['name' => 'own', 'value' => '#123456']];

    expect(Wysio::editorOptions(['textColors' => $own])['textColors'])->toBe($own);
});

it('treats a reordered or changed default palette as custom', function () {
    config(['wysio.palettes.highlight' => array_reverse(Palette::DEFAULTS['highlight'], true)]);

    expect(Wysio::palette('highlight')->isDefault())->toBeFalse()
        ->and(Wysio::editorOptions())->toHaveKey('highlightColors');
});

it('feeds the sanitiser', function () {
    config(['wysio.palettes.text' => ['brand' => '#0a7'], 'wysio.palettes.highlight' => ['sun' => '#fff3bf']]);

    expect(Wysio::sanitize('<p><span class="wysio-color-brand">a</span><span class="wysio-color-red">b</span><mark class="wysio-highlight-sun">c</mark><mark class="wysio-highlight-yellow">d</mark></p>'))
        ->toBe('<p><span class="wysio-color-brand">a</span><span>b</span><mark class="wysio-highlight-sun">c</mark><mark>d</mark></p>');
});

it('writes CSS like the editor\'s paletteCSS()', function () {
    config(['wysio.palettes.text' => ['brand' => '#0a7'], 'wysio.palettes.highlight' => ['sun' => '#FFF3BF']]);

    expect(Wysio::paletteCss())->toBe(".wysio-color-brand { color: #00aa77; }\n.wysio-highlight-sun { background-color: #fff3bf; }");
});

it('rejects invalid colours', function (array $colors) {
    Palette::make('text', $colors);
})->throws(InvalidArgumentException::class, 'invalid text palette colour')->with([
    'css injection' => [['brand' => 'red; background: url(x)']],
    'named colour' => [['brand' => 'red']],
    'rgb' => [['brand' => 'rgb(0, 0, 0)']],
    'bad name' => [['Brand Colour' => '#000']],
    'numeric key' => [['#000']],
    'missing value' => [['brand' => ['label' => 'Brand']]],
]);

it('rejects unknown palette kinds', function () {
    Palette::make('background', null);
})->throws(InvalidArgumentException::class, 'unknown palette [background]');

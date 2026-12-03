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
        ->toBe('<p><span class="wysio-color-brand">a</span>b<mark class="wysio-highlight-sun">c</mark><mark>d</mark></p>');
});

it('writes CSS like the editor\'s paletteCSS()', function () {
    config(['wysio.palettes.text' => ['brand' => '#0a7'], 'wysio.palettes.highlight' => ['sun' => '#FFF3BF']]);

    expect(Wysio::paletteCss())->toBe(".wysio-color-brand { color: #00aa77; }\n.wysio-highlight-sun { background-color: #fff3bf; --wysio-highlight-fg: #1f2328; }");
});

// Same input and output as the editor's unit test for paletteCSS() with a dark value.
it('writes dark-theme rules for colours with a dark value', function () {
    expect(Palette::make('text', ['brand' => ['value' => '#123', 'dark' => '#9CF']])->css())->toBe(implode("\n", [
        '.wysio-color-brand { color: #112233; }',
        "[data-theme='dark'] .wysio-color-brand { color: #99ccff; }",
        "@media (prefers-color-scheme: dark) { [data-theme='auto'] .wysio-color-brand { color: #99ccff; } }",
        "[data-theme='dark'] [data-theme='light'] .wysio-color-brand { color: #112233; }",
        "@media (prefers-color-scheme: dark) { [data-theme='auto'] [data-theme='light'] .wysio-color-brand { color: #112233; } }",
    ]))
        ->and(Palette::make('text', ['brand' => ['value' => '#123', 'dark' => '#9cf']])->toEditorOption())
        ->toBe([['name' => 'brand', 'value' => '#112233', 'dark' => '#99ccff']]);
});

it('keeps the built-in dark values for built-in text colours', function () {
    config(['wysio.palettes.text' => ['red' => '#e03131', 'brand' => '#0a7', 'blue' => '#000000']]);

    expect(Wysio::palette('text')->colors)->toBe([
        ['name' => 'red', 'value' => '#e03131', 'dark' => '#ff6b6b'],
        ['name' => 'brand', 'value' => '#00aa77'],
        ['name' => 'blue', 'value' => '#000000'],
    ])
        ->and(Palette::make('text', null)->colors[0])->toBe(['name' => 'gray', 'value' => '#868e96', 'dark' => '#adb5bd']);
});

it('picks a readable text colour for highlights', function () {
    expect(Palette::highlightTextColor('#1c3d5a'))->toBe('#ffffff');

    foreach (Palette::DEFAULTS['highlight'] as $value) {
        expect(Palette::highlightTextColor($value))->toBe('#1f2328');
    }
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
    'invalid dark value' => [['brand' => ['value' => '#000', 'dark' => 'white']]],
]);

it('rejects unknown palette kinds', function () {
    Palette::make('background', null);
})->throws(InvalidArgumentException::class, 'unknown palette [background]');

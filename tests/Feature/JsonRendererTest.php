<?php

use Wysio\Laravel\Facades\Wysio;
use Wysio\Laravel\Rendering\JsonDocument;
use Wysio\Laravel\Rendering\JsonRenderer;

/**
 * Fixtures exported from the editor itself (getJSON() / getHTML() for an HTML corpus).
 * Regenerate them when the editor's schema changes.
 */
function coreFixtures(): array
{
    $file = json_decode(file_get_contents(__DIR__.'/../fixtures/core-json-html.json'), true);

    return array_map(fn ($f) => [$f['json'], $f['html']], $file['fixtures']);
}

function renderRaw(array $json): string
{
    return (new JsonRenderer)->render(JsonDocument::parse($json));
}

describe('matches the editor', function () {
    it('renders exactly what getHTML() returns', function (array $json, string $html) {
        expect(renderRaw($json))->toBe($html);
    })->with(coreFixtures());

    it('renders the same as sanitising getHTML()', function (array $json, string $html) {
        expect(Wysio::renderJson($json))->toBe(Wysio::sanitize($html));
    })->with(coreFixtures());
});

it('accepts a JSON string', function () {
    expect(Wysio::renderJson('{"type":"doc","content":[{"type":"paragraph","content":[{"type":"text","text":"Hi"}]}]}'))
        ->toBe('<p>Hi</p>');
});

it('rejects values that are not a document', function (string|array $json) {
    Wysio::renderJson($json);
})->throws(InvalidArgumentException::class)->with([
    'invalid JSON' => '{',
    'not a doc' => [['type' => 'paragraph']],
]);

it('drops unknown nodes with their content and ignores unknown marks', function () {
    $json = ['type' => 'doc', 'content' => [
        ['type' => 'iframe', 'attrs' => ['src' => 'https://evil.test']],
        ['type' => 'mystery_block', 'content' => [['type' => 'text', 'text' => 'hidden']]],
        ['type' => 'paragraph', 'content' => [
            ['type' => 'text', 'text' => 'a', 'marks' => [['type' => 'blink'], ['type' => 'bold']]],
            ['type' => 'mention', 'attrs' => ['id' => 1]],
        ]],
    ]];

    expect(Wysio::renderJson($json))->toBe('<p><strong>a</strong></p>');
});

it('keeps shared marks open across adjacent text', function () {
    $json = ['type' => 'doc', 'content' => [['type' => 'paragraph', 'content' => [
        ['type' => 'text', 'text' => 'a', 'marks' => [['type' => 'bold']]],
        ['type' => 'text', 'text' => 'b', 'marks' => [['type' => 'bold'], ['type' => 'italic']]],
        ['type' => 'text', 'text' => 'c', 'marks' => [['type' => 'italic']]],
    ]]]];

    expect(renderRaw($json))->toBe('<p><strong>a<em>b</em></strong><em>c</em></p>');
});

it('closes a link when its href changes', function () {
    $link = fn ($href) => [['type' => 'link', 'attrs' => ['href' => $href, 'target' => null]]];
    $json = ['type' => 'doc', 'content' => [['type' => 'paragraph', 'content' => [
        ['type' => 'text', 'text' => 'a', 'marks' => $link('/a')],
        ['type' => 'text', 'text' => 'b', 'marks' => $link('/b')],
    ]]]];

    expect(renderRaw($json))->toBe('<p><a href="/a">a</a><a href="/b">b</a></p>');
});

it('sanitises attribute values from the JSON', function () {
    $json = ['type' => 'doc', 'content' => [['type' => 'paragraph', 'content' => [
        ['type' => 'text', 'text' => 'x', 'marks' => [['type' => 'link', 'attrs' => ['href' => 'javascript:alert(1)']]]],
        ['type' => 'image', 'attrs' => ['src' => 'javascript:alert(1)', 'alt' => '"><script>alert(1)</script>']],
        ['type' => 'text', 'text' => '<script>alert(1)</script>', 'marks' => [['type' => 'text_color', 'attrs' => ['color' => 'red" onclick="x']]]],
    ]]]];

    $html = Wysio::renderJson($json);

    expect($html)->toBe('<p><a>x</a><span>&lt;script&gt;alert(1)&lt;/script&gt;</span></p>');
});

it('normalises attributes like the editor', function () {
    $json = ['type' => 'doc', 'content' => [
        ['type' => 'heading', 'attrs' => ['level' => 9, 'align' => 'sideways'], 'content' => [['type' => 'text', 'text' => 'h']]],
        ['type' => 'ordered_list', 'attrs' => ['start' => -3], 'content' => [['type' => 'list_item', 'content' => [['type' => 'paragraph']]]]],
        ['type' => 'paragraph', 'content' => [['type' => 'image', 'attrs' => ['src' => '/a.png', 'width' => '0', 'height' => 12.0, 'align' => 'top']]]],
    ]];

    expect(renderRaw($json))->toBe('<h4>h</h4><ol><li><p></p></li></ol><p><img src="/a.png" height="12"></p>');
});

it('renders an empty document as an empty string', function () {
    expect(Wysio::renderJson(['type' => 'doc', 'content' => []]))->toBe('');
});

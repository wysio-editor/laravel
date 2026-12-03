<?php

use Illuminate\Support\Facades\Validator;
use Wysio\Laravel\Rules\WysioContent;

/** Validation errors for `body`, or [] when it passes. */
function errors(mixed $value, mixed $rule, array $messages = []): array
{
    $data = $value === 'MISSING' ? [] : ['body' => $value];

    return Validator::make($data, ['body' => $rule], $messages)->errors()->get('body');
}

$doc = fn (array ...$blocks) => ['type' => 'doc', 'content' => $blocks];
$p = fn (string ...$texts) => [
    'type' => 'paragraph',
    'content' => array_map(fn ($t) => ['type' => 'text', 'text' => $t], $texts),
];

describe('html', function () {
    it('passes editor HTML', function () {
        expect(errors('<p>Hello <strong>world</strong></p>', new WysioContent))->toBe([]);
    });

    it('passes empty values when not required', function (mixed $value) {
        expect(errors($value, new WysioContent))->toBe([]);
    })->with([null, '', 'MISSING', '<p></p>']);

    it('requires text or an image after sanitising', function (mixed $value) {
        expect(errors($value, new WysioContent(required: true)))->toBe(['The body field is required.']);
    })->with([
        'missing' => 'MISSING',
        'null' => null,
        'empty string' => '',
        'empty paragraph' => '<p></p>',
        'whitespace' => '<p> &nbsp; </p><p><br></p>',
        'only a script' => '<p><script>alert("hi")</script></p>',
        'image with a rejected src' => '<p><img src="javascript:alert(1)"></p>',
    ]);

    it('counts an image as content', function () {
        expect(errors('<p><img src="/a.png" alt=""></p>', new WysioContent(required: true)))->toBe([]);
    });

    it('limits the plain-text length', function () {
        $rule = new WysioContent(maxLength: 10);

        expect(errors('<p><strong>12345</strong></p><p>67890</p>', $rule))->toBe([])
            ->and(errors('<p>12345</p><p>678901</p>', $rule))->toBe(['The body field must not be greater than 10 characters.'])
            ->and(errors('<p>'.str_repeat('<em>x</em>', 10).'</p>', $rule))->toBe([]);
    });

    it('counts characters, not bytes', function () {
        expect(errors('<p>ééééé</p>', new WysioContent(maxLength: 5)))->toBe([]);
    });

    it('rejects values that are not HTML strings', function (mixed $value) {
        expect(errors($value, new WysioContent))->toBe(['The body field must be valid HTML content.']);
    })->with([
        'array' => [['a']],
        'number' => 42,
        'invalid UTF-8' => "<p>\xC3\x28</p>",
    ]);

    it('rejects input larger than the sanitiser accepts instead of cutting it off', function () {
        config(['wysio.sanitizer.max_input_length' => 100]);

        expect(errors('<p>'.str_repeat('a', 100).'</p>', new WysioContent))->toBe(['The body field is too large.']);
    });

    it('has no size limit with max_input_length -1', function () {
        config(['wysio.sanitizer.max_input_length' => -1]);

        expect(errors('<p>'.str_repeat('a', 2_000_000).'</p>', new WysioContent))->toBe([]);
    });
});

describe('json', function () use ($doc, $p) {
    it('passes a document as array or string', function () use ($doc, $p) {
        $value = $doc($p('Hello'));

        expect(errors($value, new WysioContent('json', required: true)))->toBe([])
            ->and(errors(json_encode($value), new WysioContent('json', required: true)))->toBe([]);
    });

    it('requires text or an image', function () use ($doc, $p) {
        $rule = new WysioContent('json', required: true);

        expect(errors($doc(['type' => 'paragraph']), $rule))->toBe(['The body field is required.'])
            ->and(errors($doc($p('  ')), $rule))->toBe(['The body field is required.'])
            ->and(errors($doc(['type' => 'paragraph', 'content' => [['type' => 'image', 'attrs' => ['src' => '/a.png']]]]), $rule))->toBe([]);
    });

    it('limits the text length', function () use ($doc, $p) {
        expect(errors($doc($p('12345'), $p('6789', '0')), new WysioContent('json', 10)))->toBe([])
            ->and(errors($doc($p('12345'), $p('678901')), new WysioContent('json', 10)))->not->toBe([]);
    });

    it('rejects malformed documents', function (mixed $value) {
        expect(errors($value, new WysioContent('json')))->toBe(['The body field must be valid JSON content.']);
    })->with([
        'invalid JSON' => '{"type": "doc",',
        'not a doc' => '{"type": "paragraph"}',
        'scalar' => '"text"',
        'content not a list' => [['type' => 'doc', 'content' => ['a' => ['type' => 'paragraph']]]],
        'node without type' => [['type' => 'doc', 'content' => [['text' => 'x']]]],
        'text not a string' => [['type' => 'doc', 'content' => [['type' => 'text', 'text' => ['x']]]]],
        'number' => 5,
    ]);

    it('rejects documents nested deeper than the limit', function () {
        $node = ['type' => 'text', 'text' => 'deep'];
        for ($i = 0; $i < 70; $i++) {
            $node = ['type' => 'blockquote', 'content' => [$node]];
        }

        expect(errors(['type' => 'doc', 'content' => [$node]], new WysioContent('json')))->not->toBe([]);
    });
});

describe('markdown', function () {
    it('validates the rendered text', function () {
        $rule = new WysioContent('markdown', 5, true);

        expect(errors("# Hi\n\n**abc**", $rule))->toBe([])
            ->and(errors('**abcdef**', $rule))->toBe(['The body field must not be greater than 5 characters.'])
            ->and(errors("   \n\n", $rule))->toBe(['The body field is required.'])
            ->and(errors('<script>alert(1)</script>', new WysioContent('markdown', 100)))->toBe([]);
    });
});

describe('string rule', function () {
    it('parses format, length and required in any order', function () {
        $rule = WysioContent::fromParameters(['required', '500', 'json']);

        expect($rule->format)->toBe('json')
            ->and($rule->maxLength)->toBe(500)
            ->and($rule->required)->toBeTrue();
    });

    it('validates like the rule object, with specific messages', function () {
        expect(errors('<p>Hello</p>', 'wysio'))->toBe([])
            ->and(errors('<p>Hello</p>', 'wysio:html,3'))->toBe(['The body field must not be greater than 3 characters.'])
            ->and(errors('<p></p>', 'wysio:html,required'))->toBe(['The body field is required.'])
            ->and(errors('MISSING', 'wysio:required'))->toBe(['The body field is required.'])
            ->and(errors('MISSING', 'wysio'))->toBe([])
            ->and(errors('nope', 'wysio:json'))->toBe(['The body field must be valid JSON content.']);
    });

    it('keeps custom messages', function () {
        expect(errors('<p></p>', 'wysio:required', ['body.wysio' => 'Write something.']))->toBe(['Write something.']);
    });

    it('works with nested attributes', function () {
        $errors = Validator::make(
            ['items' => [['body' => '<p>ok</p>'], ['body' => '<p>too long</p>']]],
            ['items.*.body' => 'wysio:html,5'],
        )->errors();

        expect($errors->has('items.0.body'))->toBeFalse()
            ->and($errors->first('items.1.body'))->toBe('The items.1.body field must not be greater than 5 characters.');
    });
});

it('translates its own messages', function (string $locale, string $message) {
    app()->setLocale($locale);

    expect(errors('nope', new WysioContent('json')))->toBe([$message]);
})->with([
    'Dutch' => ['nl', 'Het body veld moet geldige JSON-inhoud bevatten.'],
    'French' => ['fr', 'Le champ body doit contenir un contenu JSON valide.'],
]);

it('rejects unknown formats', function () {
    new WysioContent('docx');
})->throws(InvalidArgumentException::class, 'unknown content format [docx]');

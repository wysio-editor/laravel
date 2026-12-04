<?php

use Wysio\Laravel\Facades\Wysio;
use Wysio\Laravel\Sanitizer\HtmlSanitizer;

/**
 * Normalises serialisation differences that don't change the markup: the sanitiser
 * writes `<br />` and `alt` where the editor writes `<br>` and `alt=""`, and encodes
 * characters like `=`, `@`, `+` and `"` as numeric entities.
 */
function html(string $html): string
{
    $html = str_replace([' />', '=""'], ['>', ''], $html);

    return preg_replace_callback(
        '/&#(\d+);/',
        fn ($m) => in_array((int) $m[1], [38, 60, 62], true) ? $m[0] : mb_chr((int) $m[1]),
        $html,
    );
}

describe('editor output round-trips unchanged', function () {
    it('keeps', function (string $input) {
        expect(html(Wysio::sanitize($input)))->toBe(html($input));
    })->with([
        'paragraphs and headings' => '<h1>One</h1><h2>Two</h2><h3>Three</h3><h4>Four</h4><p>Text</p>',
        'alignment' => '<p class="wysio-align-center">c</p><h2 class="wysio-align-right">r</h2><p class="wysio-align-justify">j</p>',
        'marks' => '<p><strong>b</strong> <em>i</em> <u>u</u> <s>s</s> <code>c</code></p>',
        'colours' => '<p><span class="wysio-color-red">r</span> <mark class="wysio-highlight-yellow">y</mark></p>',
        'links' => '<p><a href="https://example.com/a?b=1#c">x</a> <a href="https://example.com" target="_blank" rel="noopener noreferrer">y</a></p>',
        'relative, mailto and tel links' => '<p><a href="/about">a</a> <a href="mailto:info@example.com">m</a> <a href="tel:+3212345678">t</a></p>',
        'lists' => '<ul><li><p>a</p></li></ul><ol start="3"><li><p>b</p><ul><li><p>c</p></li></ul></li></ol>',
        'blocks' => '<blockquote><p>q</p></blockquote><hr><p>a<br>b</p>',
        'images' => '<p><img src="https://example.com/a.png" alt="A" title="T" width="320" height="200" class="wysio-image-center"> <img src="/storage/b.jpg" alt=""></p>',
        'tables' => '<table><tbody><tr><th colspan="2"><p>h</p></th></tr><tr><td rowspan="2"><p>a</p></td><td><p>b</p></td></tr></tbody></table>',
        'thead' => '<table><thead><tr><th><p>h</p></th></tr></thead><tbody><tr><td><p>a</p></td></tr></tbody></table>',
        'text with entities' => '<p>5 &lt; 6 &amp; "quotes" café</p>',
    ]);
});

describe('XSS payloads are neutralised', function () {
    it('removes', function (string $payload) {
        $output = strtolower(Wysio::sanitize($payload));

        expect($output)
            ->not->toContain('<script')
            ->not->toContain('javascript:')
            ->not->toContain('vbscript:')
            ->not->toContain('data:text')
            ->not->toContain('<svg')
            ->not->toContain('<iframe')
            ->not->toContain('<object')
            ->not->toContain('<embed')
            ->not->toContain('<style')
            ->not->toContain('<form')
            ->not->toContain('<base')
            ->not->toContain('<meta')
            ->not->toContain('style=')
            ->not->toContain('srcdoc')
            ->not->toMatch('/<[^>]+\son[a-z]+\s*=/');
    })->with([
        // OWASP XSS filter evasion cheat sheet
        'script tag' => '<script>alert(1)</script>',
        'script with src' => '<script src="https://evil.test/x.js"></script>',
        'javascript link' => '<a href="javascript:alert(1)">x</a>',
        'javascript link, mixed case' => '<a href="JaVaScRiPt:alert(1)">x</a>',
        'javascript link, entity encoded' => '<a href="&#106;&#97;&#118;&#97;&#115;&#99;&#114;&#105;&#112;&#116;&#58;alert(1)">x</a>',
        'javascript link, hex entities without semicolons' => '<a href="&#x6A&#x61&#x76&#x61&#x73&#x63&#x72&#x69&#x70&#x74&#x3A;alert(1)">x</a>',
        'javascript link, embedded tab' => "<a href=\"jav\tascript:alert(1)\">x</a>",
        'javascript link, embedded newline' => '<a href="jav&#x0A;ascript:alert(1)">x</a>',
        'javascript link, leading space' => '<a href=" javascript:alert(1)">x</a>',
        'vbscript link' => '<a href="vbscript:msgbox(1)">x</a>',
        'data html link' => '<a href="data:text/html;base64,PHNjcmlwdD5hbGVydCgxKTwvc2NyaXB0Pg==">x</a>',
        'img onerror' => '<img src="x" onerror="alert(1)">',
        'img javascript src' => '<img src="javascript:alert(1)">',
        'img without quotes' => '<img src=x onerror=alert(1)>',
        'img with grave accents' => '<img src=`javascript:alert(1)`>',
        'malformed img' => '<img """><script>alert(1)</script>">',
        'body onload' => '<body onload="alert(1)">',
        'p onclick' => '<p onclick="alert(1)">x</p>',
        'event handler on allowed element, odd spacing' => '<p/onmouseover="alert(1)">x</p>',
        'style attribute' => '<p style="background:url(javascript:alert(1))">x</p>',
        'style element' => '<style>body{background:url(javascript:alert(1))}</style>',
        'iframe' => '<iframe src="javascript:alert(1)"></iframe>',
        'iframe srcdoc' => '<iframe srcdoc="<script>alert(1)</script>"></iframe>',
        'object' => '<object data="javascript:alert(1)"></object>',
        'embed' => '<embed src="data:image/svg+xml;base64,PHN2Zz48L3N2Zz4=">',
        'svg onload' => '<svg onload="alert(1)"></svg>',
        'svg script' => '<svg><script>alert(1)</script></svg>',
        'svg animate href' => '<svg><a><animate attributeName="href" values="javascript:alert(1)"/><text y="20">x</text></a></svg>',
        'math href' => '<math><mtext><a href="javascript:alert(1)">x</a></mtext></math>',
        'form action' => '<form action="javascript:alert(1)"><button>x</button></form>',
        'base href' => '<base href="javascript:alert(1)//">',
        'meta refresh' => '<meta http-equiv="refresh" content="0;url=javascript:alert(1)">',
        'details ontoggle' => '<details open ontoggle="alert(1)">x</details>',
        'nested script split' => '<scr<script>ipt>alert(1)</scr</script>ipt>',
        'comment breakout' => '<!--<img src="--><img src=x onerror=alert(1)//">',
        'noscript breakout' => '<noscript><p title="</noscript><img src=x onerror=alert(1)>">',
        'template' => '<template><img src=x onerror=alert(1)></template>',
        'textarea breakout' => '<textarea><img src=x onerror=alert(1)></textarea>',
        'data svg image' => '<img src="data:image/svg+xml;base64,PHN2ZyBvbmxvYWQ9YWxlcnQoMSk+">',
    ]);

    it('keeps the content of wrappers from other editors', function () {
        expect(Wysio::sanitize('<div><p>Kept <font color="red">text</font> <b>bold</b></p><script>alert(1)</script></div>'))
            ->toBe('<p>Kept text <strong>bold</strong></p>');
    });

    it('drops script, style and unknown elements with their content', function () {
        expect(Wysio::sanitize('<p>a</p><style>p{color:red}</style><script>alert(1)</script><x-widget>w</x-widget><textarea>t</textarea>'))
            ->toBe('<p>a</p>');
    });
});

describe('attributes', function () {
    it('keeps only editor classes on each element', function () {
        expect(Wysio::sanitize('<p class="wysio-align-center btn admin">x</p>'))->toBe('<p class="wysio-align-center">x</p>')
            ->and(Wysio::sanitize('<p class="wysio-color-red">x</p>'))->toBe('<p>x</p>')
            ->and(Wysio::sanitize('<span class="wysio-color-chartreuse">x</span>'))->toBe('<p>x</p>');
    });

    it('validates numeric attributes', function (string $input, string $expected) {
        expect(Wysio::sanitize($input))->toBe($expected);
    })->with([
        ['<ol start="-1"><li>a</li></ol>', '<ol><li><p>a</p></li></ol>'],
        ['<ol start="2x"><li>a</li></ol>', '<ol><li><p>a</p></li></ol>'],
        ['<table><tbody><tr><td colspan="99999"><p>a</p></td></tr></tbody></table>', '<table><tbody><tr><td><p>a</p></td></tr></tbody></table>'],
        ['<p><img src="/a.png" width="0" height=" 40 "></p>', '<p><img src="/a.png" height="40"></p>'],
    ]);

    it('only allows target="_blank", with rel following the target as in the editor', function () {
        expect(Wysio::sanitize('<p><a href="/a" target="_top" rel="opener noopener">x</a></p>'))->toBe('<p><a href="/a">x</a></p>')
            ->and(Wysio::sanitize('<p><a rel="nofollow ugc" target="_BLANK" href="/a">x</a></p>'))->toBe('<p><a href="/a" target="_blank" rel="noopener noreferrer">x</a></p>')
            ->and(Wysio::sanitize('<p><a href="/a" target="_blank">x</a></p>'))->toBe('<p><a href="/a" target="_blank" rel="noopener noreferrer">x</a></p>');
    });

    it('drops attributes that are not allowed', function () {
        expect(Wysio::sanitize('<p id="x" data-x="y" title="t" dir="rtl">x</p>'))->toBe('<p>x</p>');
    });

    it('removes images without a usable src', function () {
        expect(Wysio::sanitize('<p>a<img src="javascript:alert(1)" alt="x">b<img alt="no src"></p>'))->toBe('<p>ab</p>');
    });
});

describe('configuration', function () {
    it('restricts link schemes', function () {
        config(['wysio.sanitizer.link_schemes' => ['https']]);

        expect(Wysio::sanitize('<a href="http://a.test">x</a><a href="mailto:a@b.test">y</a>'))->toBe('<p>xy</p>');
    });

    it('restricts image hosts', function () {
        config(['wysio.sanitizer.image_hosts' => ['cdn.example.com']]);

        expect(Wysio::sanitize('<img src="https://cdn.example.com/a.png"><img src="https://evil.test/b.png"><img src="/c.png">'))
            ->toBe('<p><img src="https://cdn.example.com/a.png"><img src="/c.png"></p>');
    });

    it('rejects data images by default', function () {
        expect(Wysio::sanitize('<img src="data:image/png;base64,iVBORw0KGgo=">'))->toBe('');
    });

    it('allows base64 raster data images when enabled', function () {
        config(['wysio.sanitizer.allow_data_images' => true]);

        expect(html(Wysio::sanitize('<img src="data:image/png;base64,iVBORw0KGgo=">')))->toBe('<p><img src="data:image/png;base64,iVBORw0KGgo="></p>')
            ->and(Wysio::sanitize('<img src="data:image/svg+xml;base64,PHN2Zz4=">'))->toBe('')
            ->and(Wysio::sanitize('<img src="data:text/html,<script>alert(1)</script>">'))->toBe('');
    });

    it('follows custom palettes', function () {
        config(['wysio.palettes.text' => ['brand' => '#0a7']]);

        expect(Wysio::sanitize('<span class="wysio-color-brand">a</span><span class="wysio-color-red">b</span>'))
            ->toBe('<p><span class="wysio-color-brand">a</span>b</p>');
    });

    it('can remove an element via config', function () {
        $elements = config('wysio.sanitizer.elements');
        unset($elements['img']);
        config(['wysio.sanitizer.elements' => $elements]);

        expect(Wysio::sanitize('<p>a<img src="/a.png">b</p>'))->toBe('<p>ab</p>');
    });

    it('removes elements with remove_elements, keeping the rest of the allow-list', function () {
        config(['wysio.sanitizer.remove_elements' => ['img', 'BLOCKQUOTE']]);

        expect(Wysio::sanitize('<p>a<img src="https://tracker.example/pixel.png">b</p><blockquote><p>q</p></blockquote><ul><li><p>c</p></li></ul>'))
            ->toBe('<p>ab</p><p>q</p><ul><li><p>c</p></li></ul>');
    });

    it('uses the default allow-list when a partial config has no elements', function () {
        // An app's config/wysio.php with only `'sanitizer' => ['remove_elements' => ['img']]`
        // replaces the whole sanitizer key: Laravel merges package config one level deep.
        config(['wysio.sanitizer' => ['remove_elements' => ['img']]]);

        expect(Wysio::sanitize('<h2>t</h2><p><a href="https://example.com">l</a><img src="/a.png"></p>'))
            ->toBe('<h2>t</h2><p><a href="https://example.com">l</a></p>')
            ->and(Wysio::sanitizer()->getAllowedElements())->toBe(array_diff_key(HtmlSanitizer::DEFAULT_ELEMENTS, ['img' => 1]));
    });

    it('raises the input limit above Symfony\'s default', function () {
        $long = '<p>'.str_repeat('a', 50_000).'</p>';

        expect(Wysio::sanitize($long))->toBe($long);
    });

    it('cuts off input beyond max_input_length', function () {
        config(['wysio.sanitizer.max_input_length' => 10]);

        expect(Wysio::sanitize('<p>'.str_repeat('a', 50).'</p>'))->toBe('<p>aaaaaaa</p>');
    });
});

describe('fluent overrides', function () {
    it('allows extra elements and classes for one call only', function () {
        $sanitizer = Wysio::sanitizer()->allowElement('sup')->allowClasses('p', ['lead']);

        expect($sanitizer->sanitize('<p class="lead">x<sup>2</sup></p>'))->toBe('<p class="lead">x<sup>2</sup></p>')
            ->and(Wysio::sanitize('<p class="lead">x<sup>2</sup></p>'))->toBe('<p>x2</p>');
    });

    it('is immutable', function () {
        $base = new HtmlSanitizer(config('wysio.sanitizer'));
        $withoutLinks = $base->removeElement('a');

        expect($base->sanitize('<a href="/x">x</a>'))->toBe('<p><a href="/x">x</a></p>')
            ->and($withoutLinks->sanitize('<a href="/x">x</a>'))->toBe('<p>x</p>');
    });

    it('refuses to allow scripting elements', function (string $element) {
        Wysio::sanitizer()->allowElement($element);
    })->throws(InvalidArgumentException::class)->with(['script', 'SCRIPT', 'style', 'iframe', 'svg', 'base']);

    it('refuses scripting elements in config', function () {
        config(['wysio.sanitizer.elements.script' => []]);

        Wysio::sanitize('<p>x</p>');
    })->throws(InvalidArgumentException::class, '<script>');

    it('overrides schemes, hosts and data images', function () {
        $sanitizer = Wysio::sanitizer()
            ->allowLinkSchemes(['https'])
            ->allowImageHosts(['img.test'])
            ->allowDataImages();

        expect(html($sanitizer->sanitize('<a href="http://a.test">x</a><img src="https://other.test/a.png"><img src="data:image/gif;base64,R0lGOD==">')))
            ->toBe('<p>x<img src="data:image/gif;base64,R0lGOD=="></p>');
    });
});

describe('output matches the editor', function () {
    // tests/fixtures/core-sanitize-parity.json: inputs with the editor's getHTML() for them.
    $fixtures = json_decode(file_get_contents(__DIR__.'/../fixtures/core-sanitize-parity.json'), true)['fixtures'];

    it('for', function (string $input, string $expected) {
        expect(Wysio::sanitize($input))->toBe($expected);
    })->with(array_map(fn ($f) => [$f['input'], $f['html']], $fixtures));
});

describe('inline styles from other editors', function () {
    it('converts', function (string $input, string $expected) {
        expect(Wysio::sanitize($input))->toBe($expected);
    })->with([
        'bold list item' => ['<ul><li style="font-weight: bold;">x</li></ul>', '<ul><li><p><strong>x</strong></p></li></ul>'],
        'bold cell, around a paragraph' => [
            "<table style=\"font-weight: bold\">\n<tbody>\n<tr>\n<td><p>a</p></td>\n</tr>\n</tbody>\n</table>",
            '<table><tbody><tr><td><p><strong>a</strong></p></td></tr></tbody></table>',
        ],
        'underline and strike in one declaration' => ['<p><span style="text-decoration: underline line-through">x</span></p>', '<p><u><s>x</s></u></p>'],
        'nested styled spans (same formatting, other nesting than the editor)' => [
            '<p><span style="color: #e03131;"><span style="font-weight: bold;">x</span></span></p>',
            '<p><span class="wysio-color-red"><strong>x</strong></span></p>',
        ],
        'bold inside bold' => ['<p><strong>a <span style="font-weight: bold">b</span></strong></p>', '<p><strong>a b</strong></p>'],
        'style on an editor span' => ['<p><span class="wysio-color-red" style="font-style: italic">x</span></p>', '<p><span class="wysio-color-red"><em>x</em></span></p>'],
        'unknown colours and properties' => ['<p><span style="color: red; font-family: Arial; background: #ffec99">x</span></p>', '<p>x</p>'],
        '!important' => ['<p style="text-align: center !important">x</p>', '<p class="wysio-align-center">x</p>'],
    ]);

    it('uses custom palette values', function () {
        config(['wysio.palettes.text' => ['brand' => '#0a7']]);

        expect(Wysio::sanitize('<p><span style="color: #00aa77">a</span><span style="color: #e03131">b</span></p>'))
            ->toBe('<p><span class="wysio-color-brand">a</span>b</p>');
    });

    it('never lets a style through', function () {
        expect(Wysio::sanitize('<p style="text-align: center; background: url(javascript:alert(1))"><span style="color: #e03131; behavior: url(x.htc)">x</span></p>'))
            ->toBe('<p class="wysio-align-center"><span class="wysio-color-red">x</span></p>');
    });
});

describe('serialisation like the editor', function () {
    it('writes', function (string $input, string $expected) {
        expect(Wysio::sanitize($input))->toBe($expected);
    })->with([
        'apostrophes, quotes and backticks as is' => ['<p>auto\'s, "quotes", a `b`</p>', '<p>auto\'s, "quotes", a `b`</p>'],
        'quotes in attributes encoded' => ['<p><img src="/a.png" alt="say &quot;hi&quot; `x`"></p>', '<p><img src="/a.png" alt="say &quot;hi&quot; `x`"></p>'],
        'empty attributes with a value' => ['<p><img src="/a.png" alt=""></p>', '<p><img src="/a.png" alt=""></p>'],
        'void elements without a slash' => ['<p>a<br>b</p><hr>', '<p>a<br>b</p><hr>'],
        'nbsp as entity' => ["<p>a\u{A0}b&nbsp;c</p>", '<p>a&nbsp;b&nbsp;c</p>'],
        'markup characters still encoded' => ['<p>&lt;script&gt; &amp; 5 &gt; 4</p>', '<p>&lt;script&gt; &amp; 5 &gt; 4</p>'],
    ]);
});

describe('output matches the editor without the image plugin', function () {
    // tests/fixtures/core-sanitize-parity-without-images.json: getHTML() with
    // removePlugins: ['image'], here with remove_elements: ['img'].
    $fixtures = json_decode(file_get_contents(__DIR__.'/../fixtures/core-sanitize-parity-without-images.json'), true)['fixtures'];

    it('for', function (string $input, string $expected) {
        config(['wysio.sanitizer.remove_elements' => ['img']]);

        expect(Wysio::sanitize($input))->toBe($expected);
    })->with(array_map(fn ($f) => [$f['input'], $f['html']], $fixtures));
});

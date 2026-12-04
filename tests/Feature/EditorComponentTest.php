<?php

use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\Vite;
use Illuminate\Support\HtmlString;
use Illuminate\Support\MessageBag;
use Illuminate\Support\ViewErrorBag;
use Wysio\Laravel\Assets;

/** Renders Blade with the stacks at the end, like a layout yielding them after the content. */
function page(string $blade, array $data = []): string
{
    return Blade::render($blade."\n<!--styles-->@stack('styles')<!--scripts-->@stack('scripts')", $data);
}

/** The decoded data-wysio-options of the first editor. */
function options(string $html): array
{
    preg_match('/data-wysio-options="([^"]*)"/', $html, $m);

    return json_decode(html_entity_decode($m[1], ENT_QUOTES | ENT_HTML5), true, flags: JSON_THROW_ON_ERROR);
}

function stack(string $html, string $name): string
{
    $parts = preg_split('/<!--(styles|scripts)-->/', $html, -1, PREG_SPLIT_DELIM_CAPTURE);

    return $parts[array_search($name, $parts, true) + 1];
}

describe('markup', function () {
    it('renders a textarea for autoInit inside a wrapper', function () {
        $html = page('<x-wysio-editor name="body" class="mt-4" />');

        expect($html)
            ->toContain('<div class="wysio-blade mt-4">')
            ->toContain('<textarea name="body" data-wysio data-wysio-options="')
            ->and(options($html))->toEqual(['format' => 'html', 'locale' => 'en']);
    });

    it('puts the value in the textarea, escaped', function () {
        $html = page('<x-wysio-editor name="body" :value="$v" />', ['v' => '<p>Hi</p></textarea><script>alert(1)</script>']);

        expect($html)
            ->toContain('>&lt;p&gt;Hi&lt;/p&gt;&lt;/textarea&gt;&lt;script&gt;alert(1)&lt;/script&gt;</textarea>')
            ->not->toContain('<script>alert(1)');
    });

    it('escapes the options attribute', function () {
        $html = page('<x-wysio-editor name="body" :placeholder="$p" />', ['p' => '"><script>alert(1)</script>']);

        expect($html)->not->toContain('<script>alert(1)')
            ->and(options($html)['placeholder'])->toBe('"><script>alert(1)</script>');
    });

    it('passes editor options, presets and the label', function () {
        $html = page('<x-wysio-editor name="body" toolbar="minimal" placeholder="Write…" locale="nl" label="Body text" :options="[\'sticky\' => true]" />');

        expect(options($html))->toEqual([
            'sticky' => true,
            'format' => 'html',
            'toolbar' => config('wysio.toolbars.minimal'),
            'placeholder' => 'Write…',
            'locale' => 'nl',
            'ariaLabel' => 'Body text',
        ]);
    });

    it('passes custom palettes', function () {
        config(['wysio.palettes.text' => ['brand' => '#0a7']]);

        expect(options(page('<x-wysio-editor name="body" />'))['textColors'])->toBe([['name' => 'brand', 'value' => '#00aa77']]);
    });

    it('stores JSON values as JSON', function () {
        $doc = ['type' => 'doc', 'content' => [['type' => 'paragraph']]];
        $html = page('<x-wysio-editor name="body" format="json" :value="$doc" />', ['doc' => $doc]);

        expect($html)->toContain('>{&quot;type&quot;:&quot;doc&quot;,&quot;content&quot;:[{&quot;type&quot;:&quot;paragraph&quot;}]}</textarea>')
            ->and(options($html)['format'])->toBe('json');
    });

    it('accepts Htmlable values', function () {
        expect(page('<x-wysio-editor name="body" :value="$v" />', ['v' => new HtmlString('<p>x</p>')]))
            ->toContain('>&lt;p&gt;x&lt;/p&gt;</textarea>');
    });

    it('adds the markdown plugin for Markdown', function () {
        expect(options(page('<x-wysio-editor name="body" format="markdown" />'))['plugins'])->toBe(['markdown']);
    });

    it('uses wrapper classes the editor stylesheet does not style', function () {
        $css = file_get_contents(app(Assets::class)->distPath('style.css'));

        foreach (['wysio-blade', 'wysio-blade-invalid'] as $class) {
            expect($css)->not->toMatch('/\\.'.preg_quote($class, '/').'(?![\\w-])/');
        }
    });

    it('rejects unknown formats', function () {
        page('<x-wysio-editor name="body" format="docx" />');
    })->throws(Exception::class, 'unknown format [docx]');
});

describe('forms', function () {
    beforeEach(function () {
        $this->app['request']->setLaravelSession($this->app['session.store']);
    });

    it('prefers old input over the value', function () {
        session()->flashInput(['body' => '<p>Old</p>']);

        expect(page('<x-wysio-editor name="body" value="<p>New</p>" />'))->toContain('>&lt;p&gt;Old&lt;/p&gt;</textarea>');
    });

    it('reads old input and errors for array names', function () {
        session()->flashInput(['items' => [['body' => '<p>Old</p>']]]);
        view()->share('errors', (new ViewErrorBag)->put('default', new MessageBag(['items.0.body' => ['Too long.']])));

        $html = page('<x-wysio-editor name="items[0][body]" />');

        expect($html)
            ->toContain('<div class="wysio-blade wysio-blade-invalid">')
            ->toContain('<textarea name="items[0][body]"')
            ->toContain('aria-invalid="true"')
            ->toContain('>&lt;p&gt;Old&lt;/p&gt;</textarea>');
    });

    it('puts the error state on the editing area too', function () {
        view()->share('errors', (new ViewErrorBag)->put('default', new MessageBag(['body' => ['Required.']])));

        expect(options(page('<x-wysio-editor name="body" :options="[\'attributes\' => [\'aria-describedby\' => \'body-error\']]" />'))['attributes'])
            ->toBe(['aria-invalid' => 'true', 'aria-describedby' => 'body-error']);
    });

    it('gives the editing area the id, for <label for>, and a minimum height', function () {
        $html = page('<label for="body">Body</label><x-wysio-editor name="body" id="body" min-height="300" class="mt-2" />');

        expect(options($html))->toMatchArray(['id' => 'body', 'minHeight' => 300])
            ->and(options(page('<x-wysio-editor name="b" min-height="20rem" />'))['minHeight'])->toBe('20rem')
            ->and($html)->toContain('<div class="wysio-blade mt-2">')
            ->and(substr_count($html, 'id="body"'))->toBe(0);
    });

    it('has no error state without errors', function () {
        view()->share('errors', new ViewErrorBag);

        expect(page('<x-wysio-editor name="body" />'))->not->toContain('wysio-blade-invalid')->not->toContain('aria-invalid');
    });
});

describe('assets', function () {
    it('pushes the stylesheet and scripts once, however many editors', function () {
        $html = page('<x-wysio-editor name="a" /><x-wysio-editor name="b" /><x-wysio-editor name="c" />');
        $version = app(Assets::class)->version();

        expect(substr_count($html, '<link rel="stylesheet"'))->toBe(1)
            ->and(substr_count($html, '<script src='))->toBe(1)
            ->and(substr_count($html, 'Wysio.autoInit()'))->toBe(2) // one inline script, two branches
            ->and(stack($html, 'styles'))->toContain('href="http://localhost/vendor/wysio/style.css?v='.$version.'"')
            ->and(stack($html, 'scripts'))->toContain('<script src="http://localhost/vendor/wysio/wysio.iife.js?v='.$version.'" defer></script>');
    });

    it('pushes nothing when the page has no editor', function () {
        $html = page('<p>No editor</p>');

        expect(trim(stack($html, 'styles')))->toBe('')
            ->and(trim(stack($html, 'scripts')))->toBe('');
    });

    it('uses the full bundle for Markdown', function () {
        $scripts = stack(page('<x-wysio-editor name="a" format="markdown" /><x-wysio-editor name="b" />'), 'scripts');

        expect($scripts)->toContain('wysio.full.iife.js')->not->toContain('wysio.iife.js');
    });

    it('adds the full bundle when a Markdown editor follows a plain one', function () {
        $scripts = stack(page('<x-wysio-editor name="a" /><x-wysio-editor name="b" format="markdown" />'), 'scripts');

        expect($scripts)->toContain('wysio.iife.js')->toContain('wysio.full.iife.js')
            ->and(strpos($scripts, 'wysio.full.iife.js'))->toBeGreaterThan(strpos($scripts, 'wysio.iife.js'))
            ->and(substr_count($scripts, 'Wysio.autoInit()'))->toBe(2);
    });

    it('uses jsDelivr with SRI in CDN mode', function () {
        config(['wysio.assets' => 'cdn']);
        $assets = app(Assets::class);
        $html = page('<x-wysio-editor name="body" />');

        expect($html)
            ->toContain('href="https://cdn.jsdelivr.net/npm/wysio@'.$assets->version().'/dist/style.css" integrity="'.$assets->integrity('style.css').'" crossorigin="anonymous"')
            ->toContain('src="https://cdn.jsdelivr.net/npm/wysio@'.$assets->version().'/dist/wysio.iife.js" defer integrity="'.$assets->integrity('wysio.iife.js').'" crossorigin="anonymous"');
    });

    it('drops SRI for a pinned version other than the bundled one', function () {
        config(['wysio.assets' => 'cdn', 'wysio.version' => '0.3.0']);

        expect(page('<x-wysio-editor name="body" />'))
            ->toContain('https://cdn.jsdelivr.net/npm/wysio@0.3.0/dist/wysio.iife.js')
            ->not->toContain('integrity=');
    });

    it('uses configured stacks', function () {
        config(['wysio.stacks' => ['styles' => 'head', 'scripts' => 'body-end']]);

        $html = Blade::render('<x-wysio-editor name="body" /><!--head-->@stack(\'head\')<!--end-->@stack(\'body-end\')');

        expect($html)->toMatch('/<!--head-->\s*<link rel="stylesheet"/')
            ->toMatch('/<!--end-->\s*<script src=/');
    });

    it('adds the CSP nonce to the inline script', function () {
        Vite::useCspNonce('n0nce');

        expect(stack(page('<x-wysio-editor name="body" />'), 'scripts'))->toContain('<script nonce="n0nce">');
    });

    it('renders everything with @wysioAssets for layouts without stacks', function () {
        $html = Blade::render('<x-wysio-editor name="a" format="markdown" />@wysioAssets');

        expect($html)
            ->toContain('<link rel="stylesheet"')
            ->toContain('wysio.full.iife.js')
            ->toContain('Wysio.autoInit()');
    });

    it('renders prose.css and the palette CSS with @wysioProseStyles', function () {
        config(['wysio.palettes.text' => ['brand' => '#0a7']]);
        $version = app(Assets::class)->version();
        $html = Blade::render('@wysioProseStyles');

        expect($html)->toContain('<link rel="stylesheet" href="http://localhost/vendor/wysio/prose.css?v='.$version.'">')
            ->toContain('<style>')
            ->toContain('.wysio-color-brand')
            ->not->toContain('style.css')
            ->not->toContain('<script');
    });

    it('uses jsDelivr with SRI for @wysioProseStyles in CDN mode', function () {
        config(['wysio.assets' => 'cdn']);
        $assets = app(Assets::class);

        expect(Blade::render('@wysioProseStyles'))
            ->toContain('href="https://cdn.jsdelivr.net/npm/wysio@'.$assets->version().'/dist/prose.css" integrity="'.$assets->integrity('prose.css').'" crossorigin="anonymous"');
    });

    it('adds the CSP nonce to the palette style of @wysioProseStyles', function () {
        Vite::useCspNonce('n0nce');

        expect(Blade::render('@wysioProseStyles'))->toContain('<style nonce="n0nce">');
    });

    it('can force the full bundle with @wysioAssets(\'full\')', function () {
        expect(Blade::render("@wysioAssets('full')"))->toContain('wysio.full.iife.js');
    });

    it('starts fresh for every request', function () {
        page('<x-wysio-editor name="a" />');
        app()->forgetScopedInstances();

        expect(substr_count(page('<x-wysio-editor name="a" />'), '<script src='))->toBe(1);
    });
});

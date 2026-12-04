<?php

namespace Wysio\Laravel\View;

use Illuminate\Contracts\Config\Repository as Config;
use Illuminate\Foundation\Vite;
use Wysio\Laravel\Assets;
use Wysio\Laravel\Wysio;

/**
 * The editor's stylesheet and scripts for the current page (request-scoped): each
 * goes out once, however many editors the page has.
 *
 * Bundles: wysio.iife.js, or wysio.full.iife.js (with Markdown) when an editor uses
 * Markdown. If a Markdown editor comes after the plain bundle was already pushed,
 * the full bundle is added too; it registers the same globals, and the editors are
 * created after both have loaded.
 *
 * @internal Not part of the public API (see API.md); may change in a minor release.
 */
class PageAssets
{
    public const BUNDLES = ['core' => 'wysio.iife.js', 'full' => 'wysio.full.iife.js'];

    private bool $styles = false;

    /** @var 'core'|'full'|null */
    private ?string $bundle = null;

    public function __construct(
        private readonly Config $config,
        private readonly Wysio $wysio,
        private readonly Assets $assets,
    ) {}

    /**
     * What an editor still needs on this page, for its @push blocks.
     *
     * @return array{styles: string, scripts: string} Empty strings for what is already there.
     */
    public function claim(bool $markdown): array
    {
        $styles = $this->styles ? '' : $this->styleTag();
        $this->styles = true;

        $need = $markdown ? 'full' : 'core';
        $scripts = '';

        if ($this->bundle === null) {
            $scripts = $this->scriptTag($need).$this->initScript();
            $this->bundle = $need;
        } elseif ($this->bundle === 'core' && $need === 'full') {
            $scripts = $this->scriptTag('full');
            $this->bundle = 'full';
        }

        return ['styles' => $styles, 'scripts' => $scripts];
    }

    /**
     * All tags at once, for @wysioAssets in layouts without stacks. Place it after the
     * editors (e.g. at the end of the body) so it knows whether Markdown is needed, or
     * pass 'full'.
     *
     * @param  'core'|'full'|null  $bundle
     */
    public function render(?string $bundle = null): string
    {
        $bundle = $bundle === 'full' || $this->bundle === 'full' ? 'full' : 'core';
        $this->styles = true;
        $this->bundle = $bundle;

        return $this->styleTag().$this->scriptTag($bundle).$this->initScript();
    }

    /** @param  'style.css'|'prose.css'  $file */
    public function styleTag(string $file = 'style.css'): string
    {
        return '<link rel="stylesheet" href="'.e($this->url($file)).'"'.$this->integrity($file).'>'."\n";
    }

    /**
     * For @wysioProseStyles on pages that display stored content: the content styles
     * (prose.css, for the `wysio-prose` class) and the configured palettes' classes.
     * The editor's style.css already includes prose.css, so pages with an editor
     * don't need this, but it does no harm.
     */
    public function proseStyles(): string
    {
        $nonce = $this->nonce();

        return $this->styleTag('prose.css')
            .'<style'.($nonce ? ' nonce="'.e($nonce).'"' : '').'>'.$this->wysio->paletteCss().'</style>'."\n";
    }

    /** @param  'core'|'full'  $bundle */
    public function scriptTag(string $bundle): string
    {
        $file = self::BUNDLES[$bundle];

        return '<script src="'.e($this->url($file)).'" defer'.$this->integrity($file).'></script>'."\n";
    }

    /** Creates the editors once the deferred bundle has run. */
    public function initScript(): string
    {
        $nonce = $this->nonce();

        return '<script'.($nonce ? ' nonce="'.e($nonce).'"' : '').'>'
            ."document.readyState === 'loading' ? document.addEventListener('DOMContentLoaded', function () { Wysio.autoInit(); }) : Wysio.autoInit();"
            .'</script>'."\n";
    }

    private function url(string $file): string
    {
        if ($this->usesCdn()) {
            return strtr($this->config->get('wysio.cdn_url'), [
                '{version}' => $this->wysio->version(),
                '{file}' => $file,
            ]);
        }

        $path = trim($this->config->get('wysio.asset_path', 'vendor/wysio'), '/');

        // The version busts browser caches when the published files change.
        return asset("$path/$file").'?v='.rawurlencode($this->wysio->version());
    }

    /** SRI for CDN files of the bundled version (the manifest hashes match jsDelivr's copies). */
    private function integrity(string $file): string
    {
        if (! $this->usesCdn() || $this->wysio->version() !== $this->assets->version()) {
            return '';
        }

        return ' integrity="'.e($this->assets->integrity($file)).'" crossorigin="anonymous"';
    }

    private function usesCdn(): bool
    {
        return $this->config->get('wysio.assets') === 'cdn';
    }

    private function nonce(): ?string
    {
        return class_exists(Vite::class) && app()->bound(Vite::class) ? app(Vite::class)->cspNonce() : null;
    }
}

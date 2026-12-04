<?php

namespace Wysio\Laravel;

use RuntimeException;

/**
 * The editor build shipped in resources/dist (written by bin/sync-assets.sh).
 * manifest.json is the single source of truth for the bundled editor version.
 *
 * @internal Not part of the public API (see API.md); may change in a minor release.
 */
class Assets
{
    /** @var array{package: string, version: string, integrity: string, files: array<string, string>}|null */
    private ?array $manifest = null;

    public function __construct(private readonly string $distPath) {}

    public static function bundled(): self
    {
        return new self(dirname(__DIR__).'/resources/dist');
    }

    public function distPath(string $file = ''): string
    {
        return $file === '' ? $this->distPath : $this->distPath.'/'.$file;
    }

    /** The npm version of the bundled editor build, e.g. "0.2.0-alpha.0". */
    public function version(): string
    {
        return $this->manifest()['version'];
    }

    /** Subresource Integrity hash of a bundled file (also valid for the jsDelivr copy). */
    public function integrity(string $file): string
    {
        return $this->manifest()['files'][$file]
            ?? throw new RuntimeException("Wysio: [$file] is not part of the bundled editor build.");
    }

    /** @return list<string> */
    public function files(): array
    {
        return array_keys($this->manifest()['files']);
    }

    /** @return array{package: string, version: string, integrity: string, files: array<string, string>} */
    public function manifest(): array
    {
        if ($this->manifest !== null) {
            return $this->manifest;
        }

        $path = $this->distPath('manifest.json');
        $json = is_file($path) ? file_get_contents($path) : false;

        if ($json === false) {
            throw new RuntimeException("Wysio: missing [$path]. Run bin/sync-assets.sh.");
        }

        return $this->manifest = json_decode($json, true, flags: JSON_THROW_ON_ERROR);
    }
}

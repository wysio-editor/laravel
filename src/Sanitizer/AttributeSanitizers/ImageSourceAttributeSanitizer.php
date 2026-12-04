<?php

namespace Wysio\Laravel\Sanitizer\AttributeSanitizers;

use Symfony\Component\HtmlSanitizer\HtmlSanitizerConfig;
use Symfony\Component\HtmlSanitizer\Visitor\AttributeSanitizer\AttributeSanitizerInterface;

/**
 * `data:` image sources (only reachable when data images are allowed) must be
 * base64 raster images, like the editor's own check: no SVG, no other media types.
 *
 * @internal Not part of the public API (see API.md); may change in a minor release.
 */
final class ImageSourceAttributeSanitizer implements AttributeSanitizerInterface
{
    private const DATA_IMAGE = '#^data:image/(?:png|jpe?g|gif|webp|avif);base64,[A-Za-z0-9+/]+={0,2}$#i';

    public function getSupportedElements(): ?array
    {
        return ['img'];
    }

    public function getSupportedAttributes(): ?array
    {
        return ['src'];
    }

    public function sanitizeAttribute(string $element, string $attribute, string $value, HtmlSanitizerConfig $config): ?string
    {
        if (! str_starts_with(strtolower(ltrim($value)), 'data:')) {
            return $value;
        }

        return preg_match(self::DATA_IMAGE, trim($value)) ? trim($value) : null;
    }
}

<?php

namespace Wysio\Laravel\Sanitizer\AttributeSanitizers;

use Symfony\Component\HtmlSanitizer\HtmlSanitizerConfig;
use Symfony\Component\HtmlSanitizer\Visitor\AttributeSanitizer\AttributeSanitizerInterface;

/**
 * Links may only open in a new tab (`target="_blank"`), and `rel` keeps only link
 * types that restrict what the linked page gets.
 *
 * @internal Not part of the public API (see API.md); may change in a minor release.
 */
final class LinkAttributeSanitizer implements AttributeSanitizerInterface
{
    public const REL_TYPES = ['noopener', 'noreferrer', 'nofollow', 'ugc', 'sponsored'];

    public function getSupportedElements(): ?array
    {
        return ['a'];
    }

    public function getSupportedAttributes(): ?array
    {
        return ['target', 'rel'];
    }

    public function sanitizeAttribute(string $element, string $attribute, string $value, HtmlSanitizerConfig $config): ?string
    {
        if ($attribute === 'target') {
            return strtolower(trim($value)) === '_blank' ? '_blank' : null;
        }

        $types = preg_split('/[ \t\n\f\r]+/', strtolower($value), -1, PREG_SPLIT_NO_EMPTY);
        $kept = array_values(array_unique(array_intersect($types, self::REL_TYPES)));

        return $kept === [] ? null : implode(' ', $kept);
    }
}

<?php

namespace Wysio\Laravel\Sanitizer\AttributeSanitizers;

use Symfony\Component\HtmlSanitizer\HtmlSanitizerConfig;
use Symfony\Component\HtmlSanitizer\Visitor\AttributeSanitizer\AttributeSanitizerInterface;

/** Keeps only allow-listed class names, per element; drops `class` when none are left.
 *
 * @internal Not part of the public API (see API.md); may change in a minor release.
 */
final class ClassAttributeSanitizer implements AttributeSanitizerInterface
{
    /** @param  array<string, list<string>>  $classes  element => allowed class names */
    public function __construct(private readonly array $classes) {}

    public function getSupportedElements(): ?array
    {
        return null;
    }

    public function getSupportedAttributes(): ?array
    {
        return ['class'];
    }

    public function sanitizeAttribute(string $element, string $attribute, string $value, HtmlSanitizerConfig $config): ?string
    {
        $allowed = $this->classes[$element] ?? [];
        $names = preg_split('/[ \t\n\f\r]+/', $value, -1, PREG_SPLIT_NO_EMPTY);
        $kept = array_values(array_unique(array_intersect($names, $allowed)));

        return $kept === [] ? null : implode(' ', $kept);
    }
}

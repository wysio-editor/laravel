<?php

namespace Wysio\Laravel\Sanitizer\AttributeSanitizers;

use Symfony\Component\HtmlSanitizer\HtmlSanitizerConfig;
use Symfony\Component\HtmlSanitizer\Visitor\AttributeSanitizer\AttributeSanitizerInterface;

/** Numeric attributes (start, width, colspan, …) must be whole numbers from 1 to a maximum.
 *
 * @internal Not part of the public API (see API.md); may change in a minor release.
 */
final class IntegerAttributeSanitizer implements AttributeSanitizerInterface
{
    /** @param  array<string, int>  $maxima  attribute => largest allowed value */
    public function __construct(private readonly array $maxima) {}

    public function getSupportedElements(): ?array
    {
        return null;
    }

    public function getSupportedAttributes(): ?array
    {
        return array_keys($this->maxima);
    }

    public function sanitizeAttribute(string $element, string $attribute, string $value, HtmlSanitizerConfig $config): ?string
    {
        $value = trim($value);

        if (! preg_match('/^\d{1,9}$/', $value)) {
            return null;
        }

        $number = (int) $value;

        return $number >= 1 && $number <= $this->maxima[$attribute] ? (string) $number : null;
    }
}

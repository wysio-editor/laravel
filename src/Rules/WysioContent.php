<?php

namespace Wysio\Laravel\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use InvalidArgumentException;
use Wysio\Laravel\Rendering\JsonDocument;
use Wysio\Laravel\Rendering\PlainText;
use Wysio\Laravel\Wysio;

/**
 * Validates editor content:
 *
 *     'body' => [new WysioContent(format: 'html', maxLength: 5000, required: true)],
 *     'body' => 'wysio:html,5000,required',
 *
 * - The value must be content in `format`: an HTML or Markdown string, or a
 *   ProseMirror JSON document (string or array).
 * - It must not be larger than config('wysio.sanitizer.max_input_length') bytes;
 *   the sanitiser would otherwise cut it off.
 * - `required`: there must be text or an image left after sanitising, so
 *   `<p></p>` or `<p><script>…</script></p>` don't count as content.
 * - `maxLength`: counted on the plain text (characters, line breaks not counted).
 *
 * Validation does not change the value: sanitise it before storing (the WysioHtml
 * cast does this).
 */
class WysioContent implements ValidationRule
{
    public const FORMATS = ['html', 'json', 'markdown'];

    /** Implicit when required, so the rule also runs for missing or empty values. */
    public bool $implicit;

    public function __construct(
        public readonly string $format = 'html',
        public readonly ?int $maxLength = null,
        public readonly bool $required = false,
    ) {
        if (! in_array($format, self::FORMATS, true)) {
            throw new InvalidArgumentException(
                "Wysio: unknown content format [$format]; use one of: ".implode(', ', self::FORMATS).'.'
            );
        }

        $this->implicit = $required;
    }

    /**
     * From string rule parameters, in any order: a format, a maximum length and
     * `required`, e.g. `wysio:json,5000,required`.
     *
     * @param  list<string>  $parameters
     */
    public static function fromParameters(array $parameters): self
    {
        $format = 'html';
        $maxLength = null;
        $required = false;

        foreach ($parameters as $parameter) {
            $parameter = trim($parameter);
            match (true) {
                $parameter === 'required' => $required = true,
                ctype_digit($parameter) => $maxLength = (int) $parameter,
                default => $format = $parameter,
            };
        }

        return new self($format, $maxLength, $required);
    }

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if ($failure = $this->failure($value)) {
            $fail($failure[0])->translate($failure[1]);
        }
    }

    /**
     * Why the value fails, as a translation key with replacements, or null when it passes.
     *
     * @return array{0: string, 1: array<string, string|int>}|null
     */
    public function failure(mixed $value): ?array
    {
        if ($value === null || $value === '' || $value === []) {
            return $this->required ? ['validation.required', []] : null;
        }

        $maxBytes = (int) config('wysio.sanitizer.max_input_length', 1_000_000);
        $bytes = is_string($value) ? strlen($value) : strlen((string) json_encode($value));
        if ($maxBytes !== -1 && $bytes > $maxBytes) {
            return ['wysio::validation.too_large', []];
        }

        $content = $this->inspect($value);
        if ($content === null) {
            return ['wysio::validation.invalid', ['format' => self::label($this->format)]];
        }

        [$text, $hasContent] = $content;

        if ($this->required && ! $hasContent) {
            return ['validation.required', []];
        }

        if ($this->maxLength !== null && mb_strlen(str_replace("\n", '', $text)) > $this->maxLength) {
            return ['validation.max.string', ['max' => $this->maxLength]];
        }

        return null;
    }

    /**
     * The plain text, and whether there is text or media, or null when the value
     * is not valid content in the format.
     *
     * @return array{0: string, 1: bool}|null
     */
    private function inspect(mixed $value): ?array
    {
        if ($this->format === 'json') {
            $doc = is_array($value) || is_string($value) ? JsonDocument::parse($value) : null;

            return $doc ? [$doc->text(), $doc->hasContent()] : null;
        }

        if (! is_string($value) || ! mb_check_encoding($value, 'UTF-8')) {
            return null;
        }

        $wysio = app(Wysio::class);
        $html = $this->format === 'markdown' ? $wysio->renderMarkdown($value) : $wysio->sanitize($value);
        $text = PlainText::fromHtml($html);

        return [$text, $text !== '' || str_contains($html, '<img ')];
    }

    private static function label(string $format): string
    {
        return match ($format) {
            'html' => 'HTML',
            'json' => 'JSON',
            'markdown' => 'Markdown',
        };
    }
}

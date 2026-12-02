<?php

namespace Wysio\Laravel\Casts;

use Illuminate\Contracts\Database\Eloquent\CastsInboundAttributes;
use Illuminate\Database\Eloquent\Model;
use InvalidArgumentException;
use Stringable;
use Wysio\Laravel\Wysio;

/**
 * Sanitises editor HTML when it is set on the model, so only sanitised HTML is
 * stored. Reading returns the stored HTML as is.
 *
 *     protected function casts(): array
 *     {
 *         return ['body' => WysioHtml::class];
 *     }
 *
 * Content stored before the cast was added (e.g. from TinyMCE) is not sanitised
 * until it is saved again; render it with {!! Wysio::sanitize($post->body) !!}
 * or re-save the records once.
 *
 * Inbound-only: Eloquent would otherwise cache an assigned object (e.g. an
 * HtmlString) and return it unsanitised until the model is reloaded.
 */
class WysioHtml implements CastsInboundAttributes
{
    public function set(Model $model, string $key, mixed $value, array $attributes): ?string
    {
        if ($value === null) {
            return null;
        }

        if (! is_string($value) && ! $value instanceof Stringable) {
            throw new InvalidArgumentException(sprintf(
                'Wysio: the [%s] attribute of %s expects an HTML string, %s given.',
                $key,
                $model::class,
                get_debug_type($value),
            ));
        }

        return app(Wysio::class)->sanitize((string) $value);
    }
}

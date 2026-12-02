<?php

namespace Wysio\Laravel\Facades;

use Illuminate\Support\Facades\Facade;

/**
 * @see \Wysio\Laravel\Wysio
 */
class Wysio extends Facade
{
    protected static function getFacadeAccessor(): string
    {
        return \Wysio\Laravel\Wysio::class;
    }
}

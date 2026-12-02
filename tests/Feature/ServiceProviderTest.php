<?php

use Wysio\Laravel\Facades\Wysio as WysioFacade;
use Wysio\Laravel\Wysio;

it('binds the Wysio class as a singleton', function () {
    expect(app(Wysio::class))
        ->toBeInstanceOf(Wysio::class)
        ->toBe(app(Wysio::class))
        ->toBe(app('wysio'));
});

it('resolves the facade to the bound instance', function () {
    expect(WysioFacade::getFacadeRoot())->toBe(app(Wysio::class));
});

<?php

namespace Wysio\Laravel\Tests;

use Orchestra\Testbench\TestCase as Orchestra;
use Wysio\Laravel\Facades\Wysio;
use Wysio\Laravel\WysioServiceProvider;

abstract class TestCase extends Orchestra
{
    protected function getPackageProviders($app): array
    {
        return [WysioServiceProvider::class];
    }

    protected function getPackageAliases($app): array
    {
        return ['Wysio' => Wysio::class];
    }
}

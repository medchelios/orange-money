<?php

namespace Tmoh\OrangeMoney\Tests;

use Orchestra\Testbench\TestCase as Testbench;
use Tmoh\OrangeMoney\OrangeMoneyServiceProvider;

class TestCase extends Testbench
{
    protected function getPackageProviders($app): array
    {
        return [OrangeMoneyServiceProvider::class];
    }

    protected function defineEnvironment($app): void
    {
        $app['config']->set('cache.default', 'array');
        $app['config']->set('orange-money.client_id', 'id');
        $app['config']->set('orange-money.client_secret', 'secret');
        $app['config']->set('orange-money.callback.enabled', true);
        $app['config']->set('orange-money.callback.auth_header', 'Basic expected');
    }
}

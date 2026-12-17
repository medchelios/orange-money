<?php

namespace Tmoh\OrangeMoney;

use Illuminate\Contracts\Cache\Repository as Cache;
use Illuminate\Http\Client\Factory as Http;
use Illuminate\Support\ServiceProvider;
use Tmoh\OrangeMoney\Console\CredentialsCommand;
use Tmoh\OrangeMoney\Contracts\OrangeMoneyGateway;
use Tmoh\OrangeMoney\Exceptions\InvalidRequestException;

class OrangeMoneyServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->mergeConfigFrom(__DIR__.'/config/orange-money.php', 'orange-money');

        $this->app->singleton(OrangeMoneyGateway::class, function ($app) {
            /** @var array<string, mixed> $config */
            $config = $app['config']->get('orange-money');

            if (empty($config['client_id']) || empty($config['client_secret'])) {
                throw new InvalidRequestException('ORANGE_MONEY_B2B_CLIENT_ID and ORANGE_MONEY_B2B_CLIENT_SECRET must be configured.');
            }

            return new OrangeMoneyService(
                new OrangeMoneyClient(
                    $app->make(Http::class),
                    $app->make(Cache::class),
                    (string) $config['base_url'],
                    (string) $config['client_id'],
                    (string) $config['client_secret'],
                    (int) $config['timeout'],
                ),
                (string) $config['country'],
                empty($config['currency']) ? null : (string) $config['currency'],
            );
        });
    }

    public function boot(): void
    {
        if (config('orange-money.callback.enabled')) {
            $this->loadRoutesFrom(__DIR__.'/routes/callbacks.php');
        }

        if ($this->app->runningInConsole()) {
            $this->publishes([__DIR__.'/config/orange-money.php' => config_path('orange-money.php')], 'config');
            $this->commands([CredentialsCommand::class]);
        }
    }
}

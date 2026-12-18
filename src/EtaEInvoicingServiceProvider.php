<?php

declare(strict_types=1);

namespace EtaEInvoicing;

use Illuminate\Contracts\Foundation\Application;
use EtaEInvoicing\Signing\Signer;
use Illuminate\Support\ServiceProvider;

final class EtaEInvoicingServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->mergeConfigFrom(__DIR__ . '/../config/eta-einvoice.php', 'eta-einvoice');

        $this->app->singleton(EtaClient::class, function (Application $app): EtaClient {
            return new EtaClient($app->make('http'), (array) $app['config']->get('eta-einvoice', []));
        });

        $this->app->singleton(Signer::class, function (Application $app): Signer {
            $config = (array) $app['config']->get('eta-einvoice', []);

            return new Signer(
                (string) ($config['certificate_path'] ?? ''),
                (string) ($config['private_key_path'] ?? ''),
                $config['private_key_passphrase'] ?? null,
            );
        });
    }

    public function boot(): void
    {
        $this->publishes([
            __DIR__ . '/../config/eta-einvoice.php' => $this->app->configPath('eta-einvoice.php'),
        ], 'eta-einvoice-config');
    }
}

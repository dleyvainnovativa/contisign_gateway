<?php

namespace App\Providers;

use App\Contracts\ContiSignClient;
use App\Services\Contisign\ContisignAuthService;
use App\Services\Contisign\MockContiSignClient;
use App\Services\Contisign\RealContiSignClient;
use Illuminate\Support\ServiceProvider;

/*
|--------------------------------------------------------------------------
| ContiSignServiceProvider
|--------------------------------------------------------------------------
| Binds the ContiSignClient contract to the driver chosen in config. Register
| it in bootstrap/providers.php (Laravel 11+) or config/app.php providers.
|
| Default driver is 'mock', so a fresh install never touches ContiSign until
| CONTISIGN_DRIVER=real is set with valid credentials.
*/
class ContiSignServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(ContisignAuthService::class);

        $this->app->bind(ContiSignClient::class, function ($app) {
            return match ((string) config('contisign.driver', 'mock')) {
                'real'  => new RealContiSignClient($app->make(ContisignAuthService::class)),
                default => new MockContiSignClient(),
            };
        });
    }
}

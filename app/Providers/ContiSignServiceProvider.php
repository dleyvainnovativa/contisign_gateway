<?php

namespace App\Providers;

use App\Contracts\ContiSignClient;
use App\Services\Contisign\ContisignAuthService;
use App\Services\Contisign\MockContiSignClient;
use App\Services\Contisign\RealContiSignClient;
use Illuminate\Support\Facades\Route;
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

    public function boot(): void
    {
        // Built-in ContiSign emulator (dev/staging only). Never in production,
        // even if the flag is accidentally left on.
        if (config('contisign.emulator.enabled') && ! $this->app->isProduction()) {
            Route::middleware('api')
                ->prefix('emulator/contisign')
                ->group(base_path('routes/emulator.php'));
        }
    }
}

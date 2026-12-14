<?php

namespace App\Providers;

use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        // One mock BPJS server per app instance, so a test can flip its switches.
        $this->app->singleton(\App\Integrations\Bpjs\Mock\BpjsMockResponder::class);
        // One VClaimService per request, so insertSep reuses the referral lookup made just before it.
        $this->app->scoped(\App\Integrations\Bpjs\VClaimService::class);
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        //
    }
}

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
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        //
    }
}

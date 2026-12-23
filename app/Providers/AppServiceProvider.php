<?php

namespace App\Providers;

use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\URL;
use RuntimeException;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     *
     * @return void
     */
    public function register()
    {
        //
    }

    /**
     * Bootstrap any application services.
     *
     * @return void
     */
    public function boot()
    {
        $this->validateEnvironment();

        Schema::defaultStringLength(191);

        if (config('app.force_https', false)){
                URL::forceScheme('https');
        }
    }

    private function validateEnvironment()
    {
        $environment = (string) config('app.env', 'production');

        if ($environment === 'dev' || $environment === 'testing' || $this->isBuildTimeCommand()) {
            return;
        }

        if (config('app.debug')) {
            throw new RuntimeException(
                "APP_DEBUG deve ser false fora do ambiente dev (ambiente atual: {$environment})."
            );
        }

        if (!filter_var(config('session.secure'), FILTER_VALIDATE_BOOLEAN)) {
            throw new RuntimeException(
                "SESSION_SECURE_COOKIE deve ser true fora do ambiente dev (ambiente atual: {$environment})."
            );
        }
    }

    private function isBuildTimeCommand()
    {
        if (PHP_SAPI !== 'cli' || !isset($_SERVER['argv']) || !is_array($_SERVER['argv'])) {
            return false;
        }

        return (bool) array_intersect($_SERVER['argv'], ['package:discover', 'vendor:publish']);
    }
}

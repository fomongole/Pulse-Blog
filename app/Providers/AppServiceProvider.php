<?php

namespace App\Providers;

use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Str;
use Illuminate\Database\Eloquent\Model;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        RateLimiter::for('login', function (Request $request) {
            $login = Str::lower((string) $request->input('login'));

            return [
                Limit::perMinute(5)->by($login.'|'.$request->ip()), // per account + IP
                Limit::perMinute(20)->by($request->ip()),           // per IP overall
            ];
        });

        Model::preventLazyLoading(! $this->app->isProduction());
    }
}
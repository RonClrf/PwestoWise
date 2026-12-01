<?php

namespace App\Providers;

use App\Services\ExternalHttp;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Foundation\Events\DiagnosingHealth;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->scoped(ExternalHttp::class);
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        RateLimiter::for('planner-read', fn (Request $request) => Limit::perMinute(60)->by($request->ip()));
        RateLimiter::for('planner-submit', fn (Request $request) => Limit::perMinute(15)->by($request->ip()));

        Event::listen(DiagnosingHealth::class, function (): void {
            Cache::get('pwestowise:health-probe');
            if (config('session.driver') === 'database') {
                DB::connection(config('session.connection'))->table(config('session.table'))->exists();
            }
        });
    }
}

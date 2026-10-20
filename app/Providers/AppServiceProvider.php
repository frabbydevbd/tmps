<?php

namespace App\Providers;

use App\Services\Setting\IntegrationSettingService;
use Carbon\CarbonInterval;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\ServiceProvider;
use Laravel\Passport\Passport;
use Throwable;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->singleton(IntegrationSettingService::class);
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        Passport::tokensExpireIn(CarbonInterval::days(15));
        Passport::refreshTokensExpireIn(CarbonInterval::days(30));
        Passport::personalAccessTokensExpireIn(CarbonInterval::months(6));

        $this->applyIntegrationSettings();
        Queue::before(fn () => $this->applyIntegrationSettings());
    }

    /**
     * Put credentials saved in Settings > Integrations over the .env values.
     * A failure here must never take the whole app down.
     */
    private function applyIntegrationSettings(): void
    {
        try {
            $this->app->make(IntegrationSettingService::class)->apply();
        } catch (Throwable $exception) {
            report($exception);
        }
    }
}

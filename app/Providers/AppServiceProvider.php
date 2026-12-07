<?php

namespace App\Providers;

use App\Services\Auth\ApiScope;
use App\Services\Sunat\GreTransport;
use App\Services\Sunat\SunatGreTransport;
use App\Services\Sunat\SoapStatusConsultant;
use App\Services\Sunat\SunatSoapStatusConsultant;
use App\Services\Webhooks\DnsResolver;
use App\Services\Webhooks\NativeDnsResolver;
use App\Services\Webhooks\WebhookTransport;
use App\Services\Webhooks\HttpWebhookTransport;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->bind(GreTransport::class, SunatGreTransport::class);
        $this->app->bind(SoapStatusConsultant::class, SunatSoapStatusConsultant::class);
        $this->app->bind(DnsResolver::class, NativeDnsResolver::class);
        $this->app->bind(WebhookTransport::class, HttpWebhookTransport::class);
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        RateLimiter::for('billing-api', function (Request $request): Limit {
            $scope = $request->attributes->get(ApiScope::class);
            $key = $scope instanceof ApiScope
                ? 'client:'.$scope->client->getKey().':company:'.$scope->company->getKey()
                : $request->ip();

            return Limit::perMinute((int) env('BILLING_API_RATE_LIMIT', 300))->by($key);
        });
    }
}

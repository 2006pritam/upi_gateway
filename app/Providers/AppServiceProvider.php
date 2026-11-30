<?php

namespace App\Providers;

use App\Models\PaymentAccount;
use App\Policies\PaymentAccountPolicy;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        // Hosts without pdo_pgsql (e.g. Appwrite Functions) use a pure-PHP PostgreSQL driver.
        if (filter_var(env('DB_PURE_PHP', false), FILTER_VALIDATE_BOOLEAN)) {
            $this->app->bind('db.connector.pgsql', fn () => new \App\Support\PurePg\PurePgConnector);
        }
    }

    public function boot(): void
    {
        // Never render detailed exception pages in production, even if an
        // environment file was accidentally deployed with APP_DEBUG=true.
        if ($this->app->isProduction()) {
            config(['app.debug' => false]);
        }

        // The API throttle is enforced inside AuthenticateApiKey. Payment pages use the
        // named limiters below; other routes use throttle:X,Y with their own prefix.
        $this->registerPaymentLimits();

        Gate::policy(PaymentAccount::class, PaymentAccountPolicy::class);

        view()->share('csp_nonce', '');
    }

    /**
     * Every payment URL counts its own requests. Plain throttle:X,Y keys on the visitor
     * only, so one customer's status checks would use up another's "Pay" attempts when
     * they share a network address (mobile carriers, shop Wi-Fi).
     */
    private function registerPaymentLimits(): void
    {
        // name => [per minute for one payment URL, per minute for one address overall]
        $limits = [
            'pay-view' => [60, 600],
            'pay-status' => [40, 600],
            'pay-start' => [20, 120],
            'pay-return' => [30, 200],
            'pay-utr' => [10, 60],
            'pay-receipt' => [30, 200],
            'pay-link' => [30, 60],
            'pay-simulate' => [20, 120],
        ];

        foreach ($limits as $name => [$perUrl, $perAddress]) {
            RateLimiter::for($name, function (Request $request) use ($perUrl, $perAddress) {
                // The raw URL segment: throttling runs before the model is looked up.
                $route = $request->route();
                $target = $route->originalParameter('order') ?? $route->originalParameter('link');

                return [
                    Limit::perMinute($perUrl)->by('url|'.$target.'|'.$request->ip()),
                    Limit::perMinute($perAddress)->by('address|'.$request->ip()),
                ];
            });
        }
    }
}

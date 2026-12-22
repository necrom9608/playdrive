<?php

namespace App\Providers;

use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        //
    }

    public function boot(): void
    {
        Schema::defaultStringLength(191);

        $this->configurePurchaseSignLimits();
        $this->configurePlayerGameLimits();

        // Energiemeter: eigen teller, want de Playscope-pc's achter hetzelfde IP-adres vullen de gedeelde.
        RateLimiter::for('energy-readings', fn (Request $request) => Limit::perMinute(60)->by('energy|' . $request->ip()));
    }

    /**
     * Spellen (ORBLES, ...) koppelen: eigen tellers per IP, want in een zaal zitten veel pc's
     * achter hetzelfde adres en het spel vraagt elke paar seconden of de code al bevestigd is.
     */
    private function configurePlayerGameLimits(): void
    {
        RateLimiter::for('game-link-start', fn (Request $request) => Limit::perMinute(20)->by('game-start|' . $request->ip()));
        RateLimiter::for('game-link-poll', fn (Request $request) => Limit::perMinute(240)->by('game-poll|' . $request->ip()));
        RateLimiter::for('game-me', fn (Request $request) => Limit::perMinute(240)->by('game-me|' . $request->ip()));
        RateLimiter::for('game-member', fn (Request $request) => Limit::perMinute(20)->by('game-member|' . ($request->user()?->id ?? $request->ip())));
        RateLimiter::for('game-voucher', fn (Request $request) => Limit::perMinute(5)->by('game-voucher|' . ($request->user()?->id ?? $request->ip())));
    }

    /**
     * Limieten voor de publieke ondertekenpagina (/borderel/{token}).
     *
     * Een gewone `throttle:10,1` deelt zijn teller met álle andere throttled routes van
     * hetzelfde IP (bv. de banners op de frontdesk). Aan de balie zit de verkoper op hetzelfde
     * netwerk als de kassa, dus die teller was meteen vol. Benoemde limieten tellen apart,
     * per link en per IP.
     */
    private function configurePurchaseSignLimits(): void
    {
        $key = fn (Request $request, string $scope) => 'borderel|' . $scope . '|' . $request->route('token') . '|' . $request->ip();

        RateLimiter::for('purchase-sign-view', fn (Request $request) => Limit::perMinute(120)->by($key($request, 'view')));

        RateLimiter::for('purchase-sign-files', fn (Request $request) => Limit::perMinute(600)->by($key($request, 'files')));

        RateLimiter::for('purchase-sign-submit', fn (Request $request) => Limit::perMinute(30)
            ->by($key($request, 'submit'))
            ->response(fn () => response()->json([
                'message' => 'Even te veel pogingen. Wacht een minuutje en probeer dan opnieuw.',
            ], 429)));
    }
}

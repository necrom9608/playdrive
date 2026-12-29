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
        $this->configureDeviceLimits();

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
     * Toestellen in de zaal (Playscope, tablets, kiosk) en het koppelen ervan: eigen tellers.
     *
     * Met een gewone `throttle:N,1` vulden de toestellen samen de teller van het IP-adres, en kreeg een medewerker
     * op dezelfde wifi bij de eerste koppelpoging al "Too Many Attempts".
     */
    private function configureDeviceLimits(): void
    {
        // Laravel telt vóór venue.device en staff.auth, dus op de sleutel van het toestel en de sessie, niet op het model.
        // Het plafond per IP houdt aanvragen met verzonnen sleutels tegen.
        $token = fn (Request $request) => sha1((string) $request->bearerToken());
        RateLimiter::for('venue-device', fn (Request $request) => [
            Limit::perMinute(300)->by('device|' . $token($request)),
            Limit::perMinute(6000)->by('device-ip|' . $request->ip()),
        ]);
        RateLimiter::for('arcade-source', fn (Request $request) => [
            Limit::perMinute(120)->by('arcade-source|' . $token($request)),
            Limit::perMinute(600)->by('arcade-source-ip|' . $request->ip()),
        ]);

        // Nog niet gekoppeld: per IP, ruim genoeg om een hele rij tablets na elkaar in te richten.
        RateLimiter::for('device-pair-start', fn (Request $request) => Limit::perMinute(60)->by('pair-start|' . $request->ip()));
        RateLimiter::for('device-pair-poll', fn (Request $request) => Limit::perMinute(900)->by('pair-poll|' . $request->ip()));

        // Banners op de schermen in de zaal en aan de balie: veel tegelijk bij het laden.
        RateLimiter::for('venue-banners', fn (Request $request) => Limit::perMinute(600)->by('banners|' . $request->ip()));

        // Koppelcode opzoeken en bevestigen in de staff-app: per medewerker (enkel admins raken verder), tegen raden.
        RateLimiter::for('staff-pairing', fn (Request $request) => Limit::perMinute(30)
            ->by('staff-pairing|' . ($request->session()->get('staff_auth.user_id') ?? $request->ip()))
            ->response(fn () => response()->json([
                'message' => 'Even te veel pogingen. Wacht een minuutje en probeer dan opnieuw.',
            ], 429)));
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

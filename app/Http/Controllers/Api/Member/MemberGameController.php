<?php

namespace App\Http\Controllers\Api\Member;

use App\Domain\PlayerGames\PlayerGames;
use App\Http\Controllers\Controller;
use App\Models\AccountGame;
use App\Models\GameInstall;
use App\Models\GameLinkCode;
use App\Models\GameVoucher;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Spellen in de member app: een pc koppelen (code van het scherm), je spellen en pc's, vouchers.
 *
 *   GET    /games                       je spellen met hun gekoppelde pc's
 *   GET    /games/link/{code}           wat er gekoppeld wordt (voor het bevestigscherm)
 *   POST   /games/link/{code}/confirm   pc koppelen → 409 + installs als er al te veel pc's zijn
 *   POST   /games/link/{code}/cancel
 *   DELETE /games/installs/{id}         pc ontkoppelen
 *   POST   /games/vouchers/redeem       {"code": "PD-XXXX-XXXX"}
 */
class MemberGameController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $account = $request->user();

        $owned = AccountGame::query()
            ->where('account_id', $account->id)
            ->whereNull('revoked_at')
            ->get()
            ->keyBy('game');

        $games = collect(config('games', []))
            ->map(function (array $game, string $slug) use ($account, $owned) {
                $installs = PlayerGames::installs($account, $slug);

                return [
                    'slug'         => $slug,
                    'name'         => $game['name'],
                    'owned'        => $owned->has($slug),
                    'source'       => $owned->get($slug)?->source,
                    'installs_max' => PlayerGames::maxInstalls($slug),
                    'installs'     => $installs->map(fn (GameInstall $i) => $this->install($i))->values(),
                ];
            })
            // Enkel spellen die je bezit of al eens op een pc gebruikte
            ->filter(fn (array $g) => $g['owned'] || $g['installs']->isNotEmpty())
            ->values();

        return response()->json(['data' => $games]);
    }

    public function showLink(Request $request, string $code): JsonResponse
    {
        $link = PlayerGames::pendingLink($code);
        abort_unless($link, 404, 'Code niet gevonden of verlopen. Kijk de code op het scherm na, of vraag een nieuwe.');

        return response()->json(['data' => $this->linkData($request, $link)]);
    }

    public function confirm(Request $request, string $code): JsonResponse
    {
        $link = PlayerGames::pendingLink($code);
        abort_unless($link, 404, 'Code niet gevonden of verlopen. Kijk de code op het scherm na, of vraag een nieuwe.');

        $account = $request->user();
        $install = PlayerGames::confirmLink($link, $account);

        if (! $install) {
            $max = PlayerGames::maxInstalls($link->game);

            return response()->json([
                'message'  => "Je bent al op $max pc's ingelogd. Ontkoppel er eerst één.",
                'installs' => PlayerGames::installs($account, $link->game)->map(fn (GameInstall $i) => $this->install($i))->values(),
            ], 409);
        }

        return response()->json([
            'message' => 'Gekoppeld.',
            'data'    => [
                'owned' => PlayerGames::owns($account, $link->game),
                'name'  => $install->name,
            ],
        ]);
    }

    public function cancel(string $code): JsonResponse
    {
        $link = PlayerGames::pendingLink($code);
        $link?->forceFill(['status' => GameLinkCode::CANCELLED])->save();

        return response()->json(['message' => 'Geannuleerd.']);
    }

    public function unlinkInstall(Request $request, int $id): JsonResponse
    {
        GameInstall::query()
            ->whereKey($id)
            ->where('account_id', $request->user()->id)
            ->firstOrFail()
            ->delete();

        return response()->json(['message' => 'Pc ontkoppeld.']);
    }

    public function redeem(Request $request): JsonResponse
    {
        $data = $request->validate(['code' => ['required', 'string', 'max:32']]);
        $account = $request->user();

        $voucher = GameVoucher::query()->where('code', PlayerGames::normalizeVoucher($data['code']))->first();

        if (! $voucher || $voucher->revoked_at || ! PlayerGames::game($voucher->game)) {
            return response()->json(['message' => 'Deze voucher bestaat niet. Kijk de code na.'], 422);
        }

        $name = PlayerGames::game($voucher->game)['name'];

        if ($voucher->redeemed_at) {
            $mine = $voucher->redeemed_by_account_id === $account->id;

            return response()->json([
                'message' => $mine ? "Je hebt deze voucher al ingewisseld. $name staat op je account." : 'Deze voucher werd al ingewisseld.',
            ], 422);
        }

        if (PlayerGames::owns($account, $voucher->game)) {
            return response()->json(['message' => "Je hebt $name al. Geef de voucher aan iemand anders!"], 422);
        }

        $claimed = GameVoucher::query()
            ->whereKey($voucher->id)
            ->whereNull('redeemed_at')
            ->update(['redeemed_by_account_id' => $account->id, 'redeemed_at' => now()]);

        abort_unless($claimed === 1, 409, 'Deze voucher werd net ingewisseld.');

        PlayerGames::grant($account, $voucher->game, AccountGame::SOURCE_VOUCHER, $voucher->code);

        return response()->json([
            'message' => "$name staat nu op je account.",
            'data'    => ['game' => $voucher->game, 'name' => $name],
        ]);
    }

    // ------------------------------------------------------------------

    private function linkData(Request $request, GameLinkCode $link): array
    {
        $account = $request->user();
        $installs = PlayerGames::installs($account, $link->game);
        $already = $installs->contains(fn (GameInstall $i) => $i->install_id === $link->install_id);

        return [
            'code'         => $link->code,
            'display'      => PlayerGames::displayCode($link->code),
            'game'         => ['slug' => $link->game, 'name' => PlayerGames::game($link->game)['name'] ?? $link->game],
            'device_name'  => $link->name,
            'owned'        => PlayerGames::owns($account, $link->game),
            'already'      => $already,
            'installs'     => $installs->count(),
            'installs_max' => PlayerGames::maxInstalls($link->game),
            'expires_at'   => $link->expires_at->toIso8601String(),
        ];
    }

    private function install(GameInstall $i): array
    {
        return [
            'id'           => $i->id,
            'name'         => $i->name,
            'linked_at'    => $i->created_at?->toIso8601String(),
            'last_seen_at' => $i->last_seen_at?->toIso8601String(),
        ];
    }
}

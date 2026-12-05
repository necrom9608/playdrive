<?php

namespace App\Http\Controllers\Api\Public;

use App\Domain\PlayerGames\PlayerGames;
use App\Http\Controllers\Controller;
use App\Models\GameLinkCode;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;

/**
 * Wat een spel (ORBLES, ...) zelf aanroept, zonder PlayDrive-login:
 *
 *   POST /api/games/{game}/link          {"install": "...", "name": "GAME-INN-LOUNGE"}
 *        → {"code": "K7P4QX", "display": "K7P-4QX", "secret": "...", "url": ".../koppel/K7P4QX", "expires_in": 600}
 *   POST /api/games/link/poll            {"code": "K7P4QX", "secret": "..."}
 *        → {"status": "pending"} | {"status": "expired"} | {"status": "cancelled"}
 *        | {"status": "confirmed", "token": "...", "account": {...}, "owned": true}   (token maar één keer)
 *   GET  /api/games/{game}/me            Authorization: Bearer <token>
 *        → {"account": {"id", "first_name", "name"}, "owned": true, "installs_max": 3}   401 = afgemeld
 *   POST /api/games/{game}/logout        Authorization: Bearer <token>   → pc afmelden
 */
class GameLinkController extends Controller
{
    public function start(Request $request, string $game): JsonResponse
    {
        abort_unless(PlayerGames::game($game), 404, 'Onbekend spel.');

        $data = $request->validate([
            'install' => ['required', 'string', 'min:8', 'max:64', 'regex:/^[A-Za-z0-9_\-]+$/'],
            'name'    => ['nullable', 'string', 'max:80'],
        ]);

        $name = trim((string) ($data['name'] ?? '')) ?: 'Pc';

        [$link, $secret] = PlayerGames::startLink($game, $data['install'], $name);

        return response()->json([
            'code'       => $link->code,
            'display'    => PlayerGames::displayCode($link->code),
            'secret'     => $secret,
            'url'        => rtrim((string) config('app.url'), '/') . '/koppel/' . $link->code,
            'expires_in' => PlayerGames::LINK_MINUTES * 60,
        ], 201);
    }

    public function poll(Request $request): JsonResponse
    {
        $data = $request->validate([
            'code'   => ['required', 'string', 'max:16'],
            'secret' => ['required', 'string', 'max:64'],
        ]);

        $link = GameLinkCode::query()->where('code', PlayerGames::normalizeCode($data['code']))->first();

        if (! $link || ! hash_equals($link->secret_hash, hash('sha256', $data['secret']))) {
            return response()->json(['status' => 'expired']);
        }

        if ($link->status === GameLinkCode::CANCELLED) {
            return response()->json(['status' => 'cancelled']);
        }

        if ($link->status === GameLinkCode::CONFIRMED && $link->token_encrypted) {
            $token = Crypt::decryptString($link->token_encrypted);
            $link->forceFill(['status' => GameLinkCode::DELIVERED, 'token_encrypted' => null])->save();
            $account = $link->account;

            return response()->json([
                'status'  => 'confirmed',
                'token'   => $token,
                'account' => $this->account($account),
                'owned'   => $account ? PlayerGames::owns($account, $link->game) : false,
            ]);
        }

        if ($link->status !== GameLinkCode::PENDING || $link->isExpired()) {
            return response()->json(['status' => 'expired']);
        }

        return response()->json(['status' => 'pending']);
    }

    public function me(Request $request, string $game): JsonResponse
    {
        abort_unless(PlayerGames::game($game), 404, 'Onbekend spel.');

        $install = PlayerGames::installForToken($game, $request->bearerToken());
        if (! $install || ! $install->account) {
            return response()->json(['message' => 'Niet (meer) ingelogd.'], 401);
        }

        if (! $install->last_seen_at || $install->last_seen_at->lt(now()->subMinutes(5))) {
            $install->forceFill(['last_seen_at' => now()])->save();
        }

        return response()->json([
            'account'      => $this->account($install->account),
            'owned'        => PlayerGames::owns($install->account, $game),
            'installs_max' => PlayerGames::maxInstalls($game),
        ]);
    }

    public function logout(Request $request, string $game): JsonResponse
    {
        abort_unless(PlayerGames::game($game), 404, 'Onbekend spel.');

        PlayerGames::installForToken($game, $request->bearerToken())?->delete();

        return response()->json(['ok' => true]);
    }

    private function account($account): ?array
    {
        if (! $account) {
            return null;
        }

        return [
            'id'         => $account->id,
            'first_name' => $account->first_name,
            'name'       => PlayerGames::accountName($account),
        ];
    }
}

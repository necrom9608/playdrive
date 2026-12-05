<?php

namespace App\Http\Controllers\Api\Admin;

use App\Domain\PlayerGames\PlayerGames;
use App\Http\Controllers\Controller;
use App\Models\Account;
use App\Models\AccountGame;
use App\Models\GameInstall;
use App\Models\GameVoucher;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Admin › Spellen: wie bezit welk spel (ORBLES, ...) en vouchers aanmaken.
 *
 *   GET    /admin/api/player-games
 *   GET    /admin/api/player-games/{game}/owners?q=
 *   POST   /admin/api/player-games/{game}/owners             {"email", "note"}
 *   DELETE /admin/api/player-games/{game}/owners/{account}
 *   GET    /admin/api/player-games/{game}/vouchers
 *   POST   /admin/api/player-games/{game}/vouchers           {"count", "note"}
 *   POST   /admin/api/player-games/vouchers/{voucher}/revoke
 */
class PlayerGameController extends Controller
{
    public function index(): JsonResponse
    {
        $games = collect(config('games', []))->map(fn (array $g, string $slug) => [
            'slug'          => $slug,
            'name'          => $g['name'],
            'max_installs'  => PlayerGames::maxInstalls($slug),
            'owners'        => AccountGame::query()->where('game', $slug)->whereNull('revoked_at')->count(),
            'installs'      => GameInstall::query()->where('game', $slug)->count(),
            'vouchers_open' => GameVoucher::query()->where('game', $slug)->whereNull('redeemed_at')->whereNull('revoked_at')->count(),
        ])->values();

        return response()->json(['data' => $games]);
    }

    public function owners(Request $request, string $game): JsonResponse
    {
        $this->game($game);
        $q = trim((string) $request->query('q', ''));

        $rows = AccountGame::query()
            ->where('game', $game)
            ->whereNull('revoked_at')
            ->with('account')
            ->when($q !== '', fn ($query) => $query->whereHas('account', fn ($a) => $a
                ->where('email', 'like', "%$q%")
                ->orWhere('first_name', 'like', "%$q%")
                ->orWhere('last_name', 'like', "%$q%")))
            ->orderByDesc('updated_at')
            ->limit(500)
            ->get();

        $installs = GameInstall::query()
            ->where('game', $game)
            ->whereIn('account_id', $rows->pluck('account_id'))
            ->selectRaw('account_id, count(*) as n')
            ->groupBy('account_id')
            ->pluck('n', 'account_id');

        return response()->json(['data' => $rows->map(fn (AccountGame $r) => [
            'account_id' => $r->account_id,
            'name'       => $r->account ? PlayerGames::accountName($r->account) : '—',
            'email'      => $r->account?->email,
            'source'     => $r->source,
            'source_ref' => $r->source_ref,
            'note'       => $r->note,
            'since'      => $r->updated_at?->toIso8601String(),
            'installs'   => (int) ($installs[$r->account_id] ?? 0),
        ])->values()]);
    }

    public function grant(Request $request, string $game): JsonResponse
    {
        $this->game($game);
        $data = $request->validate([
            'email' => ['required', 'email', 'max:255'],
            'note'  => ['nullable', 'string', 'max:255'],
        ]);

        $account = Account::query()->where('email', strtolower(trim($data['email'])))->first();
        if (! $account) {
            return response()->json(['message' => 'Geen PlayDrive-account met dit e-mailadres. Laat de speler eerst registreren.'], 404);
        }

        PlayerGames::grant($account, $game, AccountGame::SOURCE_MANUAL, null, $data['note'] ?? null);

        return response()->json(['message' => PlayerGames::accountName($account) . ' heeft nu ' . PlayerGames::game($game)['name'] . '.'], 201);
    }

    public function revoke(string $game, Account $account): JsonResponse
    {
        $this->game($game);
        PlayerGames::revoke($account, $game);

        return response()->json(['ok' => true]);
    }

    public function vouchers(string $game): JsonResponse
    {
        $this->game($game);

        $rows = GameVoucher::query()
            ->where('game', $game)
            ->with('redeemedBy')
            ->orderByDesc('id')
            ->limit(1000)
            ->get();

        return response()->json(['data' => $rows->map(fn (GameVoucher $v) => $this->voucher($v))->values()]);
    }

    public function createVouchers(Request $request, string $game): JsonResponse
    {
        $this->game($game);
        $data = $request->validate([
            'count' => ['required', 'integer', 'min:1', 'max:200'],
            'note'  => ['nullable', 'string', 'max:255'],
        ]);

        $created = collect(range(1, (int) $data['count']))->map(fn () => GameVoucher::query()->create([
            'code' => PlayerGames::newVoucherCode(),
            'game' => $game,
            'note' => $data['note'] ?? null,
        ]));

        return response()->json(['data' => $created->map(fn (GameVoucher $v) => $this->voucher($v))->values()], 201);
    }

    public function revokeVoucher(GameVoucher $voucher): JsonResponse
    {
        if (! $voucher->redeemed_at) {
            $voucher->forceFill(['revoked_at' => now()])->save();
        }

        return response()->json(['data' => $this->voucher($voucher)]);
    }

    // ------------------------------------------------------------------

    private function game(string $game): void
    {
        abort_unless(PlayerGames::game($game), 404, 'Onbekend spel.');
    }

    private function voucher(GameVoucher $v): array
    {
        return [
            'id'          => $v->id,
            'code'        => $v->code,
            'note'        => $v->note,
            'status'      => $v->status(),
            'created_at'  => $v->created_at?->toIso8601String(),
            'redeemed_at' => $v->redeemed_at?->toIso8601String(),
            'redeemed_by' => $v->redeemedBy ? PlayerGames::accountName($v->redeemedBy) : null,
        ];
    }
}

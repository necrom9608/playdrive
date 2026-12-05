<?php

namespace App\Domain\PlayerGames;

use App\Models\Account;
use App\Models\AccountGame;
use App\Models\GameInstall;
use App\Models\GameLinkCode;
use App\Models\GameVoucher;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Spellen van spelers (config/games.php): bezit, pc's die inloggen en koppelcodes.
 *
 * Koppelen (zoals een tv-app):
 *   1. het spel vraagt een code aan (start) en toont ze met een QR naar <APP_URL>/koppel/<code>
 *   2. de speler bevestigt in de member app (confirm) → er komt een GameInstall met een nieuw token
 *   3. het spel vraagt de code op (poll, met het geheim uit stap 1) en krijgt het token één keer
 * Daarna stuurt het spel (of zijn server) dat token mee als Bearer om te vragen wie er speelt en
 * of die het spel bezit.
 */
class PlayerGames
{
    /** Tekens voor codes: geen 0/O, 1/I/L — makkelijk over te typen van een tv-scherm. */
    public const ALPHABET = '23456789ABCDEFGHJKMNPQRSTUVWXYZ';

    public const LINK_MINUTES = 10;

    /** @return array{name: string, max_installs: int}|null */
    public static function game(string $slug): ?array
    {
        $game = config("games.$slug");

        return is_array($game) ? $game : null;
    }

    public static function maxInstalls(string $game): int
    {
        return (int) (self::game($game)['max_installs'] ?? 3);
    }

    public static function owns(Account|int $account, string $game): bool
    {
        $id = $account instanceof Account ? $account->id : $account;

        return AccountGame::query()
            ->where('account_id', $id)
            ->where('game', $game)
            ->whereNull('revoked_at')
            ->exists();
    }

    /** Spel toekennen (of een afgenomen spel teruggeven). */
    public static function grant(Account $account, string $game, string $source, ?string $ref = null, ?string $note = null): AccountGame
    {
        $row = AccountGame::query()->firstOrNew(['account_id' => $account->id, 'game' => $game]);
        $row->fill([
            'source'     => $source,
            'source_ref' => $ref,
            'note'       => $note ?? $row->note,
            'revoked_at' => null,
        ])->save();

        return $row;
    }

    public static function revoke(Account $account, string $game): void
    {
        AccountGame::query()
            ->where('account_id', $account->id)
            ->where('game', $game)
            ->update(['revoked_at' => now()]);
    }

    public static function randomCode(int $length): string
    {
        $out = '';
        for ($i = 0; $i < $length; $i++) {
            $out .= self::ALPHABET[random_int(0, strlen(self::ALPHABET) - 1)];
        }

        return $out;
    }

    /** "k7p-4qx " → "K7P4QX" */
    public static function normalizeCode(string $code): string
    {
        return strtoupper((string) preg_replace('/[^A-Za-z0-9]/', '', $code));
    }

    /** K7P4QX → K7P-4QX (zo staat ze op het scherm). */
    public static function displayCode(string $code): string
    {
        return strlen($code) === 6 ? substr($code, 0, 3) . '-' . substr($code, 3) : $code;
    }

    // ------------------------------------------------------------------
    // Koppelen
    // ------------------------------------------------------------------

    /** @return array{0: GameLinkCode, 1: string} de code en het geheim waarmee het spel ze opvraagt */
    public static function startLink(string $game, string $installId, string $name): array
    {
        // Oude codes opruimen (verlopen of al lang opgehaald)
        GameLinkCode::query()->where('expires_at', '<', now()->subDay())->delete();

        // Dezelfde pc die opnieuw begint: zijn vorige wachtende code vervalt
        GameLinkCode::query()
            ->where('game', $game)
            ->where('install_id', $installId)
            ->where('status', GameLinkCode::PENDING)
            ->update(['status' => GameLinkCode::CANCELLED]);

        $secret = Str::random(40);

        do {
            $code = self::randomCode(6);
        } while (GameLinkCode::query()->where('code', $code)->exists());

        $link = GameLinkCode::query()->create([
            'code'        => $code,
            'game'        => $game,
            'install_id'  => $installId,
            'name'        => $name,
            'secret_hash' => hash('sha256', $secret),
            'status'      => GameLinkCode::PENDING,
            'expires_at'  => now()->addMinutes(self::LINK_MINUTES),
        ]);

        return [$link, $secret];
    }

    /** Wachtende, niet-verlopen code, of null. */
    public static function pendingLink(string $code): ?GameLinkCode
    {
        $code = self::normalizeCode($code);
        if ($code === '') {
            return null;
        }

        return GameLinkCode::query()
            ->where('code', $code)
            ->where('status', GameLinkCode::PENDING)
            ->where('expires_at', '>', now())
            ->first();
    }

    /** @return \Illuminate\Support\Collection<int, GameInstall> */
    public static function installs(Account $account, string $game)
    {
        return GameInstall::query()
            ->where('account_id', $account->id)
            ->where('game', $game)
            ->orderByDesc('last_seen_at')
            ->orderByDesc('created_at')
            ->get();
    }

    /**
     * Bevestigen vanop de gsm. Null = te veel pc's (eerst één ontkoppelen).
     * Een pc die al met dit account gekoppeld is, krijgt gewoon een nieuw token.
     */
    public static function confirmLink(GameLinkCode $link, Account $account): ?GameInstall
    {
        return DB::transaction(function () use ($link, $account) {
            $existing = GameInstall::query()
                ->where('account_id', $account->id)
                ->where('game', $link->game)
                ->where('install_id', $link->install_id)
                ->first();

            if (! $existing && self::installs($account, $link->game)->count() >= self::maxInstalls($link->game)) {
                return null;
            }

            // Eén account per pc: een ander account op deze pc wordt afgemeld
            GameInstall::query()
                ->where('game', $link->game)
                ->where('install_id', $link->install_id)
                ->where('account_id', '!=', $account->id)
                ->delete();

            $token = Str::random(48);

            $install = $existing ?? new GameInstall([
                'account_id' => $account->id,
                'game'       => $link->game,
                'install_id' => $link->install_id,
            ]);
            $install->fill([
                'name'         => $link->name,
                'token_hash'   => hash('sha256', $token),
                'last_seen_at' => now(),
            ])->save();

            $claimed = GameLinkCode::query()
                ->whereKey($link->id)
                ->where('status', GameLinkCode::PENDING)
                ->update([
                    'status'          => GameLinkCode::CONFIRMED,
                    'account_id'      => $account->id,
                    'token_encrypted' => Crypt::encryptString($token),
                    'confirmed_at'    => now(),
                ]);

            abort_unless($claimed === 1, 409, 'Deze code werd net al gebruikt. Vraag een nieuwe code op het scherm.');

            return $install;
        });
    }

    public static function installForToken(string $game, ?string $token): ?GameInstall
    {
        if (! $token) {
            return null;
        }

        return GameInstall::query()
            ->where('game', $game)
            ->where('token_hash', hash('sha256', $token))
            ->first();
    }

    // ------------------------------------------------------------------
    // Vouchers
    // ------------------------------------------------------------------

    /** PD-XXXX-XXXX */
    public static function newVoucherCode(): string
    {
        do {
            $code = 'PD-' . self::randomCode(4) . '-' . self::randomCode(4);
        } while (GameVoucher::query()->where('code', $code)->exists());

        return $code;
    }

    /** "pd 7k3f qx9p" → "PD-7K3F-QX9P" */
    public static function normalizeVoucher(string $code): string
    {
        $c = self::normalizeCode($code);
        if (str_starts_with($c, 'PD')) {
            $c = substr($c, 2);
        }

        return strlen($c) === 8 ? 'PD-' . substr($c, 0, 4) . '-' . substr($c, 4) : $c;
    }

    public static function accountName(Account $account): string
    {
        return trim($account->first_name . ' ' . $account->last_name);
    }
}

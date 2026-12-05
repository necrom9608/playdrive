<?php

namespace Tests\Feature;

use App\Domain\PlayerGames\PlayerGames;
use App\Models\Account;
use App\Models\AccountGame;
use App\Models\GameVoucher;
use Illuminate\Support\Facades\Artisan;
use Tests\TestCase;

/**
 * Spellen van spelers (ORBLES): pc koppelen met een code, bezit, vouchers, admin.
 * Draait enkel de migraties die hiervoor nodig zijn (sqlite in het geheugen):
 *   php artisan test --filter=PlayerGamesTest
 */
class PlayerGamesTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        foreach ([
            'database/migrations/2026_04_17_100000_create_accounts_table.php',
            'database/migrations/2026_04_20_100000_add_email_verified_at_to_accounts_table.php',
            'database/migrations/2026_12_05_100000_create_player_games_tables.php',
            'vendor/laravel/sanctum/database/migrations',
        ] as $path) {
            Artisan::call('migrate', ['--path' => $path, '--force' => true]);
        }
    }

    private function account(string $email = 'speler@example.com'): Account
    {
        return Account::query()->create([
            'email' => $email, 'first_name' => 'Sam', 'last_name' => 'Speler', 'password' => 'geheim123',
        ]);
    }

    private function member(Account $account): array
    {
        return ['Authorization' => 'Bearer ' . $account->createToken('mobile')->plainTextToken];
    }

    private function startLink(string $install = 'install-abc-123'): array
    {
        return $this->postJson('/api/games/orbles/link', ['install' => $install, 'name' => 'GAME-INN-LOUNGE'])
            ->assertCreated()
            ->json();
    }

    public function test_full_link_flow_with_owned_game(): void
    {
        $account = $this->account();
        PlayerGames::grant($account, 'orbles', AccountGame::SOURCE_MANUAL);

        $start = $this->startLink();
        $this->assertMatchesRegularExpression('/^[2-9A-HJKMNP-Z]{6}$/', $start['code']);
        $this->assertStringEndsWith('/koppel/' . $start['code'], $start['url']);

        $this->postJson('/api/games/link/poll', ['code' => $start['code'], 'secret' => $start['secret']])
            ->assertOk()->assertJson(['status' => 'pending']);

        // Fout geheim: niets prijsgeven
        $this->postJson('/api/games/link/poll', ['code' => $start['code'], 'secret' => 'fout'])
            ->assertOk()->assertJson(['status' => 'expired']);

        $h = $this->member($account);
        $this->getJson('/member-api/v1/games/link/' . strtolower($start['display']), $h)
            ->assertOk()
            ->assertJsonPath('data.owned', true)
            ->assertJsonPath('data.device_name', 'GAME-INN-LOUNGE')
            ->assertJsonPath('data.installs_max', 3);

        $this->postJson('/member-api/v1/games/link/' . $start['code'] . '/confirm', [], $h)
            ->assertOk()->assertJsonPath('data.owned', true);

        $poll = $this->postJson('/api/games/link/poll', ['code' => $start['code'], 'secret' => $start['secret']])
            ->assertOk()
            ->assertJson(['status' => 'confirmed', 'owned' => true])
            ->assertJsonPath('account.name', 'Sam Speler')
            ->json();

        // Token maar één keer
        $this->postJson('/api/games/link/poll', ['code' => $start['code'], 'secret' => $start['secret']])
            ->assertOk()->assertJson(['status' => 'expired']);

        $this->getJson('/api/games/orbles/me', ['Authorization' => 'Bearer ' . $poll['token']])
            ->assertOk()
            ->assertJson(['owned' => true, 'installs_max' => 3])
            ->assertJsonPath('account.first_name', 'Sam');

        $this->getJson('/api/games/orbles/me', ['Authorization' => 'Bearer nep'])->assertStatus(401);

        $games = $this->getJson('/member-api/v1/games', $h)->assertOk()->json('data');
        $this->assertCount(1, $games);
        $this->assertSame('GAME-INN-LOUNGE', $games[0]['installs'][0]['name']);

        // Afmelden vanop de pc
        $this->postJson('/api/games/orbles/logout', [], ['Authorization' => 'Bearer ' . $poll['token']])->assertOk();
        $this->getJson('/api/games/orbles/me', ['Authorization' => 'Bearer ' . $poll['token']])->assertStatus(401);
    }

    public function test_link_without_game_stays_demo(): void
    {
        $account = $this->account();
        $start = $this->startLink();
        $h = $this->member($account);

        $this->getJson('/member-api/v1/games/link/' . $start['code'], $h)->assertJsonPath('data.owned', false);
        $this->postJson('/member-api/v1/games/link/' . $start['code'] . '/confirm', [], $h)->assertOk()->assertJsonPath('data.owned', false);

        $token = $this->postJson('/api/games/link/poll', ['code' => $start['code'], 'secret' => $start['secret']])->json('token');
        $this->getJson('/api/games/orbles/me', ['Authorization' => 'Bearer ' . $token])->assertJson(['owned' => false]);

        // Spel gekregen: zelfde token, nu volledig
        PlayerGames::grant($account, 'orbles', AccountGame::SOURCE_MANUAL);
        $this->getJson('/api/games/orbles/me', ['Authorization' => 'Bearer ' . $token])->assertJson(['owned' => true]);
    }

    public function test_max_three_pcs_then_unlink_one(): void
    {
        $account = $this->account();
        $h = $this->member($account);

        foreach (['pc-aaaaaaaa1', 'pc-aaaaaaaa2', 'pc-aaaaaaaa3'] as $pc) {
            $s = $this->startLink($pc);
            $this->postJson('/member-api/v1/games/link/' . $s['code'] . '/confirm', [], $h)->assertOk();
        }

        $s = $this->startLink('pc-aaaaaaaa4');
        $res = $this->postJson('/member-api/v1/games/link/' . $s['code'] . '/confirm', [], $h)->assertStatus(409);
        $this->assertCount(3, $res->json('installs'));

        // Dezelfde pc opnieuw koppelen telt niet als extra
        $again = $this->startLink('pc-aaaaaaaa2');
        $this->postJson('/member-api/v1/games/link/' . $again['code'] . '/confirm', [], $h)->assertOk();

        $this->deleteJson('/member-api/v1/games/installs/' . $res->json('installs.0.id'), [], $h)->assertOk();
        $this->postJson('/member-api/v1/games/link/' . $s['code'] . '/confirm', [], $h)->assertOk();
    }

    public function test_one_account_per_pc(): void
    {
        $a = $this->account('a@example.com');
        $b = $this->account('b@example.com');

        $s1 = $this->startLink('gedeelde-pc-1');
        $this->postJson('/member-api/v1/games/link/' . $s1['code'] . '/confirm', [], $this->member($a))->assertOk();
        $t1 = $this->postJson('/api/games/link/poll', ['code' => $s1['code'], 'secret' => $s1['secret']])->json('token');

        $s2 = $this->startLink('gedeelde-pc-1');
        $this->postJson('/member-api/v1/games/link/' . $s2['code'] . '/confirm', [], $this->member($b))->assertOk();

        $this->getJson('/api/games/orbles/me', ['Authorization' => 'Bearer ' . $t1])->assertStatus(401);
    }

    public function test_expired_and_cancelled_codes(): void
    {
        $account = $this->account();
        $h = $this->member($account);

        $s = $this->startLink();
        $this->postJson('/member-api/v1/games/link/' . $s['code'] . '/cancel', [], $h)->assertOk();
        $this->postJson('/api/games/link/poll', ['code' => $s['code'], 'secret' => $s['secret']])->assertJson(['status' => 'cancelled']);
        $this->getJson('/member-api/v1/games/link/' . $s['code'], $h)->assertNotFound();

        $s = $this->startLink();
        $this->travel(11)->minutes();
        $this->postJson('/api/games/link/poll', ['code' => $s['code'], 'secret' => $s['secret']])->assertJson(['status' => 'expired']);
        $this->postJson('/member-api/v1/games/link/' . $s['code'] . '/confirm', [], $h)->assertNotFound();
    }

    public function test_vouchers(): void
    {
        $account = $this->account();
        $other = $this->account('ander@example.com');
        $voucher = GameVoucher::query()->create(['code' => PlayerGames::newVoucherCode(), 'game' => 'orbles']);

        $this->postJson('/member-api/v1/games/vouchers/redeem', ['code' => 'PD-NIET-BEST'], $this->member($account))->assertStatus(422);

        $typed = strtolower(str_replace('-', ' ', $voucher->code));
        $this->postJson('/member-api/v1/games/vouchers/redeem', ['code' => $typed], $this->member($account))
            ->assertOk()->assertJsonPath('data.game', 'orbles');
        $this->assertTrue(PlayerGames::owns($account, 'orbles'));

        $this->postJson('/member-api/v1/games/vouchers/redeem', ['code' => $voucher->code], $this->member($other))->assertStatus(422);
        $this->assertFalse(PlayerGames::owns($other, 'orbles'));

        // Al in bezit: tweede voucher wordt niet opgebruikt
        $second = GameVoucher::query()->create(['code' => PlayerGames::newVoucherCode(), 'game' => 'orbles']);
        $this->postJson('/member-api/v1/games/vouchers/redeem', ['code' => $second->code], $this->member($account))->assertStatus(422);
        $this->assertNull($second->fresh()->redeemed_at);
    }

    public function test_admin_grant_revoke_and_vouchers(): void
    {
        $account = $this->account();
        $admin = ['playdrive_admin_auth' => true];

        $this->withSession($admin)->postJson('/admin/api/player-games/orbles/owners', ['email' => 'niemand@example.com'])->assertNotFound();
        $this->withSession($admin)->postJson('/admin/api/player-games/orbles/owners', ['email' => 'SPELER@example.com', 'note' => 'tester'])->assertCreated();
        $this->assertTrue(PlayerGames::owns($account, 'orbles'));

        $this->withSession($admin)->getJson('/admin/api/player-games/orbles/owners?q=sam')->assertOk()->assertJsonPath('data.0.email', 'speler@example.com');
        $this->withSession($admin)->getJson('/admin/api/player-games')->assertOk()->assertJsonPath('data.0.owners', 1);

        $this->withSession($admin)->deleteJson('/admin/api/player-games/orbles/owners/' . $account->id)->assertOk();
        $this->assertFalse(PlayerGames::owns($account, 'orbles'));

        $codes = $this->withSession($admin)->postJson('/admin/api/player-games/orbles/vouchers', ['count' => 3, 'note' => 'goodiebags'])
            ->assertCreated()->json('data');
        $this->assertCount(3, $codes);
        $this->assertMatchesRegularExpression('/^PD-[2-9A-HJKMNP-Z]{4}-[2-9A-HJKMNP-Z]{4}$/', $codes[0]['code']);

        $this->withSession($admin)->postJson('/admin/api/player-games/vouchers/' . $codes[0]['id'] . '/revoke')->assertJsonPath('data.status', 'revoked');
        $this->postJson('/member-api/v1/games/vouchers/redeem', ['code' => $codes[0]['code']], $this->member($account))->assertStatus(422);

        $this->flushSession();
        $this->getJson('/admin/api/player-games')->assertStatus(401);
    }

    public function test_koppel_redirect_and_unknown_game(): void
    {
        $this->get('/koppel/k7p4qx')->assertRedirect('/member#/koppel/K7P4QX');
        $this->postJson('/api/games/bestaatniet/link', ['install' => 'install-abc-123'])->assertNotFound();
    }
}

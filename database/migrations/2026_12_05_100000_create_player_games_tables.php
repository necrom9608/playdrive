<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Spellen van spelers (ORBLES, ...) — zie config/games.php.
 *
 * - account_games:   welk account welk spel bezit (manueel, via voucher of aankoop)
 * - game_vouchers:   inwisselbare codes voor een spel (bv. in de goodiebag)
 * - game_installs:   pc's die met een account zijn ingelogd in een spel (token per pc)
 * - game_link_codes: koppelcode die het spel op het scherm toont tot iemand ze op de gsm bevestigt
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('account_games')) {
            Schema::create('account_games', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('account_id');
                $table->string('game', 32);
                $table->string('source', 16);               // manual | voucher | purchase
                $table->string('source_ref', 64)->nullable(); // vouchercode, bestelnummer, ...
                $table->string('note')->nullable();
                $table->timestamp('revoked_at')->nullable();
                $table->timestamps();

                $table->unique(['account_id', 'game']);
                $table->index('game');
            });
        }

        if (! Schema::hasTable('game_vouchers')) {
            Schema::create('game_vouchers', function (Blueprint $table) {
                $table->id();
                $table->string('code', 20)->unique();
                $table->string('game', 32)->index();
                $table->string('note')->nullable();
                $table->unsignedBigInteger('redeemed_by_account_id')->nullable()->index();
                $table->timestamp('redeemed_at')->nullable();
                $table->timestamp('revoked_at')->nullable();
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('game_installs')) {
            Schema::create('game_installs', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('account_id');
                $table->string('game', 32);
                $table->string('install_id', 64);
                $table->string('name', 80);
                $table->char('token_hash', 64)->unique();
                $table->timestamp('last_seen_at')->nullable();
                $table->timestamps();

                $table->index(['account_id', 'game']);
                $table->index(['game', 'install_id']);
            });
        }

        if (! Schema::hasTable('game_link_codes')) {
            Schema::create('game_link_codes', function (Blueprint $table) {
                $table->id();
                $table->string('code', 8)->unique();
                $table->string('game', 32);
                $table->string('install_id', 64);
                $table->string('name', 80);
                $table->char('secret_hash', 64);
                $table->string('status', 12)->default('pending'); // pending | confirmed | delivered | cancelled
                $table->unsignedBigInteger('account_id')->nullable();
                $table->text('token_encrypted')->nullable();       // één keer opgehaald door het spel, dan gewist
                $table->timestamp('expires_at');
                $table->timestamp('confirmed_at')->nullable();
                $table->timestamps();

                $table->index('expires_at');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('game_link_codes');
        Schema::dropIfExists('game_installs');
        Schema::dropIfExists('game_vouchers');
        Schema::dropIfExists('account_games');
    }
};

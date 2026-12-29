<?php

namespace Tests\Feature;

use App\Models\Account;
use App\Models\TenantMembership;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Testing\TestResponse;
use Tests\Support\CreatesOrderTables;
use Tests\TestCase;

/**
 * Frontdesk → Leden → "Membership bewerken": naam van een lid aanpassen.
 *   php artisan test --filter=MemberNameTest
 */
class MemberNameTest extends TestCase
{
    use CreatesOrderTables;

    protected function setUp(): void
    {
        parent::setUp();
        $this->createOrderTables();   // controleert ook dat dit de testdatabase in het geheugen is

        Schema::table('registrations', function (Blueprint $table) {
            $table->dateTime('checked_in_at')->nullable();
            $table->dateTime('checked_out_at')->nullable();
            $table->integer('played_minutes')->nullable();
            $table->unsignedBigInteger('account_id')->nullable();
            $table->boolean('is_member')->default(false);
            $table->string('minute')->nullable();   // SQLite leest MINUTE in TIMESTAMPDIFF als kolom
        });
        DB::connection()->getPdo()->sqliteCreateFunction('TIMESTAMPDIFF', fn () => 0, 3);
        DB::connection()->getPdo()->sqliteCreateFunction('NOW', fn () => date('Y-m-d H:i:s'), 0);

        // Deze tabellen hebben geen (volledige) migratie.
        Schema::create('badge_templates', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('tenant_id');
            $table->string('name');
            $table->string('template_type');
            $table->string('description')->nullable();
            $table->boolean('is_default')->default(false);
            $table->timestamps();
        });
        Schema::create('physical_cards', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('tenant_id');
            $table->string('card_type');
            $table->unsignedBigInteger('badge_template_id')->nullable();
            $table->string('holder_type')->nullable();
            $table->unsignedBigInteger('holder_id')->nullable();
            $table->string('label')->nullable();
            $table->string('rfid_uid')->nullable();
            $table->string('status');
            $table->dateTime('issued_at')->nullable();
            $table->unsignedBigInteger('created_by')->nullable();
            $table->unsignedBigInteger('updated_by')->nullable();
            $table->timestamps();
        });

        foreach ([
            '2026_04_17_100000_create_accounts_table',
            '2026_04_17_100001_create_tenant_memberships_table',
            '2026_10_25_200000_create_registration_subscribers_table',
            '2026_10_26_100000_add_family_memberships',
        ] as $migration) {
            Artisan::call('migrate', ['--path' => "database/migrations/{$migration}.php", '--force' => true]);
        }
    }

    private function member(int $tenantId = 1): TenantMembership
    {
        $account = Account::create(['email' => "lid{$tenantId}@example.test", 'first_name' => 'Jan', 'last_name' => 'Jansens']);

        return TenantMembership::create([
            'account_id' => $account->id, 'tenant_id' => $tenantId, 'membership_type' => 'adult', 'is_active' => true,
            'membership_starts_at' => '2026-12-01', 'membership_ends_at' => '2027-12-01',
        ]);
    }

    private function save(TenantMembership $member, array $data): TestResponse
    {
        return $this->withSession(['frontdesk_auth' => ['user_id' => 1, 'tenant_id' => 1]])
            ->putJson("/api/frontdesk/members/{$member->id}", $data);
    }

    public function test_naam_wijzigen_past_het_lid_en_het_kaartlabel_aan(): void
    {
        $member = $this->member();

        // zelfde velden als het venster "Membership bewerken" verstuurt
        $this->save($member, [
            'first_name' => '  Janne ', 'last_name' => ' Janssens  ', 'membership_type' => 'adult', 'is_active' => true,
            'membership_starts_at' => '2026-12-01', 'membership_ends_at' => '2027-12-01', 'rfid_uid' => '', 'badge_template_id' => null,
        ])->assertOk()->assertJsonPath('data.full_name', 'Janne Janssens');

        $account = $member->account()->first();
        $this->assertSame(['Janne', 'Janssens', 'lid1@example.test'], [$account->first_name, $account->last_name, $account->email]);
        $this->assertSame(["LID #{$member->id} - Janne Janssens"], DB::table('physical_cards')->pluck('label')->all());
        $this->assertSame('2027-12-01', $member->fresh()->membership_ends_at->toDateString());
    }

    public function test_lege_naam_wordt_geweigerd(): void
    {
        $member = $this->member();

        $this->save($member, ['first_name' => '   ', 'last_name' => 'Janssens'])->assertStatus(422)->assertJsonValidationErrors('first_name');
        $this->save($member, ['first_name' => 'Janne', 'last_name' => ''])->assertStatus(422)->assertJsonValidationErrors('last_name');
        $this->assertSame('Jan Jansens', $member->account()->first()->full_name);
    }

    public function test_opslaan_zonder_naam_laat_de_naam_staan(): void
    {
        $member = $this->member();

        $this->save($member, ['membership_type' => 'family'])->assertOk();   // knop "Omzetten naar gezin"
        $this->assertSame('Jan Jansens', $member->account()->first()->full_name);
    }

    public function test_lid_van_een_andere_zaak_wordt_geweigerd(): void
    {
        $member = $this->member(2);

        $this->save($member, ['first_name' => 'Janne', 'last_name' => 'Janssens'])->assertNotFound();
        $this->assertSame('Jan Jansens', $member->account()->first()->full_name);
    }
}

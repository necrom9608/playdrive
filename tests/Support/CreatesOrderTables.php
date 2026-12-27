<?php

namespace Tests\Support;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** De oorspronkelijke tabellen hebben geen migratie; dit is het minimum voor orders en rapportering. */
trait CreatesOrderTables
{
    protected function createOrderTables(): void
    {
        // Nooit tegen een echte database draaien.
        $this->assertSame(':memory:', DB::connection()->getDatabaseName());

        Schema::create('tenants', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });
        Schema::create('users', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('tenant_id');
            $table->string('name');
            $table->boolean('is_active')->default(true);
            $table->boolean('is_admin')->default(true);
            $table->timestamps();
        });
        Schema::create('product_categories', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('tenant_id');
            $table->string('name');
            $table->timestamps();
        });
        Schema::create('products', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('tenant_id');
            $table->unsignedBigInteger('product_category_id')->nullable();
            $table->string('name');
            $table->timestamps();
        });
        Schema::create('orders', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('tenant_id');
            $table->unsignedBigInteger('registration_id')->nullable();
            $table->string('status');
            $table->string('source')->nullable();
            $table->decimal('subtotal_excl_vat', 10, 2)->default(0);
            $table->decimal('total_vat', 10, 2)->default(0);
            $table->decimal('total_incl_vat', 10, 2)->default(0);
            $table->decimal('manual_discount_amount', 10, 2)->default(0);
            $table->string('payment_method')->nullable();
            $table->boolean('invoice_requested')->default(false);
            $table->timestamp('paid_at')->nullable();
            $table->timestamp('cancelled_at')->nullable();
            $table->timestamp('refunded_at')->nullable();
            $table->decimal('refund_amount', 10, 2)->nullable();
            $table->string('refund_method')->nullable();
            $table->text('refund_reason')->nullable();
            $table->text('notes')->nullable();
            $table->timestamps();
        });
        Schema::create('order_items', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('order_id');
            $table->unsignedBigInteger('product_id')->nullable();
            $table->string('name');
            $table->integer('quantity')->default(1);
            $table->decimal('unit_price_excl_vat', 10, 2)->default(0);
            $table->decimal('unit_price_incl_vat', 10, 2)->default(0);
            $table->decimal('vat_rate', 5, 2)->default(0);
            $table->decimal('line_subtotal_excl_vat', 10, 2)->default(0);
            $table->decimal('line_vat', 10, 2)->default(0);
            $table->decimal('line_total_incl_vat', 10, 2)->default(0);
            $table->unsignedInteger('sort_order')->default(0);
            $table->timestamps();
        });
        Schema::create('registrations', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('tenant_id');
            $table->date('event_date');
            $table->string('email')->nullable();
            $table->string('status');
            $table->unsignedBigInteger('event_type_id')->nullable();
            $table->unsignedBigInteger('catering_option_id')->nullable();
            $table->integer('participants_children')->default(0);
            $table->integer('participants_adults')->default(0);
            $table->integer('participants_supervisors')->default(0);
            $table->json('stats')->nullable();
            $table->timestamps();
        });

        foreach ([1, 2] as $id) {
            DB::table('tenants')->insert(['id' => $id, 'name' => "Zaak {$id}"]);
            DB::table('users')->insert(['id' => $id, 'tenant_id' => $id, 'name' => "Admin {$id}"]);
        }
    }

    protected function addLoyverseColumns(): void
    {
        Artisan::call('migrate', ['--path' => 'database/migrations/2026_12_27_100000_add_loyverse_columns_to_orders_tables.php', '--force' => true]);
    }

    protected function order(string $paidAt, float $total, array $attributes = [], array $items = []): int
    {
        $id = DB::table('orders')->insertGetId($attributes + [
            'tenant_id' => 1, 'status' => 'paid', 'source' => 'walk_in', 'payment_method' => 'cash',
            'total_incl_vat' => $total, 'paid_at' => $paidAt,
        ]);

        foreach ($items ?: [['name' => 'Cola', 'quantity' => 2]] as $item) {
            DB::table('order_items')->insert($item + ['order_id' => $id, 'line_total_incl_vat' => $total]);
        }

        return $id;
    }
}

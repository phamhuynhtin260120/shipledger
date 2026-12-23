<?php

use App\Tenancy\ShopTable;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('shipments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('shop_id')->constrained()->cascadeOnDelete();
            $table->foreignId('order_id')->index()->constrained()->cascadeOnDelete();
            $table->foreignId('carrier_account_id')->constrained()->cascadeOnDelete();
            $table->string('carrier_order_code', 50);

            // Hàng đi tới đâu?
            $table->string('status', 20)->default('waiting_pickup');
            $table->string('carrier_status', 50)->nullable();
            $table->timestampTz('status_at')->nullable();
            $table->timestampTz('posted_at')->nullable();
            $table->timestampTz('delivered_at')->nullable();
            $table->timestampTz('returned_at')->nullable();

            // Tiền COD đâu? expected_cod là lúc tạo đơn, cod_due là số phải thu hiện tại.
            $table->bigInteger('expected_cod')->nullable();
            $table->bigInteger('cod_due')->default(0);
            $table->bigInteger('actual_cod')->nullable();
            $table->string('cod_status', 20)->default('none');
            $table->timestampTz('cod_at')->nullable();
            $table->timestampTz('cod_transferred_at')->nullable();

            // Phí ship. NULL nghĩa là chưa biết, khác với 0 đồng.
            $table->bigInteger('expected_fee')->nullable();
            $table->bigInteger('actual_fee')->nullable();
            $table->timestampTz('fee_at')->nullable();

            $table->unsignedInteger('expected_weight')->nullable();
            $table->unsignedInteger('actual_weight')->nullable();
            $table->timestampTz('weight_at')->nullable();

            // Hàng hoàn đâu?
            $table->string('return_status', 20)->default('none');
            $table->timestampsTz();

            $table->unique(['carrier_account_id', 'carrier_order_code']);
            $table->index(['shop_id', 'status', 'delivered_at']);
        });

        Schema::create('shipment_events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('shop_id')->constrained()->cascadeOnDelete();
            $table->foreignId('shipment_id')->constrained()->cascadeOnDelete();
            $table->foreignId('actor_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('type', 30);
            $table->string('old_value')->nullable();
            $table->string('new_value')->nullable();
            $table->string('source', 20);
            $table->string('note')->nullable();
            $table->timestampTz('occurred_at');
            $table->timestampTz('created_at')->useCurrent();

            $table->index(['shipment_id', 'occurred_at']);
        });

        Schema::create('webhook_inbox', function (Blueprint $table) {
            $table->id();
            $table->foreignId('shop_id')->constrained()->cascadeOnDelete();
            $table->foreignId('carrier_account_id')->constrained()->cascadeOnDelete();
            $table->string('dedupe_key', 200);
            $table->jsonb('payload');
            $table->unsignedSmallInteger('attempts')->default(0);
            $table->string('error')->nullable();
            $table->timestampTz('processed_at')->nullable();
            $table->timestampTz('created_at')->useCurrent();

            $table->unique(['carrier_account_id', 'dedupe_key']);
        });

        DB::unprepared("
            ALTER TABLE shipments
                ADD CONSTRAINT shipments_status_check CHECK (status IN (
                    'waiting_pickup', 'in_transit', 'delivering', 'delivery_failed', 'delivered',
                    'returning', 'returned', 'cancelled', 'incident')),
                ADD CONSTRAINT shipments_cod_status_check CHECK (cod_status IN (
                    'none', 'pending', 'collected', 'transferred', 'reconciled')),
                ADD CONSTRAINT shipments_return_status_check CHECK (return_status IN (
                    'none', 'awaiting', 'intact', 'damaged', 'missing')),
                ADD CONSTRAINT shipments_money_check CHECK (
                    expected_cod >= 0 AND cod_due >= 0 AND actual_cod >= 0
                    AND expected_fee >= 0 AND actual_fee >= 0);

            CREATE OR REPLACE FUNCTION keep_expected_values() RETURNS trigger LANGUAGE plpgsql AS \$\$
            BEGIN
                IF (OLD.expected_cod IS NOT NULL AND NEW.expected_cod IS DISTINCT FROM OLD.expected_cod)
                    OR (OLD.expected_fee IS NOT NULL AND NEW.expected_fee IS DISTINCT FROM OLD.expected_fee)
                    OR (OLD.expected_weight IS NOT NULL AND NEW.expected_weight IS DISTINCT FROM OLD.expected_weight)
                THEN
                    RAISE EXCEPTION 'expected values can only be written once';
                END IF;

                RETURN NEW;
            END
            \$\$;

            CREATE TRIGGER keep_expected_values BEFORE UPDATE ON shipments
                FOR EACH ROW EXECUTE FUNCTION keep_expected_values();
        ");

        foreach (['shipments', 'shipment_events', 'webhook_inbox'] as $table) {
            ShopTable::protect($table);
        }

        ShopTable::appendOnly('shipment_events');
    }

    public function down(): void
    {
        Schema::dropIfExists('webhook_inbox');
        Schema::dropIfExists('shipment_events');
        Schema::dropIfExists('shipments');
        DB::unprepared('DROP FUNCTION IF EXISTS keep_expected_values()');
    }
};

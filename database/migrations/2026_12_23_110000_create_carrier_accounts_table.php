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
        Schema::create('carrier_accounts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('shop_id')->constrained()->cascadeOnDelete();
            $table->string('carrier', 20)->default('ghn');
            $table->string('environment', 20)->default('staging');
            $table->string('carrier_shop_id', 50);
            $table->text('token');
            $table->string('webhook_key_hash', 64)->unique();
            $table->string('webhook_secret_hash', 64);
            $table->bigInteger('default_goods_cost')->nullable();
            $table->timestampTz('token_rejected_at')->nullable();
            $table->timestampsTz();

            $table->unique(['shop_id', 'carrier']);
        });

        DB::unprepared("
            ALTER TABLE carrier_accounts
                ADD CONSTRAINT carrier_accounts_carrier_check CHECK (carrier IN ('ghn')),
                ADD CONSTRAINT carrier_accounts_environment_check CHECK (environment IN ('staging', 'production')),
                ADD CONSTRAINT carrier_accounts_money_check CHECK (default_goods_cost >= 0);
        ");

        ShopTable::protect('carrier_accounts');

        // Webhook tới khi ta chưa biết là shop nào. Ai có đúng khóa thì đọc được đúng một dòng.
        DB::unprepared("
            CREATE POLICY webhook_lookup ON carrier_accounts FOR SELECT
                USING (webhook_key_hash = current_setting('app.webhook_key_hash', true));
        ");
    }

    public function down(): void
    {
        Schema::dropIfExists('carrier_accounts');
    }
};

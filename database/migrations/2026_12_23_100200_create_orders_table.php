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
        Schema::create('orders', function (Blueprint $table) {
            $table->id();
            $table->foreignId('shop_id')->constrained()->cascadeOnDelete();
            $table->string('code', 100);
            $table->string('buyer_name')->nullable();
            $table->string('buyer_phone', 30)->nullable();
            $table->bigInteger('goods_cost')->nullable();
            $table->timestampsTz();

            $table->unique(['shop_id', 'code']);
            $table->index(['shop_id', 'buyer_phone']);
        });

        DB::statement('ALTER TABLE orders ADD CONSTRAINT orders_money_check CHECK (goods_cost >= 0)');

        ShopTable::protect('orders');
    }

    public function down(): void
    {
        Schema::dropIfExists('orders');
    }
};

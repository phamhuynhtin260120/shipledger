<?php

use App\Tenancy\ShopTable;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Mỗi dòng là một lần shop nhờ hãng tạo đơn. Lưu trước khi gọi hãng, để mất mạng vẫn biết đã gửi gì. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('shipment_requests', function (Blueprint $table) {
            $table->id();
            $table->foreignId('shop_id')->constrained()->cascadeOnDelete();
            $table->foreignId('carrier_account_id')->constrained()->cascadeOnDelete();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('shipment_id')->nullable()->constrained()->nullOnDelete();
            $table->string('code', 50);

            // Kết nối lúc gửi. Shop đổi môi trường giữa chừng thì không được gửi lại sang nơi khác.
            $table->string('environment', 20);
            $table->string('carrier_shop_id', 50);

            $table->jsonb('payload');
            $table->string('status', 20)->default('sending');
            $table->string('error')->nullable();
            $table->timestampTz('sent_at');
            $table->timestampsTz();

            $table->unique(['shop_id', 'code']);
            $table->index(['shop_id', 'status']);
        });

        DB::statement("
            ALTER TABLE shipment_requests
                ADD CONSTRAINT shipment_requests_status_check CHECK (
                    status IN ('sending', 'unknown', 'rejected', 'created'))
        ");

        ShopTable::protect('shipment_requests');
    }

    public function down(): void
    {
        Schema::dropIfExists('shipment_requests');
    }
};

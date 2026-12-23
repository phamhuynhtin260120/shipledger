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
        Schema::create('payouts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('shop_id')->constrained()->cascadeOnDelete();
            $table->foreignId('uploaded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('file_name');
            $table->string('file_hash', 64);
            $table->date('paid_on');
            $table->bigInteger('total_cod');
            $table->bigInteger('total_fee');
            $table->bigInteger('transfer_fee')->default(0);
            // NULL: chưa ai nhập số tiền ngân hàng nhận được.
            $table->bigInteger('bank_received_amount')->nullable();
            $table->string('status', 20)->default('waiting_bank');
            $table->timestampsTz();

            $table->unique(['shop_id', 'file_hash']);
        });

        Schema::create('payout_lines', function (Blueprint $table) {
            $table->id();
            $table->foreignId('shop_id')->constrained()->cascadeOnDelete();
            $table->foreignId('payout_id')->constrained()->cascadeOnDelete();
            // NULL: file có mã này nhưng ShipLedger chưa có đơn.
            $table->foreignId('shipment_id')->nullable()->index()->constrained()->nullOnDelete();
            $table->string('carrier_order_code', 50);
            $table->bigInteger('cod_amount');
            $table->bigInteger('fee_amount');

            $table->unique(['payout_id', 'carrier_order_code']);
        });

        // Vụ việc giờ có thể thuộc về một vận đơn hoặc một đợt tiền về, nhưng luôn đúng một thứ.
        Schema::table('cases', function (Blueprint $table) {
            $table->foreignId('payout_id')->nullable()->constrained()->cascadeOnDelete();
            $table->unique(['payout_id', 'rule', 'fingerprint']);
        });

        DB::unprepared("
            ALTER TABLE cases ALTER COLUMN shipment_id DROP NOT NULL;
            ALTER TABLE cases ADD CONSTRAINT cases_one_subject_check
                CHECK (num_nonnulls(shipment_id, payout_id) = 1);

            ALTER TABLE payouts
                ADD CONSTRAINT payouts_status_check CHECK (status IN ('waiting_bank', 'matched', 'mismatched')),
                ADD CONSTRAINT payouts_money_check CHECK (
                    total_cod >= 0 AND total_fee >= 0 AND transfer_fee >= 0 AND bank_received_amount >= 0);

            ALTER TABLE payout_lines
                ADD CONSTRAINT payout_lines_money_check CHECK (cod_amount >= 0 AND fee_amount >= 0);
        ");

        ShopTable::protect('payouts');
        ShopTable::protect('payout_lines');
    }

    public function down(): void
    {
        DB::unprepared('
            DELETE FROM cases WHERE payout_id IS NOT NULL;
            ALTER TABLE cases DROP CONSTRAINT cases_one_subject_check;
            ALTER TABLE cases ALTER COLUMN shipment_id SET NOT NULL;
        ');
        Schema::table('cases', fn (Blueprint $table) => $table->dropColumn('payout_id'));
        Schema::dropIfExists('payout_lines');
        Schema::dropIfExists('payouts');
    }
};

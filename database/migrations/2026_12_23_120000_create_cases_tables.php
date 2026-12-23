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
        Schema::create('return_receipts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('shop_id')->constrained()->cascadeOnDelete();
            $table->foreignId('shipment_id')->index()->constrained()->cascadeOnDelete();
            $table->foreignId('received_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('condition', 20);
            $table->string('note', 500)->nullable();
            $table->timestampTz('created_at')->useCurrent();
        });

        Schema::create('cases', function (Blueprint $table) {
            $table->id();
            $table->foreignId('shop_id')->constrained()->cascadeOnDelete();
            $table->foreignId('shipment_id')->constrained()->cascadeOnDelete();
            $table->foreignId('assignee_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('closed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('rule', 5);
            $table->string('fingerprint', 100);
            $table->string('status', 30)->default('open');
            $table->boolean('auto_resolved')->default(false);
            $table->bigInteger('amount_at_risk');
            $table->bigInteger('recovered_amount')->nullable();
            $table->bigInteger('lost_amount')->nullable();
            $table->unsignedInteger('version')->default(1);
            $table->timestampTz('due_at')->nullable();
            $table->timestampTz('closed_at')->nullable();
            $table->timestampsTz();

            $table->unique(['shipment_id', 'rule', 'fingerprint']);
            $table->index(['shop_id', 'status', 'amount_at_risk']);
        });

        Schema::create('case_events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('shop_id')->constrained()->cascadeOnDelete();
            $table->foreignId('case_id')->index()->constrained('cases')->cascadeOnDelete();
            $table->foreignId('actor_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('action', 30);
            $table->string('note', 1000)->nullable();
            $table->timestampTz('created_at')->useCurrent();
        });

        DB::unprepared("
            ALTER TABLE return_receipts
                ADD CONSTRAINT return_receipts_condition_check CHECK (condition IN ('intact', 'damaged', 'missing'));

            ALTER TABLE cases
                ADD CONSTRAINT cases_status_check CHECK (status IN (
                    'open', 'in_progress', 'waiting_carrier', 'pending_confirmation', 'closed', 'dismissed')),
                ADD CONSTRAINT cases_money_check CHECK (
                    amount_at_risk >= 0 AND recovered_amount >= 0 AND lost_amount >= 0),
                -- Đã đóng thì phải ghi đủ: cứu được bao nhiêu, mất bao nhiêu.
                ADD CONSTRAINT cases_result_check CHECK (
                    status <> 'closed'
                    OR (recovered_amount IS NOT NULL AND lost_amount IS NOT NULL AND closed_at IS NOT NULL));
        ");

        foreach (['return_receipts', 'cases', 'case_events'] as $table) {
            ShopTable::protect($table);
        }

        ShopTable::appendOnly('return_receipts');
        ShopTable::appendOnly('case_events');
    }

    public function down(): void
    {
        Schema::dropIfExists('case_events');
        Schema::dropIfExists('cases');
        Schema::dropIfExists('return_receipts');
    }
};

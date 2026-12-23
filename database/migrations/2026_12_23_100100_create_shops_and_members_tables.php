<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('shops', function (Blueprint $table) {
            $table->id();
            $table->string('name', 120);
            $table->string('timezone', 64)->default('Asia/Ho_Chi_Minh');
            $table->jsonb('rule_settings')->default('{}');
            $table->timestampsTz();
        });

        Schema::create('shop_members', function (Blueprint $table) {
            $table->id();
            $table->foreignId('shop_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('role', 20);
            $table->timestampsTz();

            $table->unique(['user_id', 'shop_id']);
            $table->index('shop_id');
        });

        DB::statement("ALTER TABLE shop_members ADD CONSTRAINT shop_members_role_check CHECK (role IN ('owner', 'staff', 'warehouse'))");
    }

    public function down(): void
    {
        Schema::dropIfExists('shop_members');
        Schema::dropIfExists('shops');
    }
};

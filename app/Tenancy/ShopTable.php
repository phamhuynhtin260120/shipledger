<?php

namespace App\Tenancy;

use Illuminate\Support\Facades\DB;

/** Dùng trong migration để bật Row-Level Security cho bảng có cột shop_id. */
class ShopTable
{
    public static function protect(string $table): void
    {
        DB::unprepared("
            ALTER TABLE {$table} ENABLE ROW LEVEL SECURITY;

            CREATE POLICY shop_isolation ON {$table}
                USING (shop_id = NULLIF(current_setting('app.shop_id', true), '')::bigint)
                WITH CHECK (shop_id = NULLIF(current_setting('app.shop_id', true), '')::bigint);
        ");
    }

    /** Lịch sử chỉ được thêm: rút quyền sửa và xóa của tài khoản ứng dụng. */
    public static function appendOnly(string $table): void
    {
        $role = config('database.connections.pgsql.username');

        DB::unprepared("REVOKE UPDATE, DELETE ON {$table} FROM \"{$role}\"");
    }
}

<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * PostgreSQL bỏ qua Row-Level Security với superuser và chủ bảng.
     * Vì vậy ứng dụng phải đăng nhập bằng một tài khoản khác, ít quyền hơn.
     */
    public function up(): void
    {
        $role = config('database.connections.pgsql.username');

        if ($role === DB::scalar('select current_user')) {
            throw new RuntimeException('Hãy chạy migration bằng tài khoản chủ bảng: composer run migrate');
        }

        $quotedRole = '"'.str_replace('"', '""', $role).'"';

        if (! DB::scalar('select exists(select 1 from pg_roles where rolname = ?)', [$role])) {
            $password = DB::getPdo()->quote(config('database.connections.pgsql.password'));

            DB::unprepared("CREATE ROLE {$quotedRole} LOGIN NOSUPERUSER NOBYPASSRLS PASSWORD {$password}");
        }

        DB::unprepared("
            GRANT USAGE ON SCHEMA public TO {$quotedRole};

            GRANT SELECT, INSERT, UPDATE, DELETE ON ALL TABLES IN SCHEMA public TO {$quotedRole};
            GRANT USAGE, SELECT ON ALL SEQUENCES IN SCHEMA public TO {$quotedRole};

            ALTER DEFAULT PRIVILEGES IN SCHEMA public
                GRANT SELECT, INSERT, UPDATE, DELETE ON TABLES TO {$quotedRole};
            ALTER DEFAULT PRIVILEGES IN SCHEMA public
                GRANT USAGE, SELECT ON SEQUENCES TO {$quotedRole};
        ");
    }

    public function down(): void
    {
        // Giữ lại role: các database khác trên cùng máy chủ có thể đang dùng.
    }
};

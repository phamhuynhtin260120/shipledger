<?php

namespace Tests\Feature;

use App\Models\Shop;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class ShopIsolationTest extends TestCase
{
    private Shop $shopA;

    private Shop $shopB;

    protected function setUp(): void
    {
        parent::setUp();

        $this->shopA = Shop::factory()->create();
        $this->shopB = Shop::factory()->create();

        $this->inShop($this->shopA, fn () => $this->shopA->orders()->create(['code' => 'DON-A']));
        $this->inShop($this->shopB, fn () => $this->shopB->orders()->create(['code' => 'DON-B']));
    }

    public function test_the_app_role_cannot_bypass_row_level_security(): void
    {
        $role = DB::selectOne('select rolsuper, rolbypassrls from pg_roles where rolname = current_user');

        $this->assertFalse($role->rolsuper);
        $this->assertFalse($role->rolbypassrls);
    }

    public function test_every_table_with_a_shop_id_is_protected(): void
    {
        $unprotected = DB::select("
            select c.relname from pg_class c
            join pg_attribute a on a.attrelid = c.oid and a.attname = 'shop_id'
            where c.relkind = 'r' and c.relnamespace = 'public'::regnamespace and not c.relrowsecurity
        ");

        // shop_members là bảng tra cứu: phải đọc nó thì mới biết người dùng thuộc shop nào.
        $this->assertSame(['shop_members'], array_column($unprotected, 'relname'));
    }

    public function test_a_query_without_where_sees_only_the_current_shop(): void
    {
        $codes = $this->inShop($this->shopA, fn () => array_column(DB::select('select code from orders'), 'code'));

        $this->assertSame(['DON-A'], $codes);
    }

    public function test_nothing_is_visible_when_no_shop_is_set(): void
    {
        $this->assertSame([], DB::select('select * from orders'));
    }

    public function test_a_shop_cannot_write_into_another_shop(): void
    {
        $this->expectException(QueryException::class);
        $this->expectExceptionMessage('row-level security');

        $this->inShop($this->shopA, fn () => $this->shopB->orders()->create(['code' => 'LEN-LUT']));
    }
}

<?php

namespace App\Tenancy;

use App\Models\Shop;
use Closure;
use Illuminate\Support\Facades\Context;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Nói cho PostgreSQL biết "đang làm việc cho shop nào".
 * Các policy Row-Level Security đọc biến app.shop_id này.
 */
class ShopContext
{
    /**
     * @template T
     *
     * @param  Closure(): T  $callback
     * @param  (Closure(T): bool)|null  $shouldCommit  trả về false thì hủy mọi thay đổi
     * @return T
     */
    public function run(Shop $shop, Closure $callback, ?Closure $shouldCommit = null): mixed
    {
        // Mọi dòng log và mọi job tạo ra từ đây đều mang theo mã shop.
        Context::add('shop_id', $shop->id);
        DB::beginTransaction();

        try {
            $previous = DB::scalar("select current_setting('app.shop_id', true)");
            $this->set((string) $shop->id);

            $result = $callback();

            if ($shouldCommit !== null && ! $shouldCommit($result)) {
                DB::rollBack();

                return $result;
            }

            $this->set((string) $previous);
            DB::commit();

            return $result;
        } catch (Throwable $e) {
            DB::rollBack();

            throw $e;
        }
    }

    /** Tham số true: biến chỉ sống trong transaction, không dính sang request sau. */
    private function set(string $shopId): void
    {
        DB::select("select set_config('app.shop_id', ?, true)", [$shopId]);
    }
}

<?php

namespace Tests\Feature;

use App\Models\Shop;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Context;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Tests\TestCase;

class LoggingTest extends TestCase
{
    public function test_every_response_has_a_request_id(): void
    {
        $id = $this->get('/api/health/ready')->assertOk()->headers->get('X-Request-Id');

        $this->assertNotEmpty($id);
        $this->assertSame($id, Context::get('request_id'));
    }

    public function test_the_shop_id_is_added_to_the_logs(): void
    {
        $shop = Shop::factory()->create();
        $this->inShop($shop, fn () => null);

        $this->assertSame($shop->id, Context::get('shop_id'));
    }

    public function test_a_database_error_is_logged_without_its_values(): void
    {
        Log::spy();

        try {
            DB::select('select * from missing_table where phone = ?', ['0912345678']);
        } catch (QueryException $e) {
            report($e);
        }

        Log::shouldHaveReceived('error')->once()->withArgs(
            fn (string $message, array $context) => $context['sqlstate'] === '42P01'
                && ! str_contains($message.json_encode($context), '0912345678'),
        );
    }
}

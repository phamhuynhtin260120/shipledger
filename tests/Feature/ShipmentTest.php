<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Enums\ShipmentStatus;
use App\Models\Shop;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class ShipmentTest extends TestCase
{
    private Shop $shop;

    protected function setUp(): void
    {
        parent::setUp();

        $this->shop = Shop::factory()->create();
        $this->connectGhn($this->shop);
    }

    public function test_an_old_shipment_is_imported_by_its_tracking_code(): void
    {
        $this->fakeGhn(['status' => 'delivered', 'cod_amount' => 330000, 'to_name' => 'Lan', 'to_phone' => '0900000000']);

        $this->actingAs($this->createMember($this->shop, Role::Staff))
            ->postJson("/api/shops/{$this->shop->id}/shipments/import", [
                'carrier_order_code' => 'GHN001', 'goods_cost' => 180000,
            ])
            ->assertOk()
            ->assertJsonPath('data.status', 'delivered')
            ->assertJsonPath('data.expected_cod', 330000)
            ->assertJsonPath('data.expected_fee', 30000)
            ->assertJsonPath('data.goods_cost', 180000)
            ->assertJsonPath('data.buyer_name', 'Lan');

        Http::assertSent(fn ($request) => $request->hasHeader('Token', 'token-mau')
            && $request->hasHeader('ShopId', '12345')
            && str_starts_with($request->url(), 'https://dev-online-gateway.ghn.vn/'));
    }

    public function test_the_fee_is_summed_when_ghn_leaves_out_the_total(): void
    {
        Http::fake([
            '*/detail?*' => Http::response(['data' => ['status' => 'ready_to_pick', 'cod_amount' => 285000]]),
            '*/soc?*' => Http::response(['data' => ['detail' => ['main_service' => 20900, 'insurance' => 1000, 'coupon' => 0]]]),
        ]);

        $this->actingAs($this->createMember($this->shop))
            ->postJson("/api/shops/{$this->shop->id}/shipments/import", ['carrier_order_code' => 'GHN001'])
            ->assertOk()
            ->assertJsonPath('data.expected_fee', 21900);
    }

    public function test_a_rejected_token_gives_a_clear_message(): void
    {
        Http::fake(['*' => Http::response(['message' => 'no'], 401)]);

        $this->actingAs($this->createMember($this->shop))
            ->postJson("/api/shops/{$this->shop->id}/shipments/import", ['carrier_order_code' => 'GHN001'])
            ->assertJsonValidationErrorFor('carrier_order_code');
    }

    public function test_the_daily_sync_updates_only_unfinished_shipments(): void
    {
        $moving = $this->createShipment($this->shop, ['carrier_order_code' => 'DANG-DI', 'status' => 'delivering', 'carrier_status' => 'delivering']);
        $done = $this->createShipment($this->shop, ['carrier_order_code' => 'DA-HUY', 'status' => 'cancelled', 'carrier_status' => 'cancel']);
        $this->fakeGhn(['status' => 'delivered', 'cod_amount' => 330000]);

        $this->artisan('shipments:sync')->assertSuccessful();

        [$moving, $done] = $this->inShop($this->shop, fn () => [$moving->refresh(), $done->refresh()]);
        $this->assertSame(ShipmentStatus::Delivered, $moving->status);
        $this->assertSame(ShipmentStatus::Cancelled, $done->status);
    }

    public function test_shop_a_cannot_read_a_shipment_of_shop_b(): void
    {
        $otherShop = Shop::factory()->create();
        $this->connectGhn($otherShop);
        $foreign = $this->createShipment($otherShop);

        $this->actingAs($this->createMember($this->shop));

        $this->getJson("/api/shops/{$this->shop->id}/shipments/{$foreign->id}")->assertNotFound();
        $this->getJson("/api/shops/{$otherShop->id}/shipments/{$foreign->id}")->assertNotFound();
        $this->getJson("/api/shops/{$this->shop->id}/shipments")->assertOk()->assertJsonCount(0, 'data');
    }

    public function test_the_warehouse_cannot_see_shipments_with_money(): void
    {
        $this->actingAs($this->createMember($this->shop, Role::Warehouse))
            ->getJson("/api/shops/{$this->shop->id}/shipments")
            ->assertForbidden();
    }

    public function test_search_finds_a_phone_number(): void
    {
        $shipment = $this->createShipment($this->shop);
        $this->createShipment($this->shop, ['carrier_order_code' => 'KHAC']);
        $this->inShop($this->shop, fn () => $shipment->order->update(['buyer_phone' => '0911']));

        $this->actingAs($this->createMember($this->shop))
            ->getJson("/api/shops/{$this->shop->id}/shipments?search=0911")
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $shipment->id);
    }

    /** @param  array<string, mixed>  $detail */
    private function fakeGhn(array $detail): void
    {
        Http::fake([
            '*/detail?*' => Http::response(['data' => $detail]),
            '*/soc?*' => Http::response(['data' => ['detail' => ['total' => 30000]]]),
        ]);
    }
}

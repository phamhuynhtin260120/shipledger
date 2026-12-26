<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Enums\ShipmentRequestStatus;
use App\Models\Shipment;
use App\Models\ShipmentRequest;
use App\Models\Shop;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

class CreateShipmentTest extends TestCase
{
    private const array ORDER = [
        'code' => 'DON-1', 'buyer_name' => 'Lan', 'buyer_phone' => '0900000000',
        'address' => '1 Đường Mẫu', 'ward' => 'Phường Vũng Tàu', 'province' => 'Hồ Chí Minh',
        'content' => 'Áo thun', 'weight' => 600, 'length' => 25, 'width' => 20, 'height' => 8,
        'cod' => 285000, 'goods_cost' => 150000, 'fee_payer' => 'shop', 'inspection' => 'look', 'note' => null,
    ];

    private const array NOT_FOUND = ['code' => 400, 'message' => 'Đơn hàng không tồn tại', 'data' => null];

    private Shop $shop;

    protected function setUp(): void
    {
        parent::setUp();

        $this->shop = Shop::factory()->create();
        $this->connectGhn($this->shop);
        $this->actingAs($this->createMember($this->shop, Role::Staff));
    }

    public function test_a_new_shipment_is_created_at_ghn_and_recorded_with_expected_values(): void
    {
        $this->fakeGhn($this->created());

        $id = $this->submit()->assertOk()->json('data.id');

        $this->getJson("/api/shops/{$this->shop->id}/shipments/{$id}")
            ->assertJsonPath('data.carrier_order_code', 'GHN777')
            ->assertJsonPath('data.order_code', 'DON-1')
            ->assertJsonPath('data.status', 'waiting_pickup')
            ->assertJsonPath('data.expected_cod', 285000)
            ->assertJsonPath('data.expected_fee', 20900)
            ->assertJsonPath('data.expected_weight', 600)
            ->assertJsonPath('data.goods_cost', 150000)
            ->assertJsonPath('data.buyer_name', 'Lan');

        Http::assertSent(fn (Request $request) => str_ends_with($request->url(), '/shipping-order/create')
            && str_starts_with($request->url(), 'https://dev-online-gateway.ghn.vn/')
            && $request->hasHeader('Token', 'token-mau')
            && $request['client_order_code'] === 'DON-1'
            && $request['is_new_to_address'] === true
            && $request['to_ward_name'] === 'Phường Vũng Tàu'
            && $request['payment_type_id'] === 1
            && $request['required_note'] === 'CHOXEMHANGKHONGTHU'
            && $request['cod_amount'] === 285000);
    }

    public function test_submitting_twice_creates_one_shipment(): void
    {
        $this->fakeGhn($this->created());

        $first = $this->submit()->assertOk()->json('data.id');
        $second = $this->submit()->assertOk()->json('data.id');

        $this->assertSame($first, $second);
        $this->assertCreateCalls(1);
        $this->assertShipmentCount(1);
    }

    public function test_a_used_code_with_other_content_is_refused(): void
    {
        $this->fakeGhn($this->created());

        $this->submit()->assertOk();
        $this->submit(['cod' => 1000])->assertJsonValidationErrorFor('shipment');

        $this->assertCreateCalls(1);
    }

    public function test_a_code_used_by_an_imported_shipment_is_refused_before_calling_ghn(): void
    {
        $this->createShipment($this->shop, ['carrier_order_code' => 'DON-1']);
        Http::fake();

        $this->submit()->assertJsonValidationErrorFor('shipment');

        Http::assertNothingSent();
    }

    public function test_a_code_that_ghn_already_has_is_not_sent_again(): void
    {
        Http::fake(['*/detail-by-client-code?*' => Http::response(['data' => ['order_code' => 'CU-01']])]);

        $this->submit()->assertUnprocessable()->assertJsonPath('message', fn (string $text) => str_contains($text, 'CU-01'));

        $this->assertCreateCalls(0);
    }

    public function test_after_a_timeout_a_retry_finds_the_order_ghn_already_made(): void
    {
        Http::fake([
            '*/detail-by-client-code?*' => Http::sequence()
                ->push(self::NOT_FOUND, 400)
                ->push(['data' => ['order_code' => 'GHN777']]),
            '*/create' => Http::failedConnection(),
            '*/detail?*' => Http::response(['data' => [
                'client_order_code' => 'DON-1', 'status' => 'ready_to_pick', 'cod_amount' => 285000, 'weight' => 600,
            ]]),
            '*/soc?*' => Http::response(['data' => ['detail' => ['total' => 20900]]]),
        ]);

        $requestId = $this->submit()->assertConflict()->json('request_id');
        $this->getJson("/api/shops/{$this->shop->id}/shipment-requests")->assertJsonPath('data.0.id', $requestId);

        $first = $this->retry($requestId)->assertOk()->json('data.id');
        $this->assertSame($first, $this->retry($requestId)->assertOk()->json('data.id'));

        $this->assertCreateCalls(1);
        $this->assertShipmentCount(1);
        $this->getJson("/api/shops/{$this->shop->id}/shipment-requests")->assertJsonCount(0, 'data');
        $this->getJson("/api/shops/{$this->shop->id}/shipments/{$first}")
            ->assertJsonPath('data.expected_cod', 285000)
            ->assertJsonPath('data.expected_fee', 20900)
            ->assertJsonPath('data.goods_cost', 150000);
    }

    public function test_after_a_server_error_a_retry_sends_the_same_code_again(): void
    {
        Http::fake([
            '*/detail-by-client-code?*' => Http::response(self::NOT_FOUND, 400),
            '*/create' => Http::sequence()->push(['message' => 'oops'], 500)->push($this->created()),
        ]);

        $requestId = $this->submit()->assertConflict()->json('request_id');
        $this->submit(['cod' => 1000])->assertConflict()->assertJsonPath('request_id', $requestId);
        $this->retry($requestId)->assertOk();

        $sent = Http::recorded(fn (Request $request) => str_ends_with($request->url(), '/create'))->values();
        $this->assertCount(2, $sent);
        $this->assertSame($sent[0][0]->data(), $sent[1][0]->data());
        $this->assertShipmentCount(1);
    }

    public function test_a_retry_that_cannot_reach_ghn_stays_unknown(): void
    {
        Http::fake([
            '*/detail-by-client-code?*' => Http::sequence()->push(self::NOT_FOUND, 400)->push(['message' => 'no'], 401),
            '*/create' => Http::failedConnection(),
        ]);

        $requestId = $this->submit()->json('request_id');
        $this->retry($requestId)->assertConflict();

        $this->assertSame(ShipmentRequestStatus::Unknown, $this->request($requestId)->status);
    }

    public function test_a_retry_is_refused_after_the_connection_changed(): void
    {
        Http::fake([
            '*/detail-by-client-code?*' => Http::response(self::NOT_FOUND, 400),
            '*/create' => Http::failedConnection(),
        ]);
        $requestId = $this->submit()->json('request_id');
        $this->inShop($this->shop, fn () => $this->shop->ghnAccount->update(['environment' => 'production']));

        $this->retry($requestId)->assertJsonValidationErrorFor('shipment');

        $this->assertCreateCalls(1);
        $this->assertSame(ShipmentRequestStatus::Unknown, $this->request($requestId)->status);
    }

    public function test_a_request_being_sent_cannot_be_retried_until_it_is_stuck(): void
    {
        $this->fakeGhn($this->created());
        $request = $this->inShop($this->shop, fn () => $this->shop->shipmentRequests()->create([
            'carrier_account_id' => $this->shop->ghnAccount->id, 'code' => 'DON-1', 'environment' => 'staging',
            'carrier_shop_id' => '12345', 'payload' => self::ORDER, 'sent_at' => now(),
        ]));

        $this->retry($request->id)->assertConflict();
        $this->travel(2)->minutes();
        $this->retry($request->id)->assertOk();
    }

    public function test_an_order_ghn_refuses_can_be_fixed_and_sent_with_the_same_code(): void
    {
        $this->fakeGhn(Http::sequence()
            ->push(['code' => 400, 'code_message' => 'PHONE_INVALID', 'message' => 'x 0900000000'], 400)
            ->push($this->created()));

        $this->submit()->assertUnprocessable()->assertJsonPath('message', 'GHN báo số điện thoại không đúng.');
        $this->assertShipmentCount(0);

        $this->submit(['buyer_phone' => '0911111111'])->assertOk();
        $this->assertShipmentCount(1);
    }

    public function test_a_shop_without_a_pickup_address_on_ghn_is_told_so(): void
    {
        $refusal = [
            'code' => 400, 'message' => 'Address convert from fail:', 'data' => null,
            'code_message' => 'FROM_ADDRESS_CONVERT_FAIL', 'code_message_value' => 'Chuyển đổi địa chỉ gửi không thành công.',
        ];
        Http::fake([
            '*/detail-by-client-code?*' => Http::response(self::NOT_FOUND, 400),
            '*/preview' => Http::response($refusal, 400),
            '*/create' => Http::response($refusal, 400),
        ]);
        $namesThePickupAddress = fn (string $text) => str_contains($text, 'địa chỉ lấy hàng');

        $this->postJson("/api/shops/{$this->shop->id}/shipments/quote", self::ORDER)
            ->assertUnprocessable()->assertJsonPath('message', $namesThePickupAddress);
        $this->submit()->assertUnprocessable()->assertJsonPath('message', $namesThePickupAddress);
    }

    public function test_an_unfamiliar_refusal_shows_the_explanation_of_ghn_but_not_buyer_data(): void
    {
        Http::fake(['*/preview' => Http::response([
            'code' => 400, 'message' => 'invalid 0900000000', 'data' => null,
            'code_message' => 'SOMETHING_NEW', 'code_message_value' => 'Shop đang bị khóa.',
        ], 400)]);

        $this->postJson("/api/shops/{$this->shop->id}/shipments/quote", self::ORDER)
            ->assertUnprocessable()
            ->assertJsonPath('message', 'GHN không nhận đơn này: Shop đang bị khóa.');
    }

    public function test_a_rejected_token_gives_a_clear_message(): void
    {
        Http::fake(['*' => Http::response(['message' => 'no'], 401)]);

        $this->submit()->assertUnprocessable()->assertJsonPath('message', fn (string $text) => str_contains($text, 'token'));
    }

    public function test_the_create_webhook_and_an_import_do_not_change_the_expected_values(): void
    {
        $this->fakeGhn($this->created(), ['status' => 'picking', 'client_order_code' => 'DON-1', 'cod_amount' => 285000]);
        $id = $this->submit()->json('data.id');

        $this->postJson("/webhooks/ghn/key-{$this->shop->id}", [
            'OrderCode' => 'GHN777', 'ClientOrderCode' => 'DON-1', 'Type' => 'create', 'Status' => 'ready_to_pick',
            'Time' => now()->subSecond()->toIso8601String(), 'CODAmount' => 999, 'TotalFee' => 999, 'Weight' => 999,
        ], ['X-ShipLedger-Secret' => 'secret'])->assertOk();
        $this->postJson("/api/shops/{$this->shop->id}/shipments/import", ['carrier_order_code' => 'GHN777'])->assertOk();

        $this->assertShipmentCount(1);
        $this->getJson("/api/shops/{$this->shop->id}/shipments/{$id}")
            ->assertJsonPath('data.expected_cod', 285000)
            ->assertJsonPath('data.expected_fee', 20900)
            ->assertJsonPath('data.expected_weight', 600);
    }

    public function test_the_fee_is_quoted_without_creating_an_order(): void
    {
        Http::fake(['*/preview' => Http::response(['data' => ['order_code' => '', 'total_fee' => 20900]])]);

        $this->postJson("/api/shops/{$this->shop->id}/shipments/quote", self::ORDER)->assertOk()->assertJsonPath('fee', 20900);

        $this->assertCreateCalls(0);
        $this->assertShipmentCount(0);
    }

    public function test_the_form_lists_places_and_remembers_them(): void
    {
        Http::fake([
            '*/province/all?*' => Http::response(['data' => [
                ['_id' => 2, 'name' => 'Huế', 'status' => 1], ['_id' => 1, 'name' => 'Cà Mau', 'status' => 1],
                ['_id' => 3, 'name' => 'Đã xóa', 'status' => 10],
            ]]),
            '*/ward/all-by-province-id?*' => Http::response(['data' => [['_id' => 9, 'name' => 'Phường 9', 'status' => 1]]]),
        ]);

        foreach ([1, 2] as $ignored) {
            $this->getJson("/api/shops/{$this->shop->id}/shipment-form")
                ->assertJsonPath('environment', 'staging')
                ->assertJsonPath('provinces', [['id' => 1, 'name' => 'Cà Mau'], ['id' => 2, 'name' => 'Huế']]);
        }

        $this->getJson("/api/shops/{$this->shop->id}/shipment-form/provinces/2/wards")
            ->assertJsonPath('wards', [['id' => 9, 'name' => 'Phường 9']]);
        Http::assertSentCount(2);
    }

    public function test_a_shop_without_ghn_is_told_to_connect(): void
    {
        $shop = Shop::factory()->create();
        $this->actingAs($this->createMember($shop));

        $this->getJson("/api/shops/{$shop->id}/shipment-form")->assertOk()->assertJsonPath('environment', null);
        $this->postJson("/api/shops/{$shop->id}/shipments", self::ORDER)->assertJsonValidationErrorFor('shipment');
    }

    public function test_bad_input_never_reaches_ghn(): void
    {
        Http::fake();

        foreach ([['buyer_phone' => '123'], ['cod' => -1], ['cod' => 1.5], ['weight' => 20000], ['code' => 'có dấu'], ['inspection' => 'x']] as $bad) {
            $this->submit($bad)->assertJsonValidationErrorFor(array_key_first($bad));
        }

        Http::assertNothingSent();
    }

    public function test_only_owner_and_staff_of_the_shop_can_create(): void
    {
        Http::fake();

        $this->actingAs($this->createMember($this->shop, Role::Warehouse));
        $this->submit()->assertForbidden();

        $otherShop = Shop::factory()->create();
        $this->actingAs($this->createMember($otherShop));
        $this->submit()->assertNotFound();

        Http::assertNothingSent();
    }

    public function test_shop_a_cannot_retry_a_request_of_shop_b(): void
    {
        Http::fake([
            '*/detail-by-client-code?*' => Http::response(self::NOT_FOUND, 400),
            '*/create' => Http::failedConnection(),
        ]);
        $requestId = $this->submit()->json('request_id');

        $otherShop = Shop::factory()->create();
        $this->actingAs($this->createMember($otherShop));

        $this->postJson("/api/shops/{$otherShop->id}/shipment-requests/{$requestId}/retry")->assertNotFound();
        $this->getJson("/api/shops/{$otherShop->id}/shipment-requests")->assertJsonCount(0, 'data');
    }

    /** @param  array<string, mixed>  $changes */
    private function submit(array $changes = []): TestResponse
    {
        return $this->postJson("/api/shops/{$this->shop->id}/shipments", [...self::ORDER, ...$changes]);
    }

    private function retry(int $requestId): TestResponse
    {
        return $this->postJson("/api/shops/{$this->shop->id}/shipment-requests/{$requestId}/retry");
    }

    /** @return array<string, mixed> */
    private function created(): array
    {
        return ['code' => 200, 'data' => ['order_code' => 'GHN777', 'total_fee' => 20900]];
    }

    /** @param  array<string, mixed>  $detail */
    private function fakeGhn(mixed $create, array $detail = []): void
    {
        Http::fake([
            '*/detail-by-client-code?*' => Http::response(self::NOT_FOUND, 400),
            '*/create' => is_array($create) ? Http::response($create) : $create,
            '*/detail?*' => Http::response(['data' => $detail]),
            '*/soc?*' => Http::response(['data' => ['detail' => ['total' => 20900]]]),
        ]);
    }

    private function request(int $id): ShipmentRequest
    {
        return $this->inShop($this->shop, fn () => ShipmentRequest::query()->findOrFail($id));
    }

    private function assertCreateCalls(int $count): void
    {
        $this->assertCount($count, Http::recorded(fn (Request $request) => str_ends_with($request->url(), '/shipping-order/create')));
    }

    private function assertShipmentCount(int $count): void
    {
        $this->assertSame($count, $this->inShop($this->shop, fn () => Shipment::query()->count()));
    }
}

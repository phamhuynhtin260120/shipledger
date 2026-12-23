<?php

namespace Tests\Feature;

use App\Carriers\GhnStatus;
use App\Enums\CodStatus;
use App\Enums\ReturnStatus;
use App\Enums\ShipmentStatus;
use App\Jobs\ProcessWebhook;
use App\Models\Shipment;
use App\Models\ShipmentEvent;
use App\Models\Shop;
use App\Models\WebhookMessage;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Testing\TestResponse;
use RuntimeException;
use Tests\TestCase;

class GhnWebhookTest extends TestCase
{
    private Shop $shop;

    private string $url;

    private string $secret;

    protected function setUp(): void
    {
        parent::setUp();

        $this->shop = Shop::factory()->create();

        $webhook = $this->actingAs($this->createMember($this->shop))
            ->putJson("/api/shops/{$this->shop->id}/carrier-accounts/ghn", [
                'environment' => 'staging',
                'carrier_shop_id' => '12345',
                'token' => 'token-bi-mat',
            ])->assertOk()->json('webhook');

        $this->url = $webhook['url'];
        $this->secret = $webhook['secret'];
    }

    public function test_create_sets_the_expected_values(): void
    {
        $this->receive()->assertOk();

        $shipment = $this->shipment();

        $this->assertSame(330000, $shipment->expected_cod);
        $this->assertSame(30000, $shipment->expected_fee);
        $this->assertNull($shipment->actual_fee);
        $this->assertSame(CodStatus::Pending, $shipment->cod_status);
        $this->assertSame('DON-1', $this->inShop($this->shop, fn () => $shipment->order->code));
    }

    public function test_the_same_message_five_times_makes_one_event(): void
    {
        $this->receive();

        for ($i = 0; $i < 5; $i++) {
            $this->receive(['Type' => 'switch_status', 'Status' => 'delivered', 'Time' => '2026-12-20T10:00:00Z'])
                ->assertOk();
        }

        $this->assertSame(2, $this->inShop($this->shop, fn () => WebhookMessage::count()));
        $this->assertSame(1, $this->inShop($this->shop, fn () => ShipmentEvent::where('new_value', 'delivered')->count()));
    }

    public function test_an_old_message_does_not_overwrite_a_newer_state(): void
    {
        $this->receive();
        $this->receive(['Type' => 'switch_status', 'Status' => 'delivered', 'Time' => '2026-12-20T10:00:00Z']);
        $this->receive(['Type' => 'switch_status', 'Status' => 'delivering', 'Time' => '2026-12-20T08:00:00Z']);

        $this->assertSame(ShipmentStatus::Delivered, $this->shipment()->status);
        $this->assertSame(1, $this->inShop($this->shop, fn () => ShipmentEvent::where('new_value', 'delivering')->count()));
    }

    public function test_zero_fee_means_unknown_and_zero_cod_is_ignored_outside_cod_messages(): void
    {
        $this->receive();
        $this->receive([
            'Type' => 'switch_status', 'Status' => 'picked', 'Time' => '2026-12-18T10:00:00Z',
            'TotalFee' => 0, 'CODAmount' => 0,
        ]);

        $this->assertNull($this->shipment()->actual_fee);
        $this->assertSame(330000, $this->shipment()->cod_due);
    }

    public function test_a_fee_change_keeps_the_expected_fee(): void
    {
        $this->receive();
        $this->receive(['Type' => 'update_fee', 'Time' => '2026-12-18T10:00:00Z', 'TotalFee' => 42000]);

        $this->assertSame(30000, $this->shipment()->expected_fee);
        $this->assertSame(42000, $this->shipment()->actual_fee);
    }

    public function test_messages_arriving_before_create_still_end_up_right(): void
    {
        $this->receive(['Type' => 'update_fee', 'Status' => 'picked', 'Time' => '2026-12-18T10:00:00Z', 'TotalFee' => 42000]);
        $this->receive();

        $shipment = $this->shipment();

        $this->assertSame([30000, 42000], [$shipment->expected_fee, $shipment->actual_fee]);
        $this->assertSame(330000, $shipment->expected_cod);
        $this->assertSame(ShipmentStatus::InTransit, $shipment->status);
    }

    public function test_an_unknown_status_is_kept_but_changes_nothing(): void
    {
        $this->receive();
        $this->receive(['Type' => 'switch_status', 'Status' => 'teleported', 'Time' => '2026-12-18T10:00:00Z'])
            ->assertOk();

        $this->assertSame(ShipmentStatus::WaitingPickup, $this->shipment()->status);
        $this->assertSame(1, $this->inShop($this->shop, fn () => ShipmentEvent::where('type', 'unknown_status')->count()));
    }

    public function test_all_23_ghn_codes_are_mapped_and_cover_the_nine_groups(): void
    {
        $this->assertCount(23, GhnStatus::GROUPS);
        $this->assertCount(9, array_unique(array_column(GhnStatus::GROUPS, 'value')));
    }

    public function test_a_returned_shipment_waits_for_the_warehouse(): void
    {
        $this->receive();
        $this->receive(['Type' => 'switch_status', 'Status' => 'returned', 'Time' => '2026-12-20T10:00:00Z']);

        $this->assertSame(ReturnStatus::Awaiting, $this->shipment()->return_status);
        $this->assertSame('2026-12-20 10:00:00', $this->shipment()->returned_at->utc()->toDateTimeString());
    }

    public function test_wrong_key_or_secret_is_refused(): void
    {
        $this->postJson('/webhooks/ghn/khoa-sai', $this->payload())->assertNotFound();
        $this->postJson($this->url, $this->payload(), ['X-ShipLedger-Secret' => 'sai'])->assertUnauthorized();

        $this->assertSame(0, $this->inShop($this->shop, fn () => WebhookMessage::count()));
    }

    public function test_a_bad_message_gets_422_even_without_an_accept_header(): void
    {
        $this->call('POST', $this->url, server: [
            'HTTP_X_SHIPLEDGER_SECRET' => $this->secret,
            'CONTENT_TYPE' => 'application/json',
        ], content: '{"Type":"create"}')->assertUnprocessable();
    }

    public function test_a_message_of_another_ghn_shop_is_refused(): void
    {
        $this->receive(['ShopID' => 99999])->assertUnprocessable();

        $this->assertSame(0, $this->inShop($this->shop, fn () => WebhookMessage::count()));
    }

    public function test_our_own_failure_returns_5xx_so_ghn_retries(): void
    {
        Queue::shouldReceive('connection')->andThrow(new RuntimeException('queue is down'));

        $this->receive()->assertInternalServerError();

        $this->assertSame(0, $this->inShop($this->shop, fn () => WebhookMessage::count()));
    }

    public function test_a_failing_job_leaves_its_error_on_the_message(): void
    {
        Queue::fake();
        $this->receive();
        $id = $this->inShop($this->shop, fn () => WebhookMessage::value('id'));

        new ProcessWebhook($this->shop->id, $id)->failed(new RuntimeException('0912345678'));

        $message = $this->inShop($this->shop, fn () => WebhookMessage::find($id));
        $this->assertSame('RuntimeException', $message->error);
        $this->assertNull($message->processed_at);
    }

    public function test_expected_values_cannot_be_rewritten(): void
    {
        $this->receive();

        $this->expectException(QueryException::class);
        $this->expectExceptionMessage('expected values can only be written once');

        $this->inShop($this->shop, fn () => DB::update('update shipments set expected_fee = 1'));
    }

    public function test_history_cannot_be_changed_or_deleted(): void
    {
        $this->receive();

        $this->expectException(QueryException::class);
        $this->expectExceptionMessage('permission denied');

        $this->inShop($this->shop, fn () => DB::delete('delete from shipment_events'));
    }

    public function test_the_token_is_encrypted_and_never_returned(): void
    {
        $stored = $this->inShop($this->shop, fn () => DB::table('carrier_accounts')->value('token'));
        $this->assertStringNotContainsString('token-bi-mat', $stored);

        $response = $this->getJson("/api/shops/{$this->shop->id}/carrier-accounts/ghn")->assertOk();
        $this->assertStringNotContainsString('token', str_replace('token_rejected', '', $response->getContent()));
    }

    /** @param  array<string, mixed>  $changes */
    private function receive(array $changes = []): TestResponse
    {
        return $this->postJson($this->url, $this->payload($changes), ['X-ShipLedger-Secret' => $this->secret]);
    }

    /**
     * @param  array<string, mixed>  $changes
     * @return array<string, mixed>
     */
    private function payload(array $changes = []): array
    {
        return array_merge([
            'ShopID' => 12345,
            'OrderCode' => 'GHN001',
            'ClientOrderCode' => 'DON-1',
            'Type' => 'create',
            'Status' => 'ready_to_pick',
            'Time' => '2026-12-17T03:00:00Z',
            'CODAmount' => 330000,
            'CODTransferDate' => '0001-01-01T00:00:00Z',
            'Weight' => 500,
            'TotalFee' => 30000,
        ], $changes);
    }

    private function shipment(): Shipment
    {
        return $this->inShop($this->shop, fn () => Shipment::sole());
    }
}

<?php

namespace Tests\Feature;

use App\Enums\CaseStatus;
use App\Enums\Role;
use App\Models\LossCase;
use App\Models\Shop;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\TestCase;

class CaseApiTest extends TestCase
{
    private Shop $shop;

    private string $url;

    protected function setUp(): void
    {
        parent::setUp();

        $this->shop = Shop::factory()->create();
        $this->connectGhn($this->shop);
        $this->createShipment($this->shop, ['status' => 'delivered', 'delivered_at' => now()->subDays(5)]);
        $this->artisan('cases:scan');

        $this->url = "/api/shops/{$this->shop->id}/cases/{$this->currentCase()->id}";
    }

    public function test_a_case_goes_from_open_to_closed(): void
    {
        $staff = $this->createMember($this->shop, Role::Staff);
        $this->actingAs($staff);

        $this->patchJson($this->url, ['version' => 1, 'status' => 'in_progress'])
            ->assertOk()->assertJsonPath('data.assignee', $staff->name);
        $this->patchJson($this->url, ['version' => 2, 'status' => 'waiting_carrier'])->assertOk();
        $this->patchJson($this->url, ['version' => 3, 'status' => 'pending_confirmation'])->assertOk();
        $this->postJson("{$this->url}/close", ['version' => 4, 'recovered_amount' => 330000])
            ->assertOk()
            ->assertJsonPath('data.status', 'closed')
            ->assertJsonPath('data.lost_amount', 0)
            ->assertJsonCount(5, 'data.events');
    }

    public function test_only_the_owner_accepts_a_loss(): void
    {
        $this->moveTo(CaseStatus::PendingConfirmation);
        $body = ['version' => 1, 'recovered_amount' => 300000];

        $this->actingAs($this->createMember($this->shop, Role::Staff))
            ->postJson("{$this->url}/close", $body)->assertForbidden();

        $this->actingAs($this->createMember($this->shop))
            ->postJson("{$this->url}/close", $body)->assertOk()->assertJsonPath('data.lost_amount', 30000);
    }

    public function test_a_stale_version_gets_409_with_the_current_case(): void
    {
        $this->actingAs($this->createMember($this->shop, Role::Staff));
        $this->patchJson($this->url, ['version' => 1, 'status' => 'in_progress'])->assertOk();

        $this->patchJson($this->url, ['version' => 1, 'note' => 'ghi đè'])
            ->assertConflict()
            ->assertJsonPath('data.version', 2)
            ->assertJsonPath('data.status', 'in_progress');
    }

    public function test_steps_cannot_be_skipped(): void
    {
        $this->actingAs($this->createMember($this->shop));

        $this->patchJson($this->url, ['version' => 1, 'status' => 'waiting_carrier'])->assertUnprocessable();
        $this->patchJson($this->url, ['version' => 1, 'status' => 'closed'])->assertUnprocessable();
        $this->postJson("{$this->url}/close", ['version' => 1, 'recovered_amount' => 330000])->assertUnprocessable();
    }

    public function test_a_false_alarm_needs_the_owner_and_a_reason(): void
    {
        $this->actingAs($this->createMember($this->shop, Role::Staff))
            ->patchJson($this->url, ['version' => 1, 'status' => 'dismissed', 'note' => 'nhầm'])->assertForbidden();

        $this->actingAs($this->createMember($this->shop));
        $this->patchJson($this->url, ['version' => 1, 'status' => 'dismissed'])->assertUnprocessable();
        $this->patchJson($this->url, ['version' => 1, 'status' => 'dismissed', 'note' => 'nhầm'])->assertOk();
    }

    public function test_the_list_shows_the_money_at_risk(): void
    {
        $this->actingAs($this->createMember($this->shop))
            ->getJson("/api/shops/{$this->shop->id}/cases")
            ->assertOk()
            ->assertJsonPath('data.0.days', 5)
            ->assertJsonPath('summary', ['at_risk' => 330000, 'open_count' => 1, 'recovered_this_month' => 0]);

        $this->actingAs($this->createMember($this->shop, Role::Staff))
            ->getJson("/api/shops/{$this->shop->id}/cases")
            ->assertJsonPath('summary.recovered_this_month', null);
    }

    public function test_another_shop_and_the_warehouse_cannot_read_cases(): void
    {
        $otherShop = Shop::factory()->create();
        $caseId = $this->currentCase()->id;

        $this->actingAs($this->createMember($otherShop))
            ->getJson("/api/shops/{$otherShop->id}/cases/{$caseId}")->assertNotFound();
        $this->actingAs($this->createMember($this->shop, Role::Warehouse))->getJson($this->url)->assertForbidden();
    }

    #[TestWith(['intact', 'pending_confirmation'])]
    #[TestWith(['damaged', 'open'])]
    #[TestWith(['missing', 'open'])]
    public function test_the_warehouse_confirms_a_return(string $condition, string $expectedStatus): void
    {
        $returned = $this->createShipment($this->shop, [
            'carrier_order_code' => 'HOAN', 'status' => 'returned', 'return_status' => 'awaiting', 'returned_at' => now()->subDays(3),
        ]);
        $this->artisan('cases:scan');
        $this->actingAs($this->createMember($this->shop, Role::Warehouse));

        $list = $this->getJson("/api/shops/{$this->shop->id}/returns")->assertOk()->assertJsonCount(1, 'data');
        $this->assertStringNotContainsString('180000', $list->getContent());

        $this->postJson("/api/shops/{$this->shop->id}/returns", ['shipment_id' => $returned->id, 'condition' => $condition])
            ->assertCreated();

        $case = $this->inShop($this->shop, fn () => LossCase::where('rule', 'L4')->sole());
        $this->assertSame($expectedStatus, $case->status->value);
        $this->assertSame(180000, $case->amount_at_risk);
    }

    public function test_a_return_cannot_be_confirmed_twice(): void
    {
        $returned = $this->createShipment($this->shop, [
            'carrier_order_code' => 'HOAN', 'status' => 'returned', 'return_status' => 'intact', 'returned_at' => now(),
        ]);

        $this->actingAs($this->createMember($this->shop, Role::Warehouse))
            ->postJson("/api/shops/{$this->shop->id}/returns", ['shipment_id' => $returned->id, 'condition' => 'damaged'])
            ->assertUnprocessable();
    }

    private function currentCase(): LossCase
    {
        return $this->inShop($this->shop, fn () => LossCase::where('rule', 'L1')->sole());
    }

    private function moveTo(CaseStatus $status): void
    {
        $this->inShop($this->shop, fn () => LossCase::query()->update(['status' => $status]));
    }
}

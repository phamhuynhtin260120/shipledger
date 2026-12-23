<?php

namespace Tests\Feature;

use App\Carriers\CarrierUpdate;
use App\Enums\CaseStatus;
use App\Models\CarrierAccount;
use App\Models\LossCase;
use App\Models\Shop;
use App\Shipments\ShipmentRecorder;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\TestCase;

class CaseDetectionTest extends TestCase
{
    private Shop $shop;

    private CarrierAccount $account;

    protected function setUp(): void
    {
        parent::setUp();

        // 10 giờ sáng giờ Việt Nam.
        $this->travelTo('2026-12-23 03:00:00');
        $this->shop = Shop::factory()->create();
        $this->account = $this->connectGhn($this->shop);
    }

    /** Ví dụ kiểm tra trong bản thiết kế. */
    public function test_three_shipments_open_exactly_three_cases_worth_522000(): void
    {
        $this->createShipment($this->shop, ['carrier_order_code' => 'A', 'status' => 'delivering']);
        $this->changeFee('A', 42000);
        $this->createShipment($this->shop, [
            'carrier_order_code' => 'B', 'status' => 'delivered', 'delivered_at' => now()->subDays(5),
        ]);
        $this->createShipment($this->shop, [
            'carrier_order_code' => 'C', 'status' => 'returned', 'returned_at' => now()->subDays(3), 'return_status' => 'awaiting',
        ]);

        $this->scan();
        $this->scan();

        $this->assertSame(
            ['L1' => 330000, 'L3' => 12000, 'L4' => 180000],
            $this->cases()->sortBy('rule.value')->pluck('amount_at_risk', 'rule.value')->all(),
        );
        $this->assertSame(522000, $this->cases()->sum('amount_at_risk'));
    }

    #[TestWith([32000, 0])]
    #[TestWith([32001, 1])]
    public function test_l3_starts_just_above_the_tolerance(int $fee, int $expectedCases): void
    {
        $this->createShipment($this->shop);
        $this->changeFee('GHN001', $fee);

        $this->assertCount($expectedCases, $this->cases());
    }

    /** Giao lúc 23:30 ngày 19 giờ Việt Nam: tới ngày 22 là 3 ngày, ngày 23 là 4 ngày. */
    #[TestWith(['2026-12-22 16:59:00', 0])]
    #[TestWith(['2026-12-22 17:01:00', 1])]
    public function test_l1_counts_days_on_the_vietnamese_calendar(string $now, int $expectedCases): void
    {
        $this->createShipment($this->shop, ['status' => 'delivered', 'delivered_at' => '2026-12-19 16:30:00']);

        $this->travelTo($now);
        $this->scan();

        $this->assertCount($expectedCases, $this->cases());
    }

    public function test_an_open_case_follows_a_changing_fee(): void
    {
        $this->createShipment($this->shop);
        $this->changeFee('GHN001', 42000);
        $this->changeFee('GHN001', 45000);

        $this->assertSame([15000], $this->cases()->pluck('amount_at_risk')->all());
    }

    public function test_matching_data_waits_for_confirmation_and_reopens_when_it_differs_again(): void
    {
        $this->createShipment($this->shop);
        $this->changeFee('GHN001', 42000);

        $this->changeFee('GHN001', 30000);
        $this->assertSame(CaseStatus::PendingConfirmation, $this->cases()->sole()->status);

        $this->changeFee('GHN001', 42000);
        $this->assertSame(CaseStatus::Open, $this->cases()->sole()->status);
    }

    public function test_a_closed_case_stays_closed_until_the_value_changes(): void
    {
        $this->createShipment($this->shop);
        $this->changeFee('GHN001', 42000);
        $this->inShop($this->shop, fn () => LossCase::sole()->update([
            'status' => 'closed', 'recovered_amount' => 0, 'lost_amount' => 12000, 'closed_at' => now(),
        ]));

        $this->scan();
        $this->changeFee('GHN001', 42000);
        $this->assertCount(1, $this->cases());

        $this->changeFee('GHN001', 50000);
        $this->assertCount(2, $this->cases());
    }

    public function test_the_shop_can_change_its_own_threshold(): void
    {
        $this->shop->update(['rule_settings' => ['l3_tolerance' => 20000]]);
        $this->createShipment($this->shop);

        $this->changeFee('GHN001', 42000);

        $this->assertCount(0, $this->cases());
    }

    private function changeFee(string $code, int $fee): void
    {
        $this->travel(1)->minutes();
        $update = new CarrierUpdate(orderCode: $code, occurredAt: CarbonImmutable::now(), clientOrderCode: $code, fee: $fee);

        $this->inShop($this->shop, fn () => app(ShipmentRecorder::class)->apply($this->account, $update, 'webhook'));
    }

    private function scan(): void
    {
        $this->artisan('cases:scan')->assertSuccessful();
    }

    /** @return Collection<int, LossCase> */
    private function cases(): Collection
    {
        return $this->inShop($this->shop, fn () => LossCase::all());
    }
}

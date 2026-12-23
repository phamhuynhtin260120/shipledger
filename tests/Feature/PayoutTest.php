<?php

namespace Tests\Feature;

use App\Enums\CaseStatus;
use App\Enums\CodStatus;
use App\Enums\Role;
use App\Models\LossCase;
use App\Models\Payout;
use App\Models\Shipment;
use App\Models\Shop;
use Illuminate\Http\UploadedFile;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

class PayoutTest extends TestCase
{
    private Shop $shop;

    private Shipment $shipment;

    protected function setUp(): void
    {
        parent::setUp();

        $this->shop = Shop::factory()->create();
        $this->connectGhn($this->shop);
        $this->shipment = $this->createShipment($this->shop, [
            'status' => 'delivered', 'delivered_at' => now()->subDays(5), 'cod_status' => 'collected',
        ]);
        $this->artisan('cases:scan');
        $this->actingAs($this->createMember($this->shop, Role::Staff));
    }

    public function test_the_bank_amount_matches_so_the_shipment_is_paid(): void
    {
        $id = $this->upload("GHN001,330000,30000\n")
            ->assertCreated()
            ->assertJsonPath('data.expected_bank_amount', 294500)
            ->json('data.id');

        // Có file đối soát thôi thì chưa phải là đã nhận tiền.
        $this->assertSame(CaseStatus::Open, $this->case('L1')->status);

        $this->setBankAmount($id, 294500)->assertOk()->assertJsonPath('data.status', 'matched');

        $this->assertSame(CaseStatus::PendingConfirmation, $this->case('L1')->status);
        $this->assertSame(CodStatus::Reconciled, $this->inShop($this->shop, fn () => $this->shipment->refresh()->cod_status));
        $this->setBankAmount($id, 1)->assertUnprocessable();
    }

    public function test_a_different_bank_amount_opens_l7_and_keeps_l1_open(): void
    {
        $id = $this->upload("GHN001,330000,30000\n")->json('data.id');

        $this->setBankAmount($id, 200000)->assertOk()->assertJsonPath('data.status', 'mismatched');

        $this->assertSame(94500, $this->case('L7')->amount_at_risk);
        $this->assertSame(CaseStatus::Open, $this->case('L1')->status);
        $this->getJson("/api/shops/{$this->shop->id}/cases")->assertOk()->assertJsonCount(2, 'data');

        // Gõ nhầm số, sửa lại cho đúng.
        $this->setBankAmount($id, 294500)->assertOk();
        $this->assertSame(CaseStatus::PendingConfirmation, $this->case('L7')->status);
        $this->assertSame(CaseStatus::PendingConfirmation, $this->case('L1')->status);
    }

    public function test_an_empty_bank_amount_keeps_waiting(): void
    {
        $id = $this->upload("GHN001,330000,30000\n")->json('data.id');

        $this->setBankAmount($id, null)->assertOk()->assertJsonPath('data.status', 'waiting_bank');

        $this->assertCount(1, $this->inShop($this->shop, fn () => LossCase::all()));
    }

    public function test_receiving_less_cod_than_owed_opens_l2(): void
    {
        $this->upload("GHN001,300000,30000\n")->assertCreated();

        $this->assertSame(30000, $this->case('L2')->amount_at_risk);
    }

    public function test_the_second_payout_of_the_same_shipment_is_added(): void
    {
        $this->upload("GHN001,300000,0\n");
        $this->upload("GHN001,30000,0\n");

        $this->assertSame(330000, $this->inShop($this->shop, fn () => $this->shipment->refresh()->actual_cod));
        $this->assertSame(CaseStatus::PendingConfirmation, $this->case('L2')->status);
    }

    public function test_the_same_file_is_refused_twice(): void
    {
        $this->upload("GHN001,330000,30000\n")->assertCreated();
        $this->upload("GHN001,330000,30000\n")->assertJsonValidationErrorFor('file');

        $this->assertSame(1, $this->inShop($this->shop, fn () => Payout::count()));
    }

    public function test_one_bad_line_saves_nothing(): void
    {
        $this->upload("GHN001,330000,30000\nGHN002,sai,0\n")->assertJsonValidationErrorFor('file');

        $this->assertSame(0, $this->inShop($this->shop, fn () => Payout::count()));
        $this->assertNull($this->inShop($this->shop, fn () => $this->shipment->refresh()->actual_cod));
    }

    public function test_an_unknown_code_is_kept_and_linked_later(): void
    {
        $id = $this->upload("LA-01,100000,0\n")->assertJsonPath('data.lines.0.shipment_id', null)->json('data.id');

        $late = $this->createShipment($this->shop, ['carrier_order_code' => 'LA-01', 'cod_due' => 100000, 'expected_cod' => 100000]);
        $this->setBankAmount($id, 95500)->assertOk()->assertJsonPath('data.status', 'mismatched');
        $this->setBankAmount($id, 94500)->assertOk()->assertJsonPath('data.lines.0.shipment_id', $late->id);
    }

    public function test_only_csv_and_xlsx_are_accepted(): void
    {
        $this->postJson("/api/shops/{$this->shop->id}/payouts", [
            'file' => UploadedFile::fake()->create('virus.exe', 10), 'paid_on' => '2026-12-23',
        ])->assertJsonValidationErrorFor('file');
    }

    public function test_the_template_can_be_downloaded(): void
    {
        $this->get('/api/payout-template')->assertOk()->assertDownload('mau-doi-soat.xlsx');
    }

    public function test_the_warehouse_and_other_shops_see_no_payout(): void
    {
        $id = $this->upload("GHN001,330000,30000\n")->json('data.id');
        $otherShop = Shop::factory()->create();

        $this->actingAs($this->createMember($otherShop))
            ->getJson("/api/shops/{$otherShop->id}/payouts/{$id}")->assertNotFound();
        $this->actingAs($this->createMember($this->shop, Role::Warehouse))
            ->getJson("/api/shops/{$this->shop->id}/payouts")->assertForbidden();
    }

    public function test_the_report_adds_up_each_rule_for_the_owner(): void
    {
        $this->inShop($this->shop, function (): void {
            $case = LossCase::sole();
            $case->update(['status' => 'closed', 'recovered_amount' => 300000, 'lost_amount' => 30000, 'closed_at' => now()]);
            $this->shipment->cases()->create([
                'shop_id' => $this->shop->id, 'rule' => 'L3', 'fingerprint' => 'fee:42000', 'amount_at_risk' => 12000,
            ]);
        });

        $this->getJson("/api/shops/{$this->shop->id}/report")->assertForbidden();

        $this->actingAs($this->createMember($this->shop))
            ->getJson("/api/shops/{$this->shop->id}/report")
            ->assertOk()
            ->assertJsonPath('total', ['recovered' => 300000, 'lost' => 30000, 'at_risk' => 12000])
            ->assertJsonPath('rows.0.recovered', 300000);

        $this->getJson("/api/shops/{$this->shop->id}/report?month=2020-01")->assertJsonPath('total.recovered', 0);
    }

    private function upload(string $lines): TestResponse
    {
        return $this->postJson("/api/shops/{$this->shop->id}/payouts", [
            'file' => UploadedFile::fake()->createWithContent('doi-soat.csv', "Mã vận đơn,Tiền COD,Phí dịch vụ\n{$lines}"),
            'paid_on' => '2026-12-23',
            'transfer_fee' => 5500,
        ]);
    }

    private function setBankAmount(int $id, ?int $amount): TestResponse
    {
        return $this->patchJson("/api/shops/{$this->shop->id}/payouts/{$id}", ['bank_received_amount' => $amount]);
    }

    private function case(string $rule): LossCase
    {
        return $this->inShop($this->shop, fn () => LossCase::where('rule', $rule)->sole());
    }
}

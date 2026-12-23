<?php

namespace App\Reconciliation;

use App\Cases\CaseDetector;
use App\Enums\CodStatus;
use App\Enums\PayoutStatus;
use App\Events\ShipmentChanged;
use App\Models\Payout;
use App\Models\PayoutLine;
use App\Models\Shipment;
use App\Models\Shop;
use App\Models\User;
use Illuminate\Database\Eloquent\Collection;

/** Nhập file đối soát và ghi nhận tiền ngân hàng. Phải gọi bên trong ShopContext. */
class PayoutService
{
    public function __construct(private CaseDetector $detector) {}

    /**
     * @param  list<array{code: string, cod: int, fee: int}>  $lines
     * @param  array{file_name: string, file_hash: string, paid_on: string, transfer_fee: int}  $details
     */
    public function import(Shop $shop, array $lines, array $details, User $actor): Payout
    {
        // Nếu hai người tải cùng một file cùng lúc, UNIQUE (shop_id, file_hash) chỉ cho một người thắng.
        $payout = $shop->payouts()->createOrFirst(['file_hash' => $details['file_hash']], [
            ...$details,
            'uploaded_by' => $actor->id,
            'total_cod' => array_sum(array_column($lines, 'cod')),
            'total_fee' => array_sum(array_column($lines, 'fee')),
        ]);

        if (! $payout->wasRecentlyCreated) {
            throw new PayoutFileException('File này đã được tải lên trước đó.');
        }

        foreach (array_chunk($lines, 500) as $chunk) {
            PayoutLine::insert(array_map(fn (array $line) => [
                'shop_id' => $shop->id,
                'payout_id' => $payout->id,
                'carrier_order_code' => $line['code'],
                'cod_amount' => $line['cod'],
                'fee_amount' => $line['fee'],
            ], $chunk));
        }

        $this->linkLines($payout, $actor);

        return $payout;
    }

    public function recordBankAmount(Payout $payout, ?int $amount, User $actor): Payout
    {
        $payout = Payout::query()->lockForUpdate()->findOrFail($payout->id);

        // Đã khớp thì các đơn đã được coi là nhận tiền, không sửa lại được nữa.
        if ($payout->status === PayoutStatus::Matched) {
            throw new PayoutFileException('Đợt tiền này đã khớp với ngân hàng, không sửa được nữa.');
        }

        $payout->update([
            'bank_received_amount' => $amount,
            'status' => match (true) {
                $amount === null => PayoutStatus::WaitingBank,
                $amount === $payout->expectedBankAmount() => PayoutStatus::Matched,
                default => PayoutStatus::Mismatched,
            },
        ]);

        if ($payout->status === PayoutStatus::Matched) {
            // Có thể đơn mới được nhập sau khi tải file, nên nối lại trước.
            $this->linkLines($payout, $actor);
            $this->markShipmentsPaid($payout, $actor);
        }

        $this->detector->checkPayout($payout);

        return $payout;
    }

    /** Nối các dòng chưa có đơn với vận đơn cùng mã, và cộng tiền COD đã nhận. */
    private function linkLines(Payout $payout, User $actor): void
    {
        $lines = $payout->lines()->whereNull('shipment_id')->get()->keyBy('carrier_order_code');

        $shipments = Shipment::query()
            ->whereIn('carrier_order_code', $lines->keys()->map(strval(...)))
            ->orderBy('id')
            ->lockForUpdate()
            ->get();

        foreach ($shipments as $shipment) {
            $line = $lines[$shipment->carrier_order_code];
            $line->update(['shipment_id' => $shipment->id]);

            // Một đơn có thể nằm trong nhiều đợt, nên cộng tất cả các dòng.
            $received = (int) PayoutLine::where('shipment_id', $shipment->id)->sum('cod_amount');
            $shipment->recordEvent('payout_line', $shipment->actual_cod, $line->cod_amount, 'payout', actor: $actor);
            $shipment->update(['actual_cod' => $received]);

            ShipmentChanged::dispatch($shipment);
        }
    }

    private function markShipmentsPaid(Payout $payout, User $actor): void
    {
        /** @var Collection<int, Shipment> $shipments */
        $shipments = Shipment::query()
            ->whereIn('id', $payout->lines()->where('cod_amount', '>', 0)->whereNotNull('shipment_id')->select('shipment_id'))
            ->where('cod_status', '!=', CodStatus::Reconciled)
            ->orderBy('id')
            ->lockForUpdate()
            ->get();

        foreach ($shipments as $shipment) {
            $shipment->recordEvent('bank_confirmed', $shipment->cod_status->value, 'reconciled', 'payout', actor: $actor);
            $shipment->update(['cod_status' => CodStatus::Reconciled]);

            ShipmentChanged::dispatch($shipment);
        }
    }
}

<?php

namespace App\Carriers;

use App\Models\CarrierAccount;
use Carbon\CarbonImmutable;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;

class GhnGateway implements CarrierGateway
{
    public function fetchShipment(CarrierAccount $account, string $orderCode): CarrierUpdate
    {
        $detail = $this->get($account, 'detail', $orderCode);
        $fee = (int) data_get($this->get($account, 'soc', $orderCode), 'detail.total', 0);
        $status = (string) ($detail['status'] ?? '');
        $isTransferred = (bool) ($detail['is_cod_transferred'] ?? false);

        return new CarrierUpdate(
            orderCode: $orderCode,
            occurredAt: CarbonImmutable::now('UTC'),
            clientOrderCode: $this->text($detail['client_order_code'] ?? null),
            carrierStatus: $status ?: null,
            status: GhnStatus::group($status),
            statusAt: $this->lastTimeOf($status, $detail['log'] ?? null),
            cod: max(0, (int) ($detail['cod_amount'] ?? 0)),
            codCollected: (bool) ($detail['is_cod_collected'] ?? false),
            codTransferredAt: $isTransferred
                ? ($this->time($detail['cod_transfer_date'] ?? null) ?? CarbonImmutable::now('UTC'))
                : null,
            fee: $fee > 0 ? $fee : null,
            weight: ((int) ($detail['weight'] ?? 0)) ?: null,
            buyerName: $this->text($detail['to_name'] ?? null),
            buyerPhone: $this->text($detail['to_phone'] ?? null),
        );
    }

    public function parseWebhook(array $payload): CarrierUpdate
    {
        $type = $payload['Type'] ?? '';
        $status = (string) ($payload['Status'] ?? '');
        $fee = (int) ($payload['TotalFee'] ?? 0);
        $changesCod = in_array($type, ['create', 'update_cod'], true);
        $changesWeight = in_array($type, ['create', 'update_weight'], true);

        return new CarrierUpdate(
            orderCode: $payload['OrderCode'],
            occurredAt: CarbonImmutable::parse($payload['Time'])->utc(),
            isCreation: $type === 'create',
            clientOrderCode: $this->text($payload['ClientOrderCode'] ?? null),
            carrierStatus: $status ?: null,
            status: GhnStatus::group($status),
            // GHN gửi 0 cho những trường không liên quan, nên chỉ tin COD ở đúng loại tin.
            cod: $changesCod ? max(0, (int) ($payload['CODAmount'] ?? 0)) : null,
            codTransferredAt: $this->time($payload['CODTransferDate'] ?? null),
            // TotalFee = 0 nghĩa là "chưa biết", không phải miễn phí.
            fee: $fee > 0 ? $fee : null,
            weight: $changesWeight ? ((int) ($payload['Weight'] ?? 0)) ?: null : null,
            reason: $this->text($payload['Reason'] ?? null),
        );
    }

    /** @return array<string, mixed> */
    private function get(CarrierAccount $account, string $endpoint, string $orderCode): array
    {
        try {
            $response = Http::baseUrl(config("services.ghn.{$account->environment}"))
                ->withHeaders(['Token' => $account->token, 'ShopId' => $account->carrier_shop_id])
                ->timeout(config('services.ghn.timeout'))
                ->acceptJson()
                ->get("/v2/shipping-order/{$endpoint}", ['order_code' => $orderCode]);
        } catch (ConnectionException) {
            throw new CarrierException('Không kết nối được GHN. Hãy thử lại sau.');
        }

        if (in_array($response->status(), [401, 403], true)) {
            throw new CarrierException('GHN từ chối token. Hãy kiểm tra lại trong Cài đặt.', tokenRejected: true);
        }

        $data = $response->json('data');

        if ($response->failed() || ! is_array($data)) {
            throw new CarrierException("GHN không trả về đơn {$orderCode} (mã {$response->status()}).");
        }

        return $data;
    }

    private function text(mixed $value): ?string
    {
        return is_string($value) && trim($value) !== '' ? trim($value) : null;
    }

    /** GHN dùng 0001-01-01T00:00:00Z để nói "chưa có ngày". */
    private function time(mixed $value): ?CarbonImmutable
    {
        if (! is_string($value) || $value === '' || str_starts_with($value, '0001-')) {
            return null;
        }

        return CarbonImmutable::parse($value)->utc();
    }

    /** Tìm trong nhật ký của GHN lần cuối đơn chuyển sang trạng thái này, nếu GHN có gửi. */
    private function lastTimeOf(string $status, mixed $log): ?CarbonImmutable
    {
        $entry = collect(is_array($log) ? $log : [])->where('status', $status)->last();

        return $this->time($entry['updated_date'] ?? null);
    }
}

<?php

namespace App\Carriers;

use App\Models\CarrierAccount;
use Carbon\CarbonImmutable;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

class GhnGateway implements CarrierGateway
{
    public function fetchShipment(CarrierAccount $account, string $orderCode): CarrierUpdate
    {
        $detail = $this->get($account, 'detail', $orderCode);
        $fee = $this->totalFee($this->get($account, 'soc', $orderCode)['detail'] ?? []);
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

    public function provinces(CarrierAccount $account): array
    {
        return $this->places($account, 'province/all', ['offset' => 0, 'limit' => 200]);
    }

    public function wards(CarrierAccount $account, int $provinceId): array
    {
        return $this->places($account, 'ward/all-by-province-id', [
            'province_id' => $provinceId, 'offset' => 0, 'limit' => 200,
        ]);
    }

    public function quoteFee(CarrierAccount $account, NewShipment $shipment): int
    {
        $response = $this->send($account, 'POST', '/v2/shipping-order/preview', $this->orderBody($shipment));

        return (int) ($this->acceptedData($response)['total_fee'] ?? 0);
    }

    public function createShipment(CarrierAccount $account, NewShipment $shipment): CarrierUpdate
    {
        $lost = new CarrierException(
            'Chưa rõ GHN đã tạo đơn hay chưa. Hãy bấm "Thử lại", đơn sẽ không bị tạo hai lần.', outcomeUnknown: true,
        );

        try {
            $response = $this->client($account)
                ->timeout(config('services.ghn.create_timeout'))
                ->post('/v2/shipping-order/create', [
                    ...$this->orderBody($shipment),
                    'client_order_code' => $shipment->code,
                ]);
        } catch (ConnectionException) {
            throw $lost;
        }

        $orderCode = $response->json('data.order_code');

        // Lỗi 5xx, hoặc trả lời "thành công" mà không có mã đơn: đều không biết chắc đơn đã có chưa.
        if ($response->serverError() || ($response->successful() && ! is_string($orderCode))) {
            throw $lost;
        }

        $data = $this->acceptedData($response);
        $fee = (int) ($data['total_fee'] ?? 0);

        return new CarrierUpdate(
            orderCode: $orderCode,
            occurredAt: CarbonImmutable::now('UTC'),
            isCreation: true,
            clientOrderCode: $shipment->code,
            carrierStatus: 'ready_to_pick',
            status: GhnStatus::group('ready_to_pick'),
            cod: $shipment->cod,
            fee: $fee > 0 ? $fee : null,
            weight: $shipment->weight,
            buyerName: $shipment->buyerName,
            buyerPhone: $shipment->buyerPhone,
        );
    }

    public function findOrderCode(CarrierAccount $account, string $clientOrderCode): ?string
    {
        $response = $this->send($account, 'GET', '/v2/shipping-order/detail-by-client-code', [
            'client_order_code' => $clientOrderCode,
        ]);

        // GHN trả 400 hoặc 404 khi không có đơn nào mang mã này.
        if (in_array($response->status(), [400, 404], true)) {
            return null;
        }

        return $this->text($this->acceptedData($response)['order_code'] ?? null);
    }

    /** @return array<string, mixed> */
    private function get(CarrierAccount $account, string $endpoint, string $orderCode): array
    {
        $response = $this->send($account, 'GET', "/v2/shipping-order/{$endpoint}", ['order_code' => $orderCode]);
        $data = $response->json('data');

        if ($response->failed() || ! is_array($data)) {
            throw new CarrierException("GHN không trả về đơn {$orderCode} (mã {$response->status()}).");
        }

        return $data;
    }

    private function client(CarrierAccount $account): PendingRequest
    {
        return Http::baseUrl(config("services.ghn.{$account->environment}"))
            ->withHeaders(['Token' => $account->token, 'ShopId' => $account->carrier_shop_id])
            ->timeout(config('services.ghn.timeout'))
            ->acceptJson();
    }

    /** @param  array<string, mixed>  $data */
    private function send(CarrierAccount $account, string $method, string $path, array $data): Response
    {
        try {
            $response = $method === 'GET'
                ? $this->client($account)->get($path, $data)
                : $this->client($account)->post($path, $data);
        } catch (ConnectionException) {
            throw new CarrierException('Không kết nối được GHN. Hãy thử lại sau.');
        }

        $this->rejectBadToken($response);

        return $response;
    }

    private function rejectBadToken(Response $response): void
    {
        if (in_array($response->status(), [401, 403], true)) {
            throw new CarrierException('GHN từ chối token. Hãy kiểm tra lại trong Cài đặt.', tokenRejected: true);
        }
    }

    /**
     * Lấy phần data, hoặc đổi lỗi của GHN sang câu dễ hiểu.
     * Không chép trường "message" của GHN, vì trong đó có thể có thông tin người mua.
     * Trường "code_message_value" là câu có sẵn cho từng mã lỗi, nên hiện được.
     *
     * @return array<string, mixed>
     */
    private function acceptedData(Response $response): array
    {
        $this->rejectBadToken($response);
        $data = $response->json('data');

        if ($response->successful() && is_array($data)) {
            return $data;
        }

        $code = $response->json('code_message');
        $explanation = $this->text($response->json('code_message_value'));

        Log::warning('GHN refused a request', ['status' => $response->status(), 'code' => $code]);

        throw new CarrierException(match (true) {
            $code === 'PHONE_INVALID' => 'GHN báo số điện thoại không đúng.',
            $code === 'FROM_ADDRESS_CONVERT_FAIL' => 'Shop trên GHN chưa có địa chỉ lấy hàng, hoặc địa chỉ đó không hợp lệ. Hãy cập nhật địa chỉ shop trên trang của GHN rồi thử lại.',
            $code === 'CLIENT_NOT_OWNER_OF_SHOP' => 'Token này không thuộc mã shop GHN đang dùng. Hãy kiểm tra lại trong Cài đặt.',
            in_array($code, ['ROUTE_NOT_FOUND_SERVICE', 'SERVICE_NOT_FOUND_CONFIG_FEE'], true)
                || str_contains((string) $response->json('message'), 'route not found') => 'GHN chưa giao được tới địa chỉ này.',
            $response->clientError() && $explanation !== null => 'GHN không nhận đơn này: '.Str::limit($explanation, 180),
            $response->clientError() => "GHN không nhận thông tin này (mã {$response->status()}). Hãy kiểm tra lại số điện thoại, địa chỉ, cân nặng và COD.",
            default => 'GHN đang gặp lỗi. Hãy thử lại sau.',
        });
    }

    /** @return array<string, mixed> */
    private function orderBody(NewShipment $shipment): array
    {
        return [
            'to_name' => $shipment->buyerName,
            'to_phone' => $shipment->buyerPhone,
            'to_address' => "{$shipment->address}, {$shipment->ward}, {$shipment->province}",
            'to_ward_name' => $shipment->ward,
            'to_province_name' => $shipment->province,
            // Từ 1/7/2025 địa chỉ chỉ còn phường/xã và tỉnh/thành, không còn quận/huyện.
            'is_new_to_address' => true,
            'content' => $shipment->content,
            'weight' => $shipment->weight,
            'length' => $shipment->length,
            'width' => $shipment->width,
            'height' => $shipment->height,
            'cod_amount' => $shipment->cod,
            // 2 là hàng nhẹ, dưới 20 kg.
            'service_type_id' => 2,
            'payment_type_id' => $shipment->buyerPaysFee ? 2 : 1,
            'required_note' => match ($shipment->inspection) {
                'none' => 'KHONGCHOXEMHANG',
                'look' => 'CHOXEMHANGKHONGTHU',
                'try' => 'CHOTHUHANG',
            },
            'note' => $shipment->note ?? '',
        ];
    }

    /**
     * Danh mục địa chỉ hiếm khi đổi, nên nhớ lại một ngày.
     *
     * @param  array<string, int>  $query
     * @return list<array{id: int, name: string}>
     */
    private function places(CarrierAccount $account, string $path, array $query): array
    {
        $key = "ghn.{$account->environment}.{$path}.".($query['province_id'] ?? 0);

        return Cache::remember($key, now()->addDay(), function () use ($account, $path, $query): array {
            $data = $this->acceptedData($this->send($account, 'GET', "/v3/master-data/{$path}", $query));

            return collect($data)
                ->where('status', 1)
                ->map(fn (array $place) => ['id' => (int) $place['_id'], 'name' => (string) $place['name']])
                ->sortBy('name', SORT_NATURAL)
                ->values()
                ->all();
        });
    }

    /**
     * GHN có lúc bỏ trống "total" dù các khoản phí vẫn có, nên khi thiếu thì tự cộng.
     *
     * @param  array<string, int>  $fees
     */
    private function totalFee(array $fees): int
    {
        return (int) ($fees['total'] ?? 0) ?: (int) array_sum($fees);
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

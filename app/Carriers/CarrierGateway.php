<?php

namespace App\Carriers;

use App\Models\CarrierAccount;

/** Thêm hãng mới là viết thêm một lớp tuân theo interface này. */
interface CarrierGateway
{
    /** @throws CarrierException */
    public function fetchShipment(CarrierAccount $account, string $orderCode): CarrierUpdate;

    /** @param  array<string, mixed>  $payload */
    public function parseWebhook(array $payload): CarrierUpdate;

    /**
     * @return list<array{id: int, name: string}>
     *
     * @throws CarrierException
     */
    public function provinces(CarrierAccount $account): array;

    /**
     * @return list<array{id: int, name: string}>
     *
     * @throws CarrierException
     */
    public function wards(CarrierAccount $account, int $provinceId): array;

    /**
     * Hỏi phí trước, không tạo đơn.
     *
     * @return int phí ship, tính bằng đồng
     *
     * @throws CarrierException
     */
    public function quoteFee(CarrierAccount $account, NewShipment $shipment): int;

    /**
     * Tạo đơn thật bên hãng. Gọi lại với cùng mã đơn thì hãng trả về đơn cũ.
     *
     * @throws CarrierException
     */
    public function createShipment(CarrierAccount $account, NewShipment $shipment): CarrierUpdate;

    /**
     * Mã vận đơn của đơn mang mã này, null nếu hãng chưa có.
     *
     * @throws CarrierException
     */
    public function findOrderCode(CarrierAccount $account, string $clientOrderCode): ?string;
}

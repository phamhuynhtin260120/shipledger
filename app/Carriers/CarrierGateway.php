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
}

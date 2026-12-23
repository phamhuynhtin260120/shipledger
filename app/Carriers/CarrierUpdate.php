<?php

namespace App\Carriers;

use App\Enums\ShipmentStatus;
use Carbon\CarbonImmutable;

/**
 * Tin từ hãng, đã dịch sang ngôn ngữ của ShipLedger.
 * Giá trị null nghĩa là "tin này không nói gì về chuyện đó".
 */
readonly class CarrierUpdate
{
    public function __construct(
        public string $orderCode,
        public CarbonImmutable $occurredAt,
        public bool $isCreation = false,
        public ?string $clientOrderCode = null,
        public ?string $carrierStatus = null,
        public ?ShipmentStatus $status = null,
        public ?CarbonImmutable $statusAt = null,
        public ?int $cod = null,
        public bool $codCollected = false,
        public ?CarbonImmutable $codTransferredAt = null,
        public ?int $fee = null,
        public ?int $weight = null,
        public ?string $buyerName = null,
        public ?string $buyerPhone = null,
        public ?string $reason = null,
    ) {}
}

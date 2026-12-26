<?php

namespace App\Carriers;

/** Một đơn shop muốn gửi, chưa theo cách gọi của hãng nào. Tiền tính bằng đồng, nặng bằng gram, dài bằng cm. */
readonly class NewShipment
{
    public function __construct(
        public string $code,
        public string $buyerName,
        public string $buyerPhone,
        public string $address,
        public string $ward,
        public string $province,
        public string $content,
        public float $weight,
        public float $length,
        public float $width,
        public float $height,
        public int $cod,
        public bool $buyerPaysFee,
        public string $inspection,
        public ?string $note = null,
    ) {}

    /** @param  array<string, mixed>  $data  dữ liệu đã qua kiểm tra của ShipmentRequestController */
    public static function fromArray(array $data): self
    {
        return new self(
            code: $data['code'] ?? '',
            buyerName: $data['buyer_name'],
            buyerPhone: $data['buyer_phone'],
            address: $data['address'],
            ward: $data['ward'],
            province: $data['province'],
            content: $data['content'],
            weight: $data['weight'],
            length: $data['length'],
            width: $data['width'],
            height: $data['height'],
            cod: $data['cod'],
            buyerPaysFee: $data['fee_payer'] === 'buyer',
            inspection: $data['inspection'],
            note: $data['note'] ?? null,
        );
    }
}

<?php

namespace App\Models;

use App\Enums\ShipmentRequestStatus;
use Illuminate\Database\Eloquent\Attributes\Unguarded;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Chỉ ShipmentCreator ghi vào bảng này, nên không cần $fillable. */
#[Unguarded]
class ShipmentRequest extends Model
{
    /** Gửi quá lâu mà chưa có kết quả thì coi như đã đứt giữa chừng. */
    private const int STUCK_AFTER_SECONDS = 60;

    /** @return BelongsTo<Shop, $this> */
    public function shop(): BelongsTo
    {
        return $this->belongsTo(Shop::class);
    }

    /** @return BelongsTo<CarrierAccount, $this> */
    public function carrierAccount(): BelongsTo
    {
        return $this->belongsTo(CarrierAccount::class);
    }

    public function canRetry(): bool
    {
        return $this->status === ShipmentRequestStatus::Unknown
            || ($this->status === ShipmentRequestStatus::Sending
                && $this->sent_at->lt(now()->subSeconds(self::STUCK_AFTER_SECONDS)));
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'payload' => 'array',
            'status' => ShipmentRequestStatus::class,
            'sent_at' => 'datetime',
        ];
    }
}

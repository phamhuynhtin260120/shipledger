<?php

namespace App\Models;

use App\Enums\CodStatus;
use App\Enums\ReturnStatus;
use App\Enums\ShipmentStatus;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Attributes\Unguarded;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Không controller nào đổ thẳng dữ liệu người dùng vào bảng này, nên không cần $fillable. */
#[Unguarded]
class Shipment extends Model
{
    protected $attributes = [
        'status' => 'waiting_pickup',
        'cod_due' => 0,
        'cod_status' => 'none',
        'return_status' => 'none',
    ];

    /** @return BelongsTo<Shop, $this> */
    public function shop(): BelongsTo
    {
        return $this->belongsTo(Shop::class);
    }

    /** @return BelongsTo<Order, $this> */
    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    /** @return BelongsTo<CarrierAccount, $this> */
    public function carrierAccount(): BelongsTo
    {
        return $this->belongsTo(CarrierAccount::class);
    }

    /** @return HasMany<ShipmentEvent, $this> */
    public function events(): HasMany
    {
        return $this->hasMany(ShipmentEvent::class);
    }

    /** @return HasMany<LossCase, $this> */
    public function cases(): HasMany
    {
        return $this->hasMany(LossCase::class);
    }

    /** Số COD hãng phải trả cho shop. Đơn hoàn hoặc hủy thì không thu được tiền của ai. */
    public function codOwed(): int
    {
        $isUnsold = in_array($this->status, [ShipmentStatus::Returned, ShipmentStatus::Cancelled], true);

        return $isUnsold ? 0 : $this->cod_due;
    }

    public function goodsCost(): ?int
    {
        return $this->order->goods_cost ?? $this->carrierAccount->default_goods_cost;
    }

    /** Ghi thêm một dòng lịch sử. */
    public function recordEvent(
        string $type,
        string|int|null $old,
        string|int|null $new,
        string $source,
        ?CarbonInterface $occurredAt = null,
        ?string $note = null,
        ?User $actor = null,
    ): void {
        $this->events()->create([
            'shop_id' => $this->shop_id,
            'actor_id' => $actor?->id,
            'type' => $type,
            'old_value' => $old,
            'new_value' => $new,
            'source' => $source,
            'note' => $note,
            'occurred_at' => $occurredAt ?? now(),
        ]);
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'status' => ShipmentStatus::class,
            'cod_status' => CodStatus::class,
            'return_status' => ReturnStatus::class,
            'status_at' => 'datetime',
            'posted_at' => 'datetime',
            'delivered_at' => 'datetime',
            'returned_at' => 'datetime',
            'cod_at' => 'datetime',
            'cod_transferred_at' => 'datetime',
            'fee_at' => 'datetime',
            'weight_at' => 'datetime',
        ];
    }
}

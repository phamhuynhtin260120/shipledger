<?php

namespace App\Models;

use App\Enums\PayoutStatus;
use Illuminate\Database\Eloquent\Attributes\Unguarded;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Một đợt hãng chuyển tiền COD, tạo từ một file đối soát. */
#[Unguarded]
class Payout extends Model
{
    protected $attributes = ['status' => 'waiting_bank', 'transfer_fee' => 0];

    /** @return BelongsTo<Shop, $this> */
    public function shop(): BelongsTo
    {
        return $this->belongsTo(Shop::class);
    }

    /** @return HasMany<PayoutLine, $this> */
    public function lines(): HasMany
    {
        return $this->hasMany(PayoutLine::class);
    }

    /** @return HasMany<LossCase, $this> */
    public function cases(): HasMany
    {
        return $this->hasMany(LossCase::class);
    }

    /** Số tiền đáng lẽ phải vào ngân hàng. */
    public function expectedBankAmount(): int
    {
        return max(0, $this->total_cod - $this->total_fee - $this->transfer_fee);
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['status' => PayoutStatus::class, 'paid_on' => 'date:Y-m-d'];
    }
}

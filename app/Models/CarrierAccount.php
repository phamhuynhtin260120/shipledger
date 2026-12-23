<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'environment', 'carrier_shop_id', 'token', 'webhook_key_hash',
    'webhook_secret_hash', 'default_goods_cost', 'token_rejected_at',
])]
#[Hidden(['token', 'webhook_key_hash', 'webhook_secret_hash'])]
class CarrierAccount extends Model
{
    /** @return BelongsTo<Shop, $this> */
    public function shop(): BelongsTo
    {
        return $this->belongsTo(Shop::class);
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'token' => 'encrypted',
            'default_goods_cost' => 'integer',
            'token_rejected_at' => 'datetime',
        ];
    }
}

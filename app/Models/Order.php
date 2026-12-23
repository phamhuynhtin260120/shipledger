<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

#[Fillable(['code', 'buyer_name', 'buyer_phone', 'goods_cost'])]
class Order extends Model
{
    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['goods_cost' => 'integer'];
    }
}

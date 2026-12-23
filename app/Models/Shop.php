<?php

namespace App\Models;

use Database\Factories\ShopFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['name', 'timezone', 'rule_settings'])]
class Shop extends Model
{
    /** @use HasFactory<ShopFactory> */
    use HasFactory;

    /** Mức mặc định của các luật. Shop chỉnh thì ghi đè trong rule_settings. */
    public const array DEFAULT_RULES = [
        'l1_days' => 3,
        'l3_tolerance' => 2000,
        'l4_days' => 2,
    ];

    protected $attributes = [
        'timezone' => 'Asia/Ho_Chi_Minh',
        'rule_settings' => '{}',
    ];

    /** @return HasMany<ShopMember, $this> */
    public function members(): HasMany
    {
        return $this->hasMany(ShopMember::class);
    }

    /** @return HasMany<Order, $this> */
    public function orders(): HasMany
    {
        return $this->hasMany(Order::class);
    }

    public function rule(string $name): int
    {
        return $this->rules()[$name];
    }

    /** @return array<string, int> */
    public function rules(): array
    {
        return array_merge(self::DEFAULT_RULES, $this->rule_settings);
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['rule_settings' => 'array'];
    }
}

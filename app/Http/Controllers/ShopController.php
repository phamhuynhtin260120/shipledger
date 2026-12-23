<?php

namespace App\Http\Controllers;

use App\Enums\Role;
use App\Models\Shop;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class ShopController extends Controller
{
    public function store(Request $request): JsonResponse
    {
        $data = $request->validate(['name' => ['required', 'string', 'max:120']]);

        // Shop và chủ shop phải cùng được tạo, hoặc không tạo gì cả.
        $shop = DB::transaction(function () use ($data, $request): Shop {
            $shop = Shop::create($data);
            $shop->members()->create(['user_id' => $request->user()->id, 'role' => Role::Owner]);

            return $shop;
        });

        return response()->json(['id' => $shop->id, 'name' => $shop->name, 'role' => Role::Owner], 201);
    }

    public function show(Shop $shop): JsonResponse
    {
        return response()->json([
            'id' => $shop->id,
            'name' => $shop->name,
            'timezone' => $shop->timezone,
            'rules' => $shop->rules(),
        ]);
    }

    public function update(Request $request, Shop $shop): JsonResponse
    {
        $data = $request->validate([
            'name' => ['sometimes', 'required', 'string', 'max:120'],
            'rules' => ['sometimes', 'array:l1_days,l3_tolerance,l4_days'],
            'rules.l1_days' => ['sometimes', 'integer', 'between:0,60'],
            'rules.l3_tolerance' => ['sometimes', 'integer', 'between:0,1000000'],
            'rules.l4_days' => ['sometimes', 'integer', 'between:0,60'],
        ]);

        $shop->update([
            'name' => $data['name'] ?? $shop->name,
            'rule_settings' => array_map('intval', $data['rules'] ?? []) + $shop->rule_settings,
        ]);

        return $this->show($shop);
    }
}

<?php

namespace App\Http\Controllers;

use App\Models\CarrierAccount;
use App\Models\Shop;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class CarrierAccountController extends Controller
{
    public function show(Shop $shop): JsonResponse
    {
        return response()->json(['account' => $this->present($shop->ghnAccount)]);
    }

    public function update(Request $request, Shop $shop): JsonResponse
    {
        $account = $shop->ghnAccount;

        $data = $request->validate([
            'environment' => ['required', 'in:staging,production'],
            'carrier_shop_id' => ['required', 'string', 'regex:/^\d+$/', 'max:50'],
            'token' => [Rule::requiredIf($account === null), 'nullable', 'string', 'max:255'],
            'default_goods_cost' => ['nullable', 'integer', 'min:0', 'max:1000000000'],
            'rotate_webhook' => ['boolean'],
        ]);

        $attributes = [
            'environment' => $data['environment'],
            'carrier_shop_id' => $data['carrier_shop_id'],
            'default_goods_cost' => $data['default_goods_cost'] ?? null,
        ];

        // Ô token để trống nghĩa là giữ token cũ. Ta không bao giờ hiện lại token.
        if (! empty($data['token'])) {
            $attributes += ['token' => $data['token'], 'token_rejected_at' => null];
        }

        $webhook = null;

        if ($account === null || $request->boolean('rotate_webhook')) {
            [$key, $secret] = [Str::random(40), Str::random(40)];
            $attributes += [
                'webhook_key_hash' => hash('sha256', $key),
                'webhook_secret_hash' => hash('sha256', $secret),
            ];

            // Chỉ lưu bản băm, nên đây là lần duy nhất người dùng thấy hai giá trị này.
            $webhook = [
                'url' => url("/webhooks/ghn/{$key}"),
                'header' => GhnWebhookController::SECRET_HEADER,
                'secret' => $secret,
            ];
        }

        $account = $shop->ghnAccount()->updateOrCreate(['shop_id' => $shop->id], $attributes);

        return response()->json(['account' => $this->present($account), 'webhook' => $webhook]);
    }

    /** @return array<string, mixed>|null */
    private function present(?CarrierAccount $account): ?array
    {
        return $account === null ? null : [
            'environment' => $account->environment,
            'carrier_shop_id' => $account->carrier_shop_id,
            'default_goods_cost' => $account->default_goods_cost,
            'token_rejected' => $account->token_rejected_at !== null,
        ];
    }
}

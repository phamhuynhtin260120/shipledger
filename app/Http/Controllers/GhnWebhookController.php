<?php

namespace App\Http\Controllers;

use App\Jobs\ProcessWebhook;
use App\Models\CarrierAccount;
use App\Models\WebhookMessage;
use App\Tenancy\ShopContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Nhận tin từ GHN: kiểm tra, cất bản thô, trả lời ngay. Việc xử lý để cho worker.
 *
 * GHN bỏ luôn tin khi nhận mã 4xx, và gửi lại khi nhận 5xx. Vì vậy 4xx chỉ dành cho
 * tin chắc chắn sai; lỗi phía ta cứ để Laravel trả 500.
 */
class GhnWebhookController extends Controller
{
    public const string SECRET_HEADER = 'X-ShipLedger-Secret';

    public function __invoke(Request $request, string $key, ShopContext $context): JsonResponse
    {
        $account = $this->findAccount($key);
        abort_if($account === null, 404);

        $secretHash = hash('sha256', (string) $request->header(self::SECRET_HEADER));
        abort_unless(hash_equals($account->webhook_secret_hash, $secretHash), 401);

        $payload = $request->validate([
            'OrderCode' => ['required', 'string', 'max:50'],
            'Type' => ['required', 'string', 'max:50'],
            'Time' => ['required', 'date', 'max:50'],
            'ClientOrderCode' => ['nullable', 'string', 'max:100'],
            'Status' => ['nullable', 'string', 'max:50'],
            'Reason' => ['nullable', 'string', 'max:255'],
            'ShopID' => ['nullable', 'integer'],
            'ReasonCode' => ['nullable'],
            'CODAmount' => ['nullable', 'numeric'],
            'CODTransferDate' => ['nullable', 'date'],
            'Weight' => ['nullable', 'numeric'],
            'ConvertedWeight' => ['nullable', 'numeric'],
            'PaymentType' => ['nullable'],
            'Fee' => ['nullable', 'array'],
            'TotalFee' => ['nullable', 'numeric'],
        ]);

        // Một tài khoản GHN có thể có nhiều shop. Tin của shop khác thì không nhận.
        $carrierShopId = (string) ($payload['ShopID'] ?? '');
        abort_if(! in_array($carrierShopId, ['', '0', $account->carrier_shop_id], true), 422);

        $context->run($account->shop, function () use ($account, $payload): void {
            $message = [
                'shop_id' => $account->shop_id,
                'carrier_account_id' => $account->id,
                'dedupe_key' => "{$payload['OrderCode']}|{$payload['Type']}|{$payload['Time']}",
                'payload' => json_encode($payload, JSON_THROW_ON_ERROR),
            ];

            // GHN có thể gửi một tin nhiều lần. Trùng khóa thì PostgreSQL bỏ qua, không báo lỗi.
            if (WebhookMessage::insertOrIgnore($message) === 0) {
                return;
            }

            $id = WebhookMessage::query()
                ->where('carrier_account_id', $account->id)
                ->where('dedupe_key', $message['dedupe_key'])
                ->value('id');

            // Hàng đợi nằm cùng database, nên "cất tin" và "giao việc" cùng thành công hoặc cùng hủy.
            ProcessWebhook::dispatch($account->shop_id, $id);
        });

        return response()->json(['status' => 'received']);
    }

    private function findAccount(string $key): ?CarrierAccount
    {
        return DB::transaction(function () use ($key): ?CarrierAccount {
            $keyHash = hash('sha256', $key);
            DB::select("select set_config('app.webhook_key_hash', ?, true)", [$keyHash]);

            $account = CarrierAccount::where('webhook_key_hash', $keyHash)->first();
            DB::select("select set_config('app.webhook_key_hash', '', true)");

            return $account;
        });
    }
}

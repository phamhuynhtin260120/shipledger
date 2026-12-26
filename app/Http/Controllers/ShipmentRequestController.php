<?php

namespace App\Http\Controllers;

use App\Carriers\CarrierException;
use App\Carriers\CarrierGateway;
use App\Carriers\NewShipment;
use App\Enums\ShipmentRequestStatus;
use App\Models\CarrierAccount;
use App\Models\ShipmentRequest;
use App\Models\Shop;
use App\Shipments\ShipmentCreator;
use App\Tenancy\ShopContext;
use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

/** Tạo đơn mới bên GHN ngay từ ShipLedger. Trừ index, các việc ở đây chạy ngoài ShopContext. */
class ShipmentRequestController extends Controller
{
    public function __construct(private ShopContext $context, private CarrierGateway $gateway) {}

    /** Các đơn đã gửi mà chưa rõ kết quả. */
    public function index(Shop $shop): JsonResponse
    {
        $requests = $shop->shipmentRequests()
            ->whereIn('status', [ShipmentRequestStatus::Sending, ShipmentRequestStatus::Unknown])
            ->oldest('id')
            ->get()
            ->filter(fn (ShipmentRequest $request) => $request->canRetry());

        return response()->json(['data' => $requests->values()->map(fn (ShipmentRequest $request) => [
            'id' => $request->id,
            'code' => $request->code,
            'buyer_name' => $request->payload['buyer_name'],
            'cod' => $request->payload['cod'],
        ])]);
    }

    public function form(Shop $shop): JsonResponse
    {
        $account = $this->findAccount($shop);

        return response()->json([
            'environment' => $account?->environment,
            'default_goods_cost' => $account?->default_goods_cost,
            'provinces' => $account ? $this->ask(fn () => $this->gateway->provinces($account)) : [],
        ]);
    }

    public function wards(Shop $shop, string $provinceId): JsonResponse
    {
        $account = $this->account($shop);

        return response()->json(['wards' => $this->ask(fn () => $this->gateway->wards($account, (int) $provinceId))]);
    }

    public function quote(Request $request, Shop $shop): JsonResponse
    {
        $shipment = NewShipment::fromArray($this->validated($request));
        $account = $this->account($shop);

        return response()->json(['fee' => $this->ask(fn () => $this->gateway->quoteFee($account, $shipment))]);
    }

    public function store(Request $request, Shop $shop, ShipmentCreator $creator): JsonResponse
    {
        $id = $creator->create($shop, $request->user(), $this->validated($request));

        return response()->json(['data' => ['id' => $id]]);
    }

    public function retry(Shop $shop, string $requestId, ShipmentCreator $creator): JsonResponse
    {
        return response()->json(['data' => ['id' => $creator->retry($shop, (int) $requestId)]]);
    }

    /** @return array<string, mixed> */
    private function validated(Request $request): array
    {
        $size = ['required', 'integer', 'min:1', 'max:200'];

        return $request->validate([
            'code' => ['required', 'string', 'regex:/^[A-Za-z0-9_-]+$/', 'max:50'],
            'buyer_name' => ['required', 'string', 'max:255'],
            'buyer_phone' => ['required', 'string', 'regex:/^0\d{9,10}$/'],
            'address' => ['required', 'string', 'max:500'],
            'ward' => ['required', 'string', 'max:255'],
            'province' => ['required', 'string', 'max:255'],
            'content' => ['required', 'string', 'max:500'],
            'weight' => ['required', 'integer', 'min:1', 'max:19999'],
            'length' => $size,
            'width' => $size,
            'height' => $size,
            'cod' => ['required', 'integer', 'min:0', 'max:50000000'],
            'goods_cost' => ['nullable', 'integer', 'min:0', 'max:1000000000'],
            'fee_payer' => ['required', 'in:shop,buyer'],
            'inspection' => ['required', 'in:none,look,try'],
            'note' => ['nullable', 'string', 'max:500'],
        ], [
            'code.regex' => 'Mã đơn chỉ gồm chữ không dấu, số, dấu gạch.',
            'buyer_phone.regex' => 'Số điện thoại phải bắt đầu bằng 0 và có 10 hoặc 11 số.',
            'weight.max' => 'Chỉ tạo được đơn dưới 20 kg.',
            'cod.max' => 'COD không được quá 50.000.000đ.',
            'required' => 'Hãy điền đủ các ô bắt buộc.',
            'integer' => 'Chỉ nhập số nguyên.',
            'min' => 'Có ô nhập số quá nhỏ.',
            'max' => 'Có ô nhập quá dài hoặc quá lớn.',
        ]);
    }

    private function findAccount(Shop $shop): ?CarrierAccount
    {
        return $this->context->run($shop, fn () => $shop->ghnAccount);
    }

    private function account(Shop $shop): CarrierAccount
    {
        return $this->findAccount($shop)
            ?? throw ValidationException::withMessages(['shipment' => 'Shop chưa kết nối GHN.']);
    }

    /**
     * @template T
     *
     * @param  Closure(): T  $question
     * @return T
     */
    private function ask(Closure $question): mixed
    {
        try {
            return $question();
        } catch (CarrierException $e) {
            throw ValidationException::withMessages(['shipment' => $e->getMessage()]);
        }
    }
}

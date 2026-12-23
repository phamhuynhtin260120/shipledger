<?php

namespace App\Http\Controllers;

use App\Carriers\CarrierException;
use App\Carriers\CarrierGateway;
use App\Enums\ShipmentStatus;
use App\Events\ShipmentChanged;
use App\Http\Resources\ShipmentResource;
use App\Models\Shipment;
use App\Models\Shop;
use App\Models\User;
use App\Shipments\ShipmentRecorder;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class ShipmentController extends Controller
{
    public function index(Request $request, Shop $shop): AnonymousResourceCollection
    {
        $filters = $request->validate([
            'status' => ['nullable', Rule::enum(ShipmentStatus::class)],
            'search' => ['nullable', 'string', 'max:100'],
        ]);

        $shipments = $shop->shipments()
            ->with(['order', 'carrierAccount'])
            ->when($filters['status'] ?? null, fn ($query, $status) => $query->where('status', $status))
            ->when($filters['search'] ?? null, fn ($query, $search) => $query->where(fn ($match) => $match
                ->where('carrier_order_code', $search)
                ->orWhereHas('order', fn ($order) => $order->where('code', $search)->orWhere('buyer_phone', $search))))
            ->latest('id')
            ->paginate(20);

        return ShipmentResource::collection($shipments);
    }

    public function show(Shop $shop, Shipment $shipment): ShipmentResource
    {
        return new ShipmentResource($shipment->load([
            'order',
            'carrierAccount',
            'cases' => fn ($cases) => $cases->orderBy('id'),
            'events' => fn ($events) => $events->with('actor')->orderBy('occurred_at')->orderBy('id'),
        ]));
    }

    /** Nhập một đơn đã có sẵn bên GHN bằng mã vận đơn. */
    public function import(
        Request $request,
        Shop $shop,
        CarrierGateway $gateway,
        ShipmentRecorder $recorder,
    ): ShipmentResource {
        $data = $request->validate([
            'carrier_order_code' => ['required', 'string', 'regex:/^[A-Za-z0-9_-]+$/', 'max:50'],
            'goods_cost' => ['nullable', 'integer', 'min:0', 'max:1000000000'],
        ]);

        $account = $shop->ghnAccount
            ?? throw ValidationException::withMessages(['carrier_order_code' => 'Shop chưa kết nối GHN.']);

        try {
            $update = $gateway->fetchShipment($account, $data['carrier_order_code']);
        } catch (CarrierException $e) {
            throw ValidationException::withMessages(['carrier_order_code' => $e->getMessage()]);
        }

        $shipment = $recorder->apply($account, $update, 'import');

        if (isset($data['goods_cost'])) {
            $this->changeGoodsCost($shipment, $data['goods_cost'], $request->user());
        }

        return $this->show($shop, $shipment->refresh());
    }

    public function update(Request $request, Shop $shop, Shipment $shipment): ShipmentResource
    {
        $data = $request->validate(['goods_cost' => ['required', 'integer', 'min:0', 'max:1000000000']]);

        $this->changeGoodsCost($shipment, $data['goods_cost'], $request->user());

        return $this->show($shop, $shipment->refresh());
    }

    private function changeGoodsCost(Shipment $shipment, int $goodsCost, User $actor): void
    {
        $shipment->recordEvent('goods_cost', $shipment->order->goods_cost, $goodsCost, 'user', actor: $actor);
        $shipment->order->update(['goods_cost' => $goodsCost]);

        ShipmentChanged::dispatch($shipment);
    }
}

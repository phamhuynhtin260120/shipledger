<?php

namespace App\Http\Controllers;

use App\Enums\ReturnStatus;
use App\Enums\ShipmentStatus;
use App\Events\ShipmentChanged;
use App\Models\ReturnReceipt;
use App\Models\Shipment;
use App\Models\Shop;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

/** Kho dùng trang này, nên câu trả lời không có tiền và không có dữ liệu người mua. */
class ReturnController extends Controller
{
    private const array WAITING = [ReturnStatus::Awaiting, ReturnStatus::Missing];

    public function index(Request $request, Shop $shop): JsonResponse
    {
        $search = $request->validate(['search' => ['nullable', 'string', 'max:100']])['search'] ?? null;

        $page = $shop->shipments()
            ->with('order')
            ->whereIn('return_status', self::WAITING)
            ->when($search, fn ($query) => $query->where(fn ($match) => $match
                ->where('carrier_order_code', $search)
                ->orWhereHas('order', fn ($order) => $order->where('code', $search))))
            ->orderBy('returned_at')
            ->orderBy('id')
            ->paginate(20)
            ->through(fn (Shipment $shipment) => [
                'id' => $shipment->id,
                'order_code' => $shipment->order->code,
                'carrier_order_code' => $shipment->carrier_order_code,
                'status' => $shipment->status,
                'return_status' => $shipment->return_status,
                'returned_at' => $shipment->returned_at,
            ]);

        return response()->json([
            'data' => $page->items(),
            'meta' => [
                'current_page' => $page->currentPage(),
                'last_page' => $page->lastPage(),
                'total' => $page->total(),
            ],
        ]);
    }

    public function store(Request $request, Shop $shop): JsonResponse
    {
        $data = $request->validate([
            'shipment_id' => ['required', 'integer'],
            'condition' => ['required', 'in:intact,damaged,missing'],
            'note' => ['nullable', 'string', 'max:500'],
        ]);

        $shipment = $shop->shipments()->lockForUpdate()->findOrFail($data['shipment_id']);
        $condition = ReturnStatus::from($data['condition']);

        if (! in_array($shipment->return_status, self::WAITING, true)) {
            throw ValidationException::withMessages(['shipment_id' => 'Đơn này không chờ nhận hàng hoàn.']);
        }

        if ($condition === ReturnStatus::Missing && $shipment->status !== ShipmentStatus::Returned) {
            throw ValidationException::withMessages(['condition' => 'Hàng còn đang trên đường về, chưa thể báo thiếu.']);
        }

        ReturnReceipt::create([
            'shop_id' => $shop->id,
            'shipment_id' => $shipment->id,
            'received_by' => $request->user()->id,
            'condition' => $condition,
            'note' => $data['note'] ?? null,
        ]);

        $shipment->recordEvent(
            'return_confirmed',
            $shipment->return_status->value,
            $condition->value,
            'user',
            note: $data['note'] ?? null,
            actor: $request->user(),
        );
        $shipment->update(['return_status' => $condition]);

        ShipmentChanged::dispatch($shipment);

        return response()->json(['return_status' => $condition], 201);
    }
}

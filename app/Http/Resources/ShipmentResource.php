<?php

namespace App\Http\Resources;

use App\Models\Shipment;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin Shipment */
class ShipmentResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'carrier_order_code' => $this->carrier_order_code,
            'order_code' => $this->order->code,
            'buyer_name' => $this->order->buyer_name,
            'buyer_phone' => $this->order->buyer_phone,
            'goods_cost' => $this->goodsCost(),
            'status' => $this->status,
            'cod_status' => $this->cod_status,
            'return_status' => $this->return_status,
            'expected_cod' => $this->expected_cod,
            'cod_due' => $this->cod_due,
            'actual_cod' => $this->actual_cod,
            'expected_fee' => $this->expected_fee,
            'actual_fee' => $this->actual_fee,
            'expected_weight' => $this->expected_weight,
            'actual_weight' => $this->actual_weight,
            'posted_at' => $this->posted_at,
            'delivered_at' => $this->delivered_at,
            'returned_at' => $this->returned_at,
            'cases' => $this->whenLoaded('cases', fn () => $this->cases->map(fn ($case) => [
                'id' => $case->id,
                'rule' => $case->rule,
                'status' => $case->status,
                'amount_at_risk' => $case->amount_at_risk,
            ])),
            'events' => $this->whenLoaded('events', fn () => $this->events->map(fn ($event) => [
                'id' => $event->id,
                'type' => $event->type,
                'old_value' => $event->old_value,
                'new_value' => $event->new_value,
                'source' => $event->source,
                'note' => $event->note,
                'actor' => $event->actor?->name,
                'occurred_at' => $event->occurred_at,
            ])),
        ];
    }
}

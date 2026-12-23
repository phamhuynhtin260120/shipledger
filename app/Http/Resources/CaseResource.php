<?php

namespace App\Http\Resources;

use App\Cases\ShipmentRules;
use App\Enums\CaseRule;
use App\Models\LossCase;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin LossCase */
class CaseResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'rule' => $this->rule,
            'status' => $this->status,
            'auto_resolved' => $this->auto_resolved,
            'amount_at_risk' => $this->amount_at_risk,
            'recovered_amount' => $this->recovered_amount,
            'lost_amount' => $this->lost_amount,
            'version' => $this->version,
            'assignee' => $this->assignee?->name,
            'due_at' => $this->due_at,
            'created_at' => $this->created_at,
            'closed_at' => $this->closed_at,
            'days' => $this->days(),
            'payout' => $this->payout === null ? null : [
                'id' => $this->payout->id,
                'file_name' => $this->payout->file_name,
                'paid_on' => $this->payout->paid_on->toDateString(),
            ],
            'shipment' => $this->shipment === null ? null : [
                'id' => $this->shipment->id,
                'order_code' => $this->shipment->order->code,
                'carrier_order_code' => $this->shipment->carrier_order_code,
                'return_status' => $this->shipment->return_status,
            ],
            'events' => $this->whenLoaded('events', fn () => $this->events->map(fn ($event) => [
                'id' => $event->id,
                'action' => $event->action,
                'note' => $event->note,
                'actor' => $event->actor?->name,
                'created_at' => $event->created_at,
            ])),
        ];
    }

    /** Số ngày để hiện câu "Đã giao 5 ngày, tiền chưa về". */
    private function days(): ?int
    {
        return match ($this->rule) {
            CaseRule::CodNotReceived => ShipmentRules::daysSince($this->shipment->delivered_at, $this->shipment),
            CaseRule::ReturnNotReceived => $this->shipment->returned_at === null
                ? null
                : ShipmentRules::daysSince($this->shipment->returned_at, $this->shipment),
            default => null,
        };
    }
}

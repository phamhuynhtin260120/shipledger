<?php

namespace App\Enums;

enum ShipmentStatus: string
{
    case WaitingPickup = 'waiting_pickup';
    case InTransit = 'in_transit';
    case Delivering = 'delivering';
    case DeliveryFailed = 'delivery_failed';
    case Delivered = 'delivered';
    case Returning = 'returning';
    case Returned = 'returned';
    case Cancelled = 'cancelled';
    case Incident = 'incident';
}

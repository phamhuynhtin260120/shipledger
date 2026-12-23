<?php

namespace App\Listeners;

use App\Cases\CaseDetector;
use App\Events\ShipmentChanged;

class CheckShipmentRules
{
    public function __construct(private CaseDetector $detector) {}

    public function handle(ShipmentChanged $event): void
    {
        $this->detector->checkShipment($event->shipment);
    }
}

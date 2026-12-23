<?php

namespace App\Enums;

enum CodStatus: string
{
    case None = 'none';
    case Pending = 'pending';
    case Collected = 'collected';
    case Transferred = 'transferred';
    case Reconciled = 'reconciled';
}

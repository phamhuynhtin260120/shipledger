<?php

namespace App\Enums;

enum ReturnStatus: string
{
    case None = 'none';
    case Awaiting = 'awaiting';
    case Intact = 'intact';
    case Damaged = 'damaged';
    case Missing = 'missing';
}

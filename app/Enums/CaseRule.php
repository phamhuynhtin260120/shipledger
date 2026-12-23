<?php

namespace App\Enums;

/** L5, L6 để dành cho bản sau. */
enum CaseRule: string
{
    case CodNotReceived = 'L1';
    case CodDiffers = 'L2';
    case FeeIncreased = 'L3';
    case ReturnNotReceived = 'L4';
    case BankDiffers = 'L7';
}

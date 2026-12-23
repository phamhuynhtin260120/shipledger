<?php

namespace App\Enums;

enum PayoutStatus: string
{
    case WaitingBank = 'waiting_bank';
    case Matched = 'matched';
    case Mismatched = 'mismatched';
}

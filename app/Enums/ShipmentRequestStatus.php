<?php

namespace App\Enums;

enum ShipmentRequestStatus: string
{
    /** Đang gọi hãng. */
    case Sending = 'sending';

    /** Mất liên lạc giữa chừng: hãng có thể đã tạo đơn, có thể chưa. */
    case Unknown = 'unknown';

    /** Chắc chắn chưa có đơn nào được tạo. */
    case Rejected = 'rejected';

    case Created = 'created';
}

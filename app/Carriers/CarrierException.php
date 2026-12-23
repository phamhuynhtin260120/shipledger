<?php

namespace App\Carriers;

use RuntimeException;

/** Lỗi khi gọi hãng. Không bao giờ chứa token hay dữ liệu người mua, nên ghi log được. */
class CarrierException extends RuntimeException
{
    public function __construct(string $message, public readonly bool $tokenRejected = false)
    {
        parent::__construct($message);
    }
}

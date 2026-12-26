<?php

namespace App\Carriers;

use RuntimeException;

/** Lỗi khi gọi hãng. Không bao giờ chứa token hay dữ liệu người mua, nên ghi log được. */
class CarrierException extends RuntimeException
{
    /** @param  bool  $outcomeUnknown  hãng có thể đã làm xong việc, chỉ là ta không nhận được câu trả lời */
    public function __construct(
        string $message,
        public readonly bool $tokenRejected = false,
        public readonly bool $outcomeUnknown = false,
    ) {
        parent::__construct($message);
    }
}

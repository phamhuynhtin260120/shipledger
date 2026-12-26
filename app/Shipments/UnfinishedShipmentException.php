<?php

namespace App\Shipments;

use Illuminate\Http\JsonResponse;
use RuntimeException;

/** Đơn đã gửi đi nhưng chưa biết kết quả. Người dùng phải thử lại đúng đơn đó, không tạo đơn mới. */
class UnfinishedShipmentException extends RuntimeException
{
    public function __construct(string $message, public readonly int $requestId)
    {
        parent::__construct($message);
    }

    public function report(): bool
    {
        return true;
    }

    public function render(): JsonResponse
    {
        return response()->json(['message' => $this->getMessage(), 'request_id' => $this->requestId], 409);
    }
}

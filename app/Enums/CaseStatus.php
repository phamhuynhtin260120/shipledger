<?php

namespace App\Enums;

enum CaseStatus: string
{
    case Open = 'open';
    case InProgress = 'in_progress';
    case WaitingCarrier = 'waiting_carrier';
    case PendingConfirmation = 'pending_confirmation';
    case Closed = 'closed';
    case Dismissed = 'dismissed';

    /** @return list<self> */
    public static function active(): array
    {
        return [self::Open, self::InProgress, self::WaitingCarrier, self::PendingConfirmation];
    }

    public function isActive(): bool
    {
        return in_array($this, self::active(), true);
    }

    /** Các bước một người được phép chuyển tới. Đóng vụ việc đi qua đường riêng. */
    public function canMoveTo(self $next): bool
    {
        return in_array($next, match ($this) {
            self::Open => [self::InProgress, self::Dismissed],
            self::InProgress => [self::WaitingCarrier, self::PendingConfirmation, self::Dismissed],
            self::WaitingCarrier => [self::InProgress, self::PendingConfirmation],
            self::PendingConfirmation => [self::InProgress],
            self::Closed, self::Dismissed => [],
        }, true);
    }
}

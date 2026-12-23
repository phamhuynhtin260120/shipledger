<?php

namespace App\Cases;

use Carbon\CarbonInterface;

/** Kết quả của một luật: có lệch, lệch vì giá trị nào, nguy cơ mất bao nhiêu. */
readonly class Finding
{
    public function __construct(
        public string $fingerprint,
        public int $amountAtRisk,
        public ?CarbonInterface $dueAt = null,
    ) {}
}

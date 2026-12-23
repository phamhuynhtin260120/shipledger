<?php

namespace App\Cases;

use App\Enums\CaseRule;
use App\Enums\CaseStatus;
use App\Enums\PayoutStatus;
use App\Models\LossCase;
use App\Models\Payout;
use App\Models\Shipment;

/** So kết quả của luật với các vụ việc đang có, rồi mở, cập nhật hoặc chuyển sang chờ xác nhận. */
class CaseDetector
{
    public function __construct(private ShipmentRules $shipmentRules) {}

    public function checkShipment(Shipment $shipment): void
    {
        // Khóa đơn lại, để hai worker không cùng mở một vụ việc.
        $shipment = Shipment::query()->with(['shop', 'order', 'carrierAccount'])->lockForUpdate()->findOrFail($shipment->id);

        foreach ($this->shipmentRules->check($shipment) as $rule => $finding) {
            $this->reconcile($shipment, CaseRule::from($rule), $finding);
        }
    }

    /** L7: tiền vào ngân hàng khác số tiền trong file đối soát. */
    public function checkPayout(Payout $payout): void
    {
        $finding = $payout->status === PayoutStatus::Mismatched
            ? new Finding(
                "bank:{$payout->bank_received_amount}",
                abs($payout->expectedBankAmount() - $payout->bank_received_amount),
            )
            : null;

        $this->reconcile($payout, CaseRule::BankDiffers, $finding);
    }

    private function reconcile(Shipment|Payout $subject, CaseRule $rule, ?Finding $finding): void
    {
        $cases = $subject->cases()->where('rule', $rule)->lockForUpdate()->get();
        $active = $cases->first(fn (LossCase $case) => $case->status->isActive());

        // Giá trị này từng được xử lý xong rồi thì không mở lại.
        $isSettled = $finding !== null && $cases->contains(
            fn (LossCase $case) => ! $case->status->isActive() && $case->fingerprint === $finding->fingerprint,
        );

        match (true) {
            $finding === null || $isSettled => $this->resolve($active),
            $active === null => $this->open($subject, $rule, $finding),
            default => $this->refresh($active, $finding),
        };
    }

    private function open(Shipment|Payout $subject, CaseRule $rule, Finding $finding): void
    {
        $case = $subject->cases()->create([
            'shop_id' => $subject->shop_id,
            'rule' => $rule,
            'fingerprint' => $finding->fingerprint,
            'amount_at_risk' => $finding->amountAtRisk,
            'due_at' => $finding->dueAt,
        ]);

        $case->recordEvent('opened');
    }

    /** Dữ liệu đã khớp lại: chờ người xác nhận, máy không tự đóng. */
    private function resolve(?LossCase $case): void
    {
        if ($case === null || $case->status === CaseStatus::PendingConfirmation) {
            return;
        }

        $case->change(['status' => CaseStatus::PendingConfirmation, 'auto_resolved' => true], 'matched_again');
    }

    private function refresh(LossCase $case, Finding $finding): void
    {
        if ($case->fingerprint !== $finding->fingerprint || $case->amount_at_risk !== $finding->amountAtRisk) {
            $case->change(
                ['fingerprint' => $finding->fingerprint, 'amount_at_risk' => $finding->amountAtRisk],
                'amount_changed',
                "{$case->amount_at_risk} → {$finding->amountAtRisk}",
            );
        }

        // Máy từng nghĩ là đã khớp, nay lại lệch. Nếu người chuyển sang chờ xác nhận thì giữ nguyên.
        if ($case->auto_resolved) {
            $case->change([
                'status' => $case->assignee_id === null ? CaseStatus::Open : CaseStatus::InProgress,
                'auto_resolved' => false,
            ], 'mismatched_again');
        }
    }
}

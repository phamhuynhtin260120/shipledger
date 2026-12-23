import { money } from './format';

export type CaseStatus = 'open' | 'in_progress' | 'waiting_carrier' | 'pending_confirmation' | 'closed' | 'dismissed';
export type CaseRule = 'L1' | 'L3' | 'L4';

export type CaseEvent = { id: number; action: string; note: string | null; actor: string | null; created_at: string };

export type LossCase = {
    id: number;
    rule: CaseRule;
    status: CaseStatus;
    auto_resolved: boolean;
    amount_at_risk: number;
    recovered_amount: number | null;
    lost_amount: number | null;
    version: number;
    assignee: string | null;
    due_at: string | null;
    created_at: string;
    closed_at: string | null;
    days: number | null;
    shipment: { id: number; order_code: string; carrier_order_code: string; return_status: string };
    events?: CaseEvent[];
};

export const caseStatusNames: Record<CaseStatus, string> = {
    open: 'Mới mở',
    in_progress: 'Đang xử lý',
    waiting_carrier: 'Chờ hãng trả lời',
    pending_confirmation: 'Chờ xác nhận đóng',
    closed: 'Đã đóng',
    dismissed: 'Báo nhầm',
};

export const ruleNames: Record<CaseRule, string> = {
    L1: 'Tiền COD chưa về',
    L3: 'Phí ship tăng',
    L4: 'Hàng hoàn chưa về kho',
};

export const caseActionNames: Record<string, string> = {
    opened: 'Hệ thống mở vụ việc',
    matched_again: 'Dữ liệu đã khớp lại, chờ người xác nhận',
    mismatched_again: 'Dữ liệu lại bị lệch',
    amount_changed: 'Số tiền nguy cơ thay đổi',
    noted: 'Ghi chú',
    in_progress: 'Bắt đầu xử lý',
    waiting_carrier: 'Đã hỏi hãng, đang chờ trả lời',
    pending_confirmation: 'Chuyển sang chờ xác nhận',
    dismissed: 'Đánh dấu báo nhầm',
    closed: 'Đóng vụ việc',
};

/** Một câu nói rõ chuyện gì đang xảy ra. */
export function describeCase(item: LossCase): string {
    switch (item.rule) {
        case 'L1':
            return `Đã giao ${item.days ?? 0} ngày, tiền COD chưa về`;
        case 'L3':
            return `Phí ship cao hơn dự kiến ${money(item.amount_at_risk)}`;
        case 'L4':
            if (item.shipment.return_status === 'damaged') {
                return 'Hàng hoàn về bị hỏng';
            }

            return item.shipment.return_status === 'missing'
                ? 'Hãng báo đã hoàn, kho không thấy hàng'
                : `Hãng báo đã hoàn ${item.days ?? 0} ngày, kho chưa nhận`;
    }
}

import { date, money } from './format';

export type CaseStatus = 'open' | 'in_progress' | 'waiting_carrier' | 'pending_confirmation' | 'closed' | 'dismissed';
export type CaseRule = 'L1' | 'L2' | 'L3' | 'L4' | 'L7';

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
    shipment: { id: number; order_code: string; carrier_order_code: string; return_status: string } | null;
    payout: { id: number; file_name: string; paid_on: string } | null;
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
    L2: 'COD nhận khác số phải thu',
    L3: 'Phí ship tăng',
    L4: 'Hàng hoàn chưa về kho',
    L7: 'Ngân hàng lệch file đối soát',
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
        case 'L2':
            return `COD hãng trả lệch ${money(item.amount_at_risk)} so với số phải thu`;
        case 'L3':
            return `Phí ship cao hơn dự kiến ${money(item.amount_at_risk)}`;
        case 'L4':
            if (item.shipment?.return_status === 'damaged') {
                return 'Hàng hoàn về bị hỏng';
            }

            return item.shipment?.return_status === 'missing'
                ? 'Hãng báo đã hoàn, kho không thấy hàng'
                : `Hãng báo đã hoàn ${item.days ?? 0} ngày, kho chưa nhận`;
        case 'L7':
            return `Tiền vào ngân hàng lệch ${money(item.amount_at_risk)} so với file đối soát`;
    }
}

export function subjectName(item: LossCase): string {
    return item.shipment ? `Đơn ${item.shipment.order_code}` : `Đợt tiền ngày ${date(item.payout?.paid_on)}`;
}

export function subjectPath(item: LossCase): string {
    return item.shipment ? `shipments/${item.shipment.id}` : `payouts/${item.payout?.id}`;
}

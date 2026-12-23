import type { CaseRule, CaseStatus } from './cases';
import { money } from './format';

export type ShipmentStatus =
    | 'waiting_pickup'
    | 'in_transit'
    | 'delivering'
    | 'delivery_failed'
    | 'delivered'
    | 'returning'
    | 'returned'
    | 'cancelled'
    | 'incident';

export type ShipmentEvent = {
    id: number;
    type: string;
    old_value: string | null;
    new_value: string | null;
    source: string;
    note: string | null;
    actor: string | null;
    occurred_at: string;
};

export type Shipment = {
    id: number;
    carrier_order_code: string;
    order_code: string;
    buyer_name: string | null;
    buyer_phone: string | null;
    goods_cost: number | null;
    status: ShipmentStatus;
    cod_status: string;
    return_status: string;
    expected_cod: number | null;
    cod_due: number;
    actual_cod: number | null;
    expected_fee: number | null;
    actual_fee: number | null;
    expected_weight: number | null;
    actual_weight: number | null;
    delivered_at: string | null;
    returned_at: string | null;
    cases?: { id: number; rule: CaseRule; status: CaseStatus; amount_at_risk: number }[];
    events?: ShipmentEvent[];
};

export type Page<T> = { data: T[]; meta: { current_page: number; last_page: number; total: number } };

export const statusNames: Record<ShipmentStatus, string> = {
    waiting_pickup: 'Chờ lấy',
    in_transit: 'Đang chuyển',
    delivering: 'Đang giao',
    delivery_failed: 'Giao thất bại',
    delivered: 'Đã giao',
    returning: 'Đang hoàn',
    returned: 'Đã hoàn',
    cancelled: 'Đã hủy',
    incident: 'Sự cố',
};

export const codNames: Record<string, string> = {
    none: 'Không có COD',
    pending: 'Chờ thu',
    collected: 'Hãng đã thu',
    transferred: 'Hãng báo đã chuyển',
    reconciled: 'Đã nhận tiền',
};

export const returnNames: Record<string, string> = {
    none: 'Không hoàn',
    awaiting: 'Chờ hàng về kho',
    intact: 'Kho đã nhận, nguyên vẹn',
    damaged: 'Kho đã nhận, bị hỏng',
    missing: 'Không thấy hàng',
};

export const sourceNames: Record<string, string> = {
    webhook: 'GHN báo',
    sync: 'Hỏi lại GHN',
    import: 'Nhập bằng mã',
    payout: 'File đối soát',
    user: 'Người trong shop',
};

export function weight(grams: number | null): string {
    return grams == null ? 'Chưa biết' : `${(grams / 1000).toLocaleString('vi-VN')} kg`;
}

const amount = (value: string | null) => money(value === null ? null : Number(value));
const grams = (value: string | null) => weight(value === null ? null : Number(value));

export function describeEvent(event: ShipmentEvent): string {
    switch (event.type) {
        case 'created':
            return `Tạo đơn, COD ${amount(event.new_value)}`;
        case 'status':
            return `Trạng thái GHN: ${event.new_value}`;
        case 'unknown_status':
            return `Trạng thái lạ từ GHN: ${event.new_value}`;
        case 'fee':
            return `Phí đổi từ ${amount(event.old_value)} thành ${amount(event.new_value)}`;
        case 'cod':
            return `COD phải thu đổi từ ${amount(event.old_value)} thành ${amount(event.new_value)}`;
        case 'weight':
            return `Hãng cân lại: ${grams(event.old_value)} thành ${grams(event.new_value)}`;
        case 'cod_transferred':
            return 'Hãng báo đã chuyển tiền COD';
        case 'goods_cost':
            return `Giá vốn: ${amount(event.new_value)}`;
        case 'return_confirmed':
            return `Kho xác nhận: ${returnNames[event.new_value ?? ''] ?? event.new_value}`;
        case 'payout_line':
            return `File đối soát ghi COD ${amount(event.new_value)}`;
        case 'bank_confirmed':
            return 'Tiền đã vào ngân hàng của shop';
        default:
            return event.type;
    }
}

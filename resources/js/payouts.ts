export type PayoutStatus = 'waiting_bank' | 'matched' | 'mismatched';

export type PayoutLine = {
    id: number;
    carrier_order_code: string;
    shipment_id: number | null;
    order_code: string | null;
    cod_amount: number;
    cod_owed: number | null;
    fee_amount: number;
};

export type Payout = {
    id: number;
    file_name: string;
    paid_on: string;
    total_cod: number;
    total_fee: number;
    transfer_fee: number;
    expected_bank_amount: number;
    bank_received_amount: number | null;
    status: PayoutStatus;
    case_id?: number | null;
    lines?: PayoutLine[];
};

export const payoutStatusNames: Record<PayoutStatus, string> = {
    waiting_bank: 'Chờ nhập tiền ngân hàng',
    matched: 'Đã khớp',
    mismatched: 'Lệch với ngân hàng',
};

export const payoutTone: Record<PayoutStatus, 'neutral' | 'good' | 'warn'> = {
    waiting_bank: 'neutral',
    matched: 'good',
    mismatched: 'warn',
};

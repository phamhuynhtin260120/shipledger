export function money(amount: number | null | undefined): string {
    return amount == null ? 'Chưa biết' : `${amount.toLocaleString('vi-VN')}đ`;
}

export function dateTime(value: string | null | undefined): string {
    return value
        ? new Date(value).toLocaleString('vi-VN', {
              timeZone: 'Asia/Ho_Chi_Minh',
              dateStyle: 'short',
              timeStyle: 'short',
          })
        : '—';
}

export function date(value: string | null | undefined): string {
    return value ? new Date(value).toLocaleDateString('vi-VN', { timeZone: 'Asia/Ho_Chi_Minh' }) : '—';
}

/** "330.000" người dùng gõ vào → 330000. */
export function parseMoney(text: string): number {
    return Number(text.replace(/\D/g, ''));
}

import { useState } from 'react';
import { useNavigate } from 'react-router-dom';
import { api, errorMessage } from '../api';
import { money } from '../format';
import { useLoad } from '../useLoad';
import { useShop } from './ShopLayout';
import { Button, Card, Notice } from './ui';

type Unfinished = { id: number; code: string; buyer_name: string; cod: number };

/** Đơn đã gửi sang GHN nhưng mất liên lạc giữa chừng. Không có đơn nào thì không hiện gì. */
export default function UnfinishedShipments() {
    const shop = useShop();
    const navigate = useNavigate();
    const { data, reload } = useLoad<{ data: Unfinished[] }>(`/shops/${shop.id}/shipment-requests`);
    const [error, setError] = useState<string | null>(null);
    const [isSending, setIsSending] = useState(false);

    if (!data || (data.data.length === 0 && !error)) {
        return null;
    }

    const retry = async (id: number) => {
        setIsSending(true);
        setError(null);

        try {
            const result = await api<{ data: { id: number } }>(
                'POST',
                `/shops/${shop.id}/shipment-requests/${id}/retry`,
            );
            navigate(`/shops/${shop.id}/shipments/${result.data.id}`);
        } catch (reason) {
            setError(errorMessage(reason));
            setIsSending(false);
            reload();
        }
    };

    return (
        <div className="mb-5">
            <Card title="Đơn chưa rõ kết quả">
                <p className="mb-3 text-stone-700">
                    GHN chưa trả lời khi gửi các đơn này. Bấm "Thử lại" để kiểm tra, đơn không bị tạo hai lần.
                </p>
                <ul className="space-y-2">
                    {data.data.map((item) => (
                        <li key={item.id} className="flex flex-wrap items-center justify-between gap-3">
                            <span className="break-all">
                                {item.code} · {item.buyer_name} · {money(item.cod)}
                            </span>
                            <Button variant="secondary" disabled={isSending} onClick={() => void retry(item.id)}>
                                Thử lại
                            </Button>
                        </li>
                    ))}
                </ul>
                {error && <Notice>{error}</Notice>}
            </Card>
        </div>
    );
}

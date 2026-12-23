import { useState } from 'react';
import { api, errorMessage } from '../api';
import Pager from '../components/Pager';
import { useShop } from '../components/ShopLayout';
import { Badge, Button, Empty, Field, Loading, Notice, PageTitle } from '../components/ui';
import { date } from '../format';
import { returnNames, statusNames, type Page, type ShipmentStatus } from '../shipments';
import { useLoad } from '../useLoad';

type ReturnItem = {
    id: number;
    order_code: string;
    carrier_order_code: string;
    status: ShipmentStatus;
    return_status: string;
    returned_at: string | null;
};

export default function ReturnsPage() {
    const shop = useShop();
    const [typed, setTyped] = useState('');
    const [search, setSearch] = useState('');
    const [page, setPage] = useState(1);
    const [message, setMessage] = useState<{ tone: 'error' | 'good'; text: string } | null>(null);

    const query = new URLSearchParams({ search, page: String(page) });
    const { data, error, reload } = useLoad<Page<ReturnItem>>(`/shops/${shop.id}/returns?${query}`);

    const confirm = async (item: ReturnItem, condition: string, note: string) => {
        try {
            await api('POST', `/shops/${shop.id}/returns`, { shipment_id: item.id, condition, note: note || null });
            setMessage({ tone: 'good', text: `Đơn ${item.order_code}: ${returnNames[condition]}.` });
            setTyped('');
            setSearch('');
        } catch (reason) {
            setMessage({ tone: 'error', text: errorMessage(reason) });
        }

        reload();
    };

    return (
        <div className="mx-auto max-w-xl">
            <PageTitle>Nhận hàng hoàn</PageTitle>

            <form
                className="mb-4 space-y-2"
                onSubmit={(event) => {
                    event.preventDefault();
                    setPage(1);
                    setSearch(typed.trim());
                }}
            >
                <Field
                    label="Mã trên gói hàng"
                    autoCapitalize="characters"
                    autoComplete="off"
                    value={typed}
                    onChange={(event) => setTyped(event.target.value)}
                    hint="Máy quét mã vạch cũng gõ được vào ô này"
                />
                <Button type="submit" className="w-full">
                    Tìm đơn
                </Button>
            </form>

            {message && (
                <div className="mb-4">
                    <Notice tone={message.tone}>{message.text}</Notice>
                </div>
            )}

            {!data ? (
                <Loading error={error} onRetry={reload} />
            ) : data.data.length === 0 ? (
                <Empty>{search ? 'Không có đơn hoàn nào mang mã này.' : 'Không có đơn nào chờ nhận.'}</Empty>
            ) : (
                <>
                    <ul className="space-y-3">
                        {data.data.map((item) => (
                            <li key={item.id}>
                                <ReturnCard item={item} onConfirm={confirm} />
                            </li>
                        ))}
                    </ul>
                    <Pager meta={data.meta} onChange={setPage} />
                </>
            )}
        </div>
    );
}

function ReturnCard({
    item,
    onConfirm,
}: {
    item: ReturnItem;
    onConfirm: (item: ReturnItem, condition: string, note: string) => Promise<void>;
}) {
    const [note, setNote] = useState('');
    const [isSending, setIsSending] = useState(false);

    const send = async (condition: string) => {
        setIsSending(true);
        await onConfirm(item, condition, note.trim());
        setIsSending(false);
    };

    return (
        <article className="space-y-3 rounded-xl border border-stone-200 bg-white p-4">
            <div className="flex flex-wrap items-start justify-between gap-2">
                <div className="min-w-0">
                    <p className="text-lg font-semibold break-all">{item.carrier_order_code}</p>
                    <p className="text-sm break-all text-stone-600">
                        Đơn {item.order_code}
                        {item.returned_at && ` · hãng báo đã hoàn ${date(item.returned_at)}`}
                    </p>
                </div>
                <Badge tone={item.return_status === 'missing' ? 'warn' : 'neutral'}>
                    {item.return_status === 'missing' ? returnNames.missing : statusNames[item.status]}
                </Badge>
            </div>

            <Field
                label="Ghi chú (nếu có)"
                maxLength={500}
                value={note}
                onChange={(event) => setNote(event.target.value)}
            />

            <div className="grid grid-cols-2 gap-2">
                <Button className="col-span-2" disabled={isSending} onClick={() => send('intact')}>
                    Nhận, nguyên vẹn
                </Button>
                <Button variant="secondary" disabled={isSending} onClick={() => send('damaged')}>
                    Bị hỏng
                </Button>
                <Button
                    variant="danger"
                    disabled={isSending || item.status !== 'returned' || item.return_status === 'missing'}
                    onClick={() => send('missing')}
                >
                    Không thấy hàng
                </Button>
            </div>
        </article>
    );
}

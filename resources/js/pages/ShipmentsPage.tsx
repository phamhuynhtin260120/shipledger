import { useState, type FormEvent } from 'react';
import { Link, useNavigate } from 'react-router-dom';
import { api, errorMessage } from '../api';
import Pager from '../components/Pager';
import { useShop } from '../components/ShopLayout';
import UnfinishedShipments from '../components/UnfinishedShipments';
import { Badge, Button, Card, Empty, Field, Loading, Notice, PageTitle, SelectField } from '../components/ui';
import { money, parseMoney } from '../format';
import { codNames, statusNames, type Page, type Shipment } from '../shipments';
import { useLoad } from '../useLoad';

export default function ShipmentsPage() {
    const shop = useShop();
    const navigate = useNavigate();
    const [status, setStatus] = useState('');
    const [typed, setTyped] = useState('');
    const [search, setSearch] = useState('');
    const [page, setPage] = useState(1);
    const [isImporting, setIsImporting] = useState(false);

    const query = new URLSearchParams({ status, search, page: String(page) });
    const { data, error, reload } = useLoad<Page<Shipment>>(`/shops/${shop.id}/shipments?${query}`);

    return (
        <>
            <PageTitle
                action={
                    <div className="flex flex-wrap gap-3">
                        <Button variant="secondary" onClick={() => setIsImporting(!isImporting)}>
                            Nhập đơn bằng mã
                        </Button>
                        <Button onClick={() => navigate(`/shops/${shop.id}/shipments/new`)}>Tạo đơn mới</Button>
                    </div>
                }
            >
                Đơn hàng
            </PageTitle>

            <UnfinishedShipments />

            {isImporting && <ImportForm />}

            <form
                className="mb-4 grid items-start gap-3 sm:grid-cols-[1fr_14rem_auto]"
                onSubmit={(event) => {
                    event.preventDefault();
                    setPage(1);
                    setSearch(typed.trim());
                }}
            >
                <Field
                    label="Tìm đơn"
                    value={typed}
                    onChange={(event) => setTyped(event.target.value)}
                    hint="Gõ đủ mã vận đơn, mã đơn hoặc số điện thoại"
                />
                <SelectField
                    label="Trạng thái"
                    value={status}
                    onChange={(value) => {
                        setPage(1);
                        setStatus(value);
                    }}
                    options={{ '': 'Tất cả', ...statusNames }}
                />
                <Button type="submit" variant="secondary" className="sm:mt-6">
                    Tìm
                </Button>
            </form>

            {error || !data ? (
                <Loading error={error} onRetry={reload} />
            ) : data.data.length === 0 ? (
                <Empty>
                    {search || status
                        ? 'Không có đơn nào khớp.'
                        : 'Chưa có đơn nào. Kết nối GHN trong Cài đặt, rồi tạo đơn mới hoặc nhập đơn cũ bằng mã vận đơn.'}
                </Empty>
            ) : (
                <>
                    <ul className="space-y-2">
                        {data.data.map((shipment) => (
                            <li key={shipment.id}>
                                <Link
                                    to={`/shops/${shop.id}/shipments/${shipment.id}`}
                                    className="flex flex-wrap items-center justify-between gap-x-6 gap-y-2 rounded-xl border border-stone-200 bg-white p-4 hover:border-emerald-700"
                                >
                                    <div className="min-w-0">
                                        <p className="font-medium break-all">{shipment.order_code}</p>
                                        <p className="text-sm break-all text-stone-600">
                                            {shipment.carrier_order_code}
                                            {shipment.buyer_name && ` · ${shipment.buyer_name}`}
                                        </p>
                                    </div>
                                    <div className="flex flex-wrap items-center gap-2">
                                        <Badge>{statusNames[shipment.status]}</Badge>
                                        <Badge tone={shipment.cod_status === 'reconciled' ? 'good' : 'neutral'}>
                                            {codNames[shipment.cod_status]}
                                        </Badge>
                                        <span className="font-semibold tabular-nums">{money(shipment.cod_due)}</span>
                                    </div>
                                </Link>
                            </li>
                        ))}
                    </ul>
                    <Pager meta={data.meta} onChange={setPage} />
                </>
            )}
        </>
    );
}

function ImportForm() {
    const shop = useShop();
    const navigate = useNavigate();
    const [code, setCode] = useState('');
    const [cost, setCost] = useState('');
    const [error, setError] = useState<string | null>(null);
    const [isSending, setIsSending] = useState(false);

    const submit = async (event: FormEvent) => {
        event.preventDefault();
        setIsSending(true);

        try {
            const result = await api<{ data: Shipment }>('POST', `/shops/${shop.id}/shipments/import`, {
                carrier_order_code: code.trim(),
                goods_cost: cost === '' ? null : parseMoney(cost),
            });
            navigate(`/shops/${shop.id}/shipments/${result.data.id}`);
        } catch (reason) {
            setError(errorMessage(reason));
            setIsSending(false);
        }
    };

    return (
        <div className="mb-5">
            <Card title="Nhập một đơn đã có trên GHN">
                <form onSubmit={submit} className="grid items-start gap-3 sm:grid-cols-[1fr_1fr_auto]">
                    <Field
                        label="Mã vận đơn GHN"
                        required
                        value={code}
                        onChange={(event) => setCode(event.target.value)}
                    />
                    <Field
                        label="Giá vốn (đồng)"
                        inputMode="numeric"
                        value={cost}
                        onChange={(event) => setCost(event.target.value)}
                        hint="Để trống thì dùng giá vốn mặc định"
                    />
                    <Button type="submit" disabled={isSending} className="sm:mt-6">
                        {isSending ? 'Đang hỏi GHN...' : 'Nhập đơn'}
                    </Button>
                </form>
                {error && <Notice>{error}</Notice>}
            </Card>
        </div>
    );
}

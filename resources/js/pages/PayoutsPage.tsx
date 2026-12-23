import { useState, type FormEvent } from 'react';
import { Link, useNavigate } from 'react-router-dom';
import { api, errorMessage } from '../api';
import Pager from '../components/Pager';
import { useShop } from '../components/ShopLayout';
import { Badge, Button, Card, Empty, Field, Loading, Notice, PageTitle } from '../components/ui';
import { date, money, parseMoney } from '../format';
import { payoutStatusNames, payoutTone, type Payout } from '../payouts';
import type { Page } from '../shipments';
import { useLoad } from '../useLoad';

export default function PayoutsPage() {
    const shop = useShop();
    const [page, setPage] = useState(1);
    const { data, error, reload } = useLoad<Page<Payout>>(`/shops/${shop.id}/payouts?page=${page}`);

    return (
        <>
            <PageTitle>Đợt tiền về</PageTitle>
            <UploadForm />

            {!data ? (
                <Loading error={error} onRetry={reload} />
            ) : data.data.length === 0 ? (
                <Empty>Chưa có đợt tiền nào. Tải file đối soát đầu tiên ở trên.</Empty>
            ) : (
                <>
                    <ul className="space-y-2">
                        {data.data.map((payout) => (
                            <li key={payout.id}>
                                <Link
                                    to={`/shops/${shop.id}/payouts/${payout.id}`}
                                    className="flex flex-wrap items-center justify-between gap-x-6 gap-y-2 rounded-xl border border-stone-200 bg-white p-4 hover:border-emerald-700"
                                >
                                    <div className="min-w-0">
                                        <p className="font-medium">Ngày {date(payout.paid_on)}</p>
                                        <p className="text-sm break-all text-stone-600">{payout.file_name}</p>
                                    </div>
                                    <div className="flex flex-wrap items-center gap-3">
                                        <Badge tone={payoutTone[payout.status]}>
                                            {payoutStatusNames[payout.status]}
                                        </Badge>
                                        <span className="font-semibold tabular-nums">
                                            {money(payout.expected_bank_amount)}
                                        </span>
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

function UploadForm() {
    const shop = useShop();
    const navigate = useNavigate();
    const [error, setError] = useState<string | null>(null);
    const [isSending, setIsSending] = useState(false);

    const submit = async (event: FormEvent<HTMLFormElement>) => {
        event.preventDefault();
        const form = new FormData(event.currentTarget);
        form.set('transfer_fee', String(parseMoney(String(form.get('transfer_fee')))));
        setIsSending(true);

        try {
            const result = await api<{ data: Payout }>('POST', `/shops/${shop.id}/payouts`, form);
            navigate(`/shops/${shop.id}/payouts/${result.data.id}`);
        } catch (reason) {
            setError(errorMessage(reason));
            setIsSending(false);
        }
    };

    return (
        <div className="mb-6">
            <Card title="Tải file đối soát">
                <form onSubmit={submit} className="space-y-4">
                    <div className="grid gap-4 sm:grid-cols-3">
                        <Field label="File CSV hoặc XLSX" name="file" type="file" accept=".csv,.xlsx" required />
                        <Field label="Ngày hãng chuyển tiền" name="paid_on" type="date" required />
                        <Field
                            label="Phí chuyển khoản (đồng)"
                            name="transfer_fee"
                            inputMode="numeric"
                            defaultValue="0"
                        />
                    </div>
                    {error && <Notice>{error}</Notice>}
                    <div className="flex flex-wrap items-center gap-4">
                        <Button type="submit" disabled={isSending}>
                            {isSending ? 'Đang đọc file...' : 'Tải file lên'}
                        </Button>
                        <a href="/api/payout-template" className="font-medium text-emerald-800 underline">
                            Tải file mẫu
                        </a>
                    </div>
                </form>
            </Card>
        </div>
    );
}

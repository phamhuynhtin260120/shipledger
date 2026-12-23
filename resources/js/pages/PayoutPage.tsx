import { useState, type FormEvent } from 'react';
import { Link, useParams } from 'react-router-dom';
import { api, errorMessage } from '../api';
import { useShop } from '../components/ShopLayout';
import { Badge, Button, Card, Field, Loading, Notice, PageTitle } from '../components/ui';
import { date, money, parseMoney } from '../format';
import { payoutStatusNames, payoutTone, type Payout, type PayoutLine } from '../payouts';
import { useLoad } from '../useLoad';

export default function PayoutPage() {
    const shop = useShop();
    const { payoutId } = useParams();
    const path = `/shops/${shop.id}/payouts/${payoutId}`;
    const { data, error, reload } = useLoad<{ data: Payout }>(path);

    if (!data) {
        return <Loading error={error} onRetry={reload} />;
    }

    const payout = data.data;
    const lines = payout.lines ?? [];
    const unknownCount = lines.filter((line) => line.shipment_id === null).length;

    return (
        <>
            <PageTitle action={<Badge tone={payoutTone[payout.status]}>{payoutStatusNames[payout.status]}</Badge>}>
                Đợt tiền ngày {date(payout.paid_on)}
            </PageTitle>

            <div className="grid items-start gap-5 lg:grid-cols-2">
                <Card title="Tiền phải về">
                    <dl className="grid grid-cols-[1fr_auto] gap-x-6 gap-y-2 tabular-nums">
                        <dt>Tổng COD trong file</dt>
                        <dd className="text-right">{money(payout.total_cod)}</dd>
                        <dt>Trừ phí dịch vụ</dt>
                        <dd className="text-right">{money(payout.total_fee)}</dd>
                        <dt>Trừ phí chuyển khoản</dt>
                        <dd className="text-right">{money(payout.transfer_fee)}</dd>
                        <dt className="border-t border-stone-300 pt-2 font-semibold">Ngân hàng phải nhận</dt>
                        <dd className="border-t border-stone-300 pt-2 text-right font-semibold">
                            {money(payout.expected_bank_amount)}
                        </dd>
                    </dl>
                </Card>

                <Card title="Tiền thật trong ngân hàng">
                    {payout.status === 'matched' ? (
                        <Notice tone="good">
                            Đã nhận đủ {money(payout.bank_received_amount)}. Các đơn trong file được ghi là đã nhận tiền.
                        </Notice>
                    ) : (
                        <BankForm payout={payout} path={path} onSaved={reload} />
                    )}
                    {payout.case_id && (
                        <Link
                            to={`/shops/${shop.id}/cases/${payout.case_id}`}
                            className="mt-3 inline-block font-medium text-emerald-800 underline"
                        >
                            Xem vụ việc của đợt này
                        </Link>
                    )}
                </Card>
            </div>

            <h2 className="mt-8 mb-3 text-lg font-semibold">Các đơn trong file ({lines.length})</h2>
            {unknownCount > 0 && (
                <p className="mb-3 text-stone-700">
                    {unknownCount} mã chưa có trong ShipLedger. Nhập các đơn đó ở trang Đơn hàng trước khi ghi tiền ngân
                    hàng.
                </p>
            )}
            <div className="overflow-x-auto rounded-xl border border-stone-200 bg-white">
                <table className="w-full min-w-xl text-right tabular-nums">
                    <thead className="text-sm text-stone-600">
                        <tr>
                            <th className="p-3 text-left font-normal">Đơn</th>
                            <th className="p-3 font-normal">COD phải thu</th>
                            <th className="p-3 font-normal">COD trong file</th>
                            <th className="p-3 font-normal">Phí</th>
                        </tr>
                    </thead>
                    <tbody>
                        {lines.map((line) => (
                            <LineRow key={line.id} line={line} shopId={shop.id} />
                        ))}
                    </tbody>
                </table>
            </div>
        </>
    );
}

function LineRow({ line, shopId }: { line: PayoutLine; shopId: number }) {
    const isDifferent = line.cod_owed !== null && line.cod_owed !== line.cod_amount;

    return (
        <tr className={`border-t border-stone-200 ${isDifferent ? 'bg-amber-50' : ''}`}>
            <td className="p-3 text-left">
                {line.shipment_id ? (
                    <Link to={`/shops/${shopId}/shipments/${line.shipment_id}`} className="text-emerald-800 underline">
                        {line.order_code}
                    </Link>
                ) : (
                    <>
                        {line.carrier_order_code} <Badge tone="warn">Chưa có đơn</Badge>
                    </>
                )}
            </td>
            <td className="p-3">{line.cod_owed === null ? '—' : money(line.cod_owed)}</td>
            <td className="p-3">
                {money(line.cod_amount)}
                {isDifferent && <span className="sr-only"> (lệch)</span>}
            </td>
            <td className="p-3">{money(line.fee_amount)}</td>
        </tr>
    );
}

function BankForm({ payout, path, onSaved }: { payout: Payout; path: string; onSaved: () => void }) {
    const [amount, setAmount] = useState(payout.bank_received_amount?.toString() ?? '');
    const [error, setError] = useState<string | null>(null);

    const submit = async (event: FormEvent) => {
        event.preventDefault();

        try {
            await api('PATCH', path, { bank_received_amount: amount.trim() === '' ? null : parseMoney(amount) });
            setError(null);
            onSaved();
        } catch (reason) {
            setError(errorMessage(reason));
        }
    };

    return (
        <form onSubmit={submit} className="space-y-3">
            {payout.status === 'mismatched' && payout.bank_received_amount !== null && (
                <Notice>
                    Lệch {money(Math.abs(payout.expected_bank_amount - payout.bank_received_amount))}. Nếu gõ nhầm thì sửa
                    lại số bên dưới.
                </Notice>
            )}
            <Field
                label="Số tiền ngân hàng nhận được (đồng)"
                inputMode="numeric"
                value={amount}
                onChange={(event) => setAmount(event.target.value)}
                hint="Mở sao kê ngân hàng và chép đúng số. Để trống nếu tiền chưa về."
                error={error ?? undefined}
            />
            <Button type="submit">Lưu số tiền</Button>
        </form>
    );
}

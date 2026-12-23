import { useState, type FormEvent, type ReactNode } from 'react';
import { Link, useParams } from 'react-router-dom';
import { api, errorMessage } from '../api';
import { caseStatusNames, ruleNames } from '../cases';
import { useShop } from '../components/ShopLayout';
import { Badge, Button, Card, Field, Loading, Notice, PageTitle } from '../components/ui';
import { dateTime, money, parseMoney } from '../format';
import {
    codNames,
    describeEvent,
    returnNames,
    sourceNames,
    statusNames,
    weight,
    type Shipment,
} from '../shipments';
import { useLoad } from '../useLoad';

export default function ShipmentPage() {
    const shop = useShop();
    const { shipmentId } = useParams();
    const path = `/shops/${shop.id}/shipments/${shipmentId}`;
    const { data, error, reload } = useLoad<{ data: Shipment }>(path);

    if (!data) {
        return <Loading error={error} onRetry={reload} />;
    }

    const shipment = data.data;

    return (
        <>
            <PageTitle action={<Badge>{statusNames[shipment.status]}</Badge>}>Đơn {shipment.order_code}</PageTitle>

            <div className="grid items-start gap-5 lg:grid-cols-[3fr_2fr]">
                <div className="space-y-5">
                    <Card title="Dự kiến và thực tế">
                        <Comparison shipment={shipment} />
                    </Card>

                    {shipment.cases !== undefined && shipment.cases.length > 0 && (
                        <Card title="Vụ việc của đơn này">
                            <ul className="space-y-2">
                                {shipment.cases.map((item) => (
                                    <li key={item.id} className="flex flex-wrap items-center gap-3">
                                        <Link
                                            to={`/shops/${shop.id}/cases/${item.id}`}
                                            className="font-medium text-emerald-800 underline"
                                        >
                                            {ruleNames[item.rule]}
                                        </Link>
                                        <span className="tabular-nums">{money(item.amount_at_risk)}</span>
                                        <Badge>{caseStatusNames[item.status]}</Badge>
                                    </li>
                                ))}
                            </ul>
                        </Card>
                    )}

                    <Card title="Thông tin">
                        <dl className="grid grid-cols-[auto_1fr] gap-x-6 gap-y-2">
                            <Row label="Mã vận đơn">{shipment.carrier_order_code}</Row>
                            <Row label="Người mua">{shipment.buyer_name ?? '—'}</Row>
                            <Row label="Điện thoại">{shipment.buyer_phone ?? '—'}</Row>
                            <Row label="Tiền COD">{codNames[shipment.cod_status]}</Row>
                            <Row label="Hàng hoàn">{returnNames[shipment.return_status]}</Row>
                            <Row label="Giá vốn">{money(shipment.goods_cost)}</Row>
                        </dl>
                        <GoodsCostForm path={path} onSaved={reload} />
                    </Card>
                </div>

                <Card title="Lịch sử (bằng chứng)">
                    <ol className="space-y-4 border-l border-stone-300 pl-4">
                        {shipment.events?.map((event) => (
                            <li key={event.id}>
                                <p className="break-words">{describeEvent(event)}</p>
                                <p className="text-sm text-stone-600">
                                    {dateTime(event.occurred_at)} · {event.actor ?? sourceNames[event.source]}
                                </p>
                                {event.note && <p className="text-sm text-stone-600">{event.note}</p>}
                            </li>
                        ))}
                    </ol>
                </Card>
            </div>
        </>
    );
}

function Row({ label, children }: { label: string; children: ReactNode }) {
    return (
        <>
            <dt className="text-stone-600">{label}</dt>
            <dd className="min-w-0 break-words">{children}</dd>
        </>
    );
}

function Comparison({ shipment }: { shipment: Shipment }) {
    const rows = [
        { label: 'Tiền COD', expected: shipment.expected_cod, actual: shipment.actual_cod, show: money },
        { label: 'Phí ship', expected: shipment.expected_fee, actual: shipment.actual_fee, show: money },
        { label: 'Cân nặng', expected: shipment.expected_weight, actual: shipment.actual_weight, show: weight },
    ];

    return (
        <div className="overflow-x-auto">
            <table className="w-full text-right tabular-nums">
                <thead className="text-sm text-stone-600">
                    <tr>
                        <th className="py-2 text-left font-normal">
                            <span className="sr-only">Khoản</span>
                        </th>
                        <th className="px-2 py-2 font-normal">Dự kiến</th>
                        <th className="px-2 py-2 font-normal">Thực tế</th>
                        <th className="py-2 pl-2 font-normal">Lệch</th>
                    </tr>
                </thead>
                <tbody>
                    {rows.map(({ label, expected, actual, show }) => {
                        const gap = expected === null || actual === null ? null : actual - expected;

                        return (
                            <tr key={label} className={`border-t border-stone-200 ${gap ? 'bg-amber-50 font-semibold' : ''}`}>
                                <th className="py-3 text-left font-normal">{label}</th>
                                <td className="px-2 py-3">{show(expected)}</td>
                                <td className="px-2 py-3">{show(actual)}</td>
                                <td className="py-3 pl-2">{gap === null ? '—' : show(gap)}</td>
                            </tr>
                        );
                    })}
                </tbody>
            </table>
            {shipment.cod_due !== shipment.expected_cod && shipment.expected_cod !== null && (
                <p className="mt-2 text-sm text-stone-600">Số COD phải thu hiện tại: {money(shipment.cod_due)}</p>
            )}
        </div>
    );
}

function GoodsCostForm({ path, onSaved }: { path: string; onSaved: () => void }) {
    const [cost, setCost] = useState('');
    const [error, setError] = useState<string | null>(null);

    const submit = async (event: FormEvent) => {
        event.preventDefault();

        try {
            await api('PATCH', path, { goods_cost: parseMoney(cost) });
            setCost('');
            setError(null);
            onSaved();
        } catch (reason) {
            setError(errorMessage(reason));
        }
    };

    return (
        <form onSubmit={submit} className="mt-4 flex flex-wrap items-start gap-3 border-t border-stone-200 pt-4">
            <Field
                label="Sửa giá vốn (đồng)"
                inputMode="numeric"
                required
                value={cost}
                onChange={(event) => setCost(event.target.value)}
                error={error ?? undefined}
            />
            <Button type="submit" variant="secondary" className="mt-6">
                Lưu
            </Button>
        </form>
    );
}

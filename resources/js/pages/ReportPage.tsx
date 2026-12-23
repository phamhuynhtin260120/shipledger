import { useState } from 'react';
import { ruleNames, type CaseRule } from '../cases';
import { useShop } from '../components/ShopLayout';
import { Field, Loading, PageTitle, Stat } from '../components/ui';
import { money } from '../format';
import { useLoad } from '../useLoad';

type Report = {
    month: string;
    rows: { rule: CaseRule; closed_count: number; recovered: number; lost: number; at_risk: number }[];
    total: { recovered: number; lost: number; at_risk: number };
};

export default function ReportPage() {
    const shop = useShop();
    const [month, setMonth] = useState('');
    const { data, error, reload } = useLoad<Report>(`/shops/${shop.id}/report${month && `?month=${month}`}`);

    if (!data) {
        return <Loading error={error} onRetry={reload} />;
    }

    return (
        <>
            <PageTitle>Báo cáo</PageTitle>

            <div className="mb-5 max-w-xs">
                <Field
                    label="Tháng đóng vụ việc"
                    type="month"
                    value={month || data.month}
                    onChange={(event) => setMonth(event.target.value)}
                />
            </div>

            <div className="mb-6 grid gap-3 sm:grid-cols-3">
                <Stat label="Đã cứu" value={money(data.total.recovered)} />
                <Stat label="Đã mất" value={money(data.total.lost)} />
                <Stat label="Còn nguy cơ (lúc này)" value={money(data.total.at_risk)} />
            </div>

            <div className="overflow-x-auto rounded-xl border border-stone-200 bg-white">
                <table className="w-full min-w-xl text-right tabular-nums">
                    <thead className="text-sm text-stone-600">
                        <tr>
                            <th className="p-3 text-left font-normal">Loại vụ việc</th>
                            <th className="p-3 font-normal">Đã đóng</th>
                            <th className="p-3 font-normal">Đã cứu</th>
                            <th className="p-3 font-normal">Đã mất</th>
                            <th className="p-3 font-normal">Còn nguy cơ</th>
                        </tr>
                    </thead>
                    <tbody>
                        {data.rows.map((row) => (
                            <tr key={row.rule} className="border-t border-stone-200">
                                <th className="p-3 text-left font-normal">{ruleNames[row.rule]}</th>
                                <td className="p-3">{row.closed_count}</td>
                                <td className="p-3">{money(row.recovered)}</td>
                                <td className="p-3">{money(row.lost)}</td>
                                <td className="p-3">{money(row.at_risk)}</td>
                            </tr>
                        ))}
                    </tbody>
                </table>
            </div>
        </>
    );
}

import { useState } from 'react';
import { Link } from 'react-router-dom';
import { caseStatusNames, describeCase, subjectName, type LossCase } from '../cases';
import Pager from '../components/Pager';
import { useShop } from '../components/ShopLayout';
import { Badge, Empty, Loading, PageTitle, SelectField, Stat } from '../components/ui';
import { money } from '../format';
import type { Page } from '../shipments';
import { useLoad } from '../useLoad';

type CasePage = Page<LossCase> & {
    summary: { at_risk: number; open_count: number; recovered_this_month: number | null };
};

export default function CasesPage() {
    const shop = useShop();
    const [view, setView] = useState('active');
    const [page, setPage] = useState(1);
    const { data, error, reload } = useLoad<CasePage>(`/shops/${shop.id}/cases?view=${view}&page=${page}`);

    if (!data) {
        return <Loading error={error} onRetry={reload} />;
    }

    const { summary } = data;

    return (
        <>
            <PageTitle>Cần xử lý hôm nay</PageTitle>

            <div className="mb-6 grid gap-3 sm:grid-cols-3">
                <Stat label="Nguy cơ mất" value={money(summary.at_risk)} />
                <Stat label="Vụ việc đang mở" value={summary.open_count} />
                {summary.recovered_this_month !== null && (
                    <Stat label="Đã cứu tháng này" value={money(summary.recovered_this_month)} />
                )}
            </div>

            <div className="mb-4 max-w-xs">
                <SelectField
                    label="Đang xem"
                    value={view}
                    onChange={(value) => {
                        setPage(1);
                        setView(value);
                    }}
                    options={{ active: 'Đang mở, tiền nhiều trước', done: 'Đã xong' }}
                />
            </div>

            {data.data.length === 0 ? (
                <Empty>
                    {view === 'active' ? 'Không có vụ việc nào cần xử lý.' : 'Chưa có vụ việc nào được đóng.'}
                </Empty>
            ) : (
                <>
                    <ul className="space-y-2">
                        {data.data.map((item) => (
                            <li key={item.id}>
                                <Link
                                    to={`/shops/${shop.id}/cases/${item.id}`}
                                    className="flex flex-wrap items-center gap-x-6 gap-y-2 rounded-xl border border-stone-200 bg-white p-4 hover:border-emerald-700"
                                >
                                    <span className="w-28 text-lg font-semibold tabular-nums">
                                        {money(item.amount_at_risk)}
                                    </span>
                                    <div className="min-w-0 flex-1 basis-56">
                                        <p className="font-medium">{describeCase(item)}</p>
                                        <p className="text-sm break-all text-stone-600">
                                            {subjectName(item)}
                                            {item.assignee && ` · ${item.assignee}`}
                                        </p>
                                    </div>
                                    <Badge tone={item.status === 'closed' ? 'good' : 'neutral'}>
                                        {caseStatusNames[item.status]}
                                    </Badge>
                                    {view === 'active' && (
                                        <span className="font-medium text-emerald-800">Xử lý</span>
                                    )}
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

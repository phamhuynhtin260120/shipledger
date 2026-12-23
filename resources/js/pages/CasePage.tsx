import { useState } from 'react';
import { Link, useParams } from 'react-router-dom';
import { api, ApiError, errorMessage } from '../api';
import {
    caseActionNames,
    caseStatusNames,
    describeCase,
    ruleNames,
    subjectName,
    subjectPath,
    type CaseStatus,
    type LossCase,
} from '../cases';
import { useShop } from '../components/ShopLayout';
import { Badge, Button, Card, Field, Loading, Notice, PageTitle } from '../components/ui';
import { date, dateTime, money, parseMoney } from '../format';
import { useLoad } from '../useLoad';

export default function CasePage() {
    const shop = useShop();
    const { caseId } = useParams();
    const path = `/shops/${shop.id}/cases/${caseId}`;
    const { data, error, reload } = useLoad<{ data: LossCase }>(path);

    if (!data) {
        return <Loading error={error} onRetry={reload} />;
    }

    const item = data.data;

    return (
        <>
            <PageTitle action={<Badge>{caseStatusNames[item.status]}</Badge>}>{describeCase(item)}</PageTitle>

            <div className="grid items-start gap-5 lg:grid-cols-[3fr_2fr]">
                <div className="space-y-5">
                    <Card>
                        <p className="text-sm text-stone-600">Số tiền nguy cơ mất</p>
                        <p className="mb-4 text-3xl font-semibold tabular-nums">{money(item.amount_at_risk)}</p>
                        <dl className="grid grid-cols-[auto_1fr] gap-x-6 gap-y-2">
                            <dt className="text-stone-600">Loại</dt>
                            <dd>{ruleNames[item.rule]}</dd>
                            <dt className="text-stone-600">Thuộc về</dt>
                            <dd>
                                <Link
                                    to={`/shops/${shop.id}/${subjectPath(item)}`}
                                    className="font-medium break-all text-emerald-800 underline"
                                >
                                    {subjectName(item)}
                                </Link>
                            </dd>
                            <dt className="text-stone-600">Người xử lý</dt>
                            <dd>{item.assignee ?? 'Chưa ai nhận'}</dd>
                            {item.due_at && (
                                <>
                                    <dt className="text-stone-600">Hạn khiếu nại</dt>
                                    <dd>{date(item.due_at)}</dd>
                                </>
                            )}
                            {item.status === 'closed' && (
                                <>
                                    <dt className="text-stone-600">Đã cứu</dt>
                                    <dd>{money(item.recovered_amount)}</dd>
                                    <dt className="text-stone-600">Đã mất</dt>
                                    <dd>{money(item.lost_amount)}</dd>
                                </>
                            )}
                        </dl>
                    </Card>

                    {item.status !== 'closed' && item.status !== 'dismissed' && (
                        <Actions item={item} path={path} onChanged={reload} />
                    )}
                </div>

                <Card title="Lịch sử">
                    <ol className="space-y-4 border-l border-stone-300 pl-4">
                        {item.events?.map((event) => (
                            <li key={event.id}>
                                <p>{caseActionNames[event.action] ?? event.action}</p>
                                {event.note && <p className="break-words text-stone-700">{event.note}</p>}
                                <p className="text-sm text-stone-600">
                                    {dateTime(event.created_at)} · {event.actor ?? 'Hệ thống'}
                                </p>
                            </li>
                        ))}
                    </ol>
                </Card>
            </div>
        </>
    );
}

const nextSteps: Partial<Record<CaseStatus, { status: CaseStatus; label: string }[]>> = {
    open: [{ status: 'in_progress', label: 'Nhận xử lý' }],
    in_progress: [
        { status: 'waiting_carrier', label: 'Đã khiếu nại hãng' },
        { status: 'pending_confirmation', label: 'Đã xong, chờ xác nhận' },
    ],
    waiting_carrier: [
        { status: 'pending_confirmation', label: 'Hãng đã trả lời, chờ xác nhận' },
        { status: 'in_progress', label: 'Xử lý tiếp' },
    ],
    pending_confirmation: [{ status: 'in_progress', label: 'Chưa xong, xử lý tiếp' }],
};

function Actions({ item, path, onChanged }: { item: LossCase; path: string; onChanged: () => void }) {
    const shop = useShop();
    const [note, setNote] = useState('');
    const [recovered, setRecovered] = useState(String(item.amount_at_risk));
    const [error, setError] = useState<string | null>(null);
    const [isSending, setIsSending] = useState(false);

    const isClosing = item.status === 'pending_confirmation';
    const lost = Math.max(0, item.amount_at_risk - parseMoney(recovered));

    const send = async (method: string, url: string, body: object) => {
        setIsSending(true);
        setError(null);

        try {
            await api(method, url, { version: item.version, note: note.trim() || null, ...body });
            setNote('');
            onChanged();
        } catch (reason) {
            setError(errorMessage(reason));

            // Người khác vừa sửa: tải nội dung mới, giữ lại ghi chú đang gõ.
            if (reason instanceof ApiError && reason.status === 409) {
                onChanged();
            }
        } finally {
            setIsSending(false);
        }
    };

    return (
        <Card title={isClosing ? 'Xác nhận đóng vụ việc' : 'Bước tiếp theo'}>
            <div className="space-y-4">
                {isClosing && (
                    <>
                        <Field
                            label="Số tiền đã cứu được (đồng)"
                            inputMode="numeric"
                            value={recovered}
                            onChange={(event) => setRecovered(event.target.value)}
                        />
                        <p>
                            Phần mất: <strong className="tabular-nums">{money(lost)}</strong>
                            {lost > 0 && shop.role !== 'owner' && '. Chỉ chủ shop được chấp nhận mất tiền.'}
                        </p>
                    </>
                )}

                <Field
                    label="Ghi chú"
                    maxLength={1000}
                    value={note}
                    onChange={(event) => setNote(event.target.value)}
                    hint="Ví dụ: mã khiếu nại, tên người đã gọi"
                />

                {error && <Notice>{error}</Notice>}

                <div className="flex flex-wrap gap-3">
                    {isClosing && (
                        <Button
                            disabled={isSending || (lost > 0 && shop.role !== 'owner')}
                            onClick={() => send('POST', `${path}/close`, { recovered_amount: parseMoney(recovered) })}
                        >
                            {lost > 0 ? 'Chấp nhận mất và đóng' : 'Đóng vụ việc'}
                        </Button>
                    )}
                    {nextSteps[item.status]?.map((step, index) => (
                        <Button
                            key={step.status}
                            variant={index === 0 && !isClosing ? 'primary' : 'secondary'}
                            disabled={isSending}
                            onClick={() => send('PATCH', path, { status: step.status })}
                        >
                            {step.label}
                        </Button>
                    ))}
                    <Button
                        variant="secondary"
                        disabled={isSending || note.trim() === ''}
                        onClick={() => send('PATCH', path, {})}
                    >
                        Chỉ lưu ghi chú
                    </Button>
                    {shop.role === 'owner' && ['open', 'in_progress'].includes(item.status) && (
                        <Button
                            variant="danger"
                            disabled={isSending || note.trim() === ''}
                            title="Cần ghi lý do vào ô ghi chú"
                            onClick={() => send('PATCH', path, { status: 'dismissed' })}
                        >
                            Báo nhầm
                        </Button>
                    )}
                </div>
            </div>
        </Card>
    );
}

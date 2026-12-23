import { useState, type FormEvent } from 'react';
import { api, errorMessage } from '../api';
import { useAuth, type Role } from '../auth';
import GhnCard from '../components/GhnCard';
import { roleNames, useShop } from '../components/ShopLayout';
import { Button, Card, Field, Loading, Notice, PageTitle, SelectField } from '../components/ui';
import { useLoad } from '../useLoad';

type Member = { id: number; name: string; email: string; role: Role };
type Rules = { l1_days: number; l3_tolerance: number; l4_days: number };

export default function SettingsPage() {
    return (
        <>
            <PageTitle>Cài đặt</PageTitle>
            <div className="space-y-5">
                <GhnCard />
                <RulesCard />
                <MembersCard />
            </div>
        </>
    );
}

function RulesCard() {
    const shop = useShop();
    const { data, error, reload } = useLoad<{ rules: Rules }>(`/shops/${shop.id}`);
    const [message, setMessage] = useState<{ tone: 'error' | 'good'; text: string } | null>(null);

    const save = async (event: FormEvent<HTMLFormElement>) => {
        event.preventDefault();
        const rules = Object.fromEntries(new FormData(event.currentTarget));

        try {
            await api('PATCH', `/shops/${shop.id}`, { rules });
            setMessage({ tone: 'good', text: 'Đã lưu. Mức mới áp dụng từ lần kiểm tra tiếp theo.' });
        } catch (reason) {
            setMessage({ tone: 'error', text: errorMessage(reason) });
        }
    };

    return (
        <Card title="Mức cảnh báo">
            {!data ? (
                <Loading error={error} onRetry={reload} />
            ) : (
                <form onSubmit={save} className="grid gap-4 sm:grid-cols-3">
                    <Field
                        label="Tiền chưa về sau (ngày)"
                        name="l1_days"
                        type="number"
                        min={0}
                        max={60}
                        required
                        defaultValue={data.rules.l1_days}
                        hint="Tính từ ngày giao"
                    />
                    <Field
                        label="Phí tăng quá (đồng)"
                        name="l3_tolerance"
                        type="number"
                        min={0}
                        max={1000000}
                        required
                        defaultValue={data.rules.l3_tolerance}
                        hint="Lệch ít hơn mức này thì bỏ qua"
                    />
                    <Field
                        label="Hàng hoàn chưa về sau (ngày)"
                        name="l4_days"
                        type="number"
                        min={0}
                        max={60}
                        required
                        defaultValue={data.rules.l4_days}
                        hint="Tính từ ngày hãng báo đã hoàn"
                    />
                    <div className="space-y-3 sm:col-span-3">
                        {message && <Notice tone={message.tone}>{message.text}</Notice>}
                        <Button type="submit">Lưu mức cảnh báo</Button>
                    </div>
                </form>
            )}
        </Card>
    );
}

function MembersCard() {
    const shop = useShop();
    const { user, refresh } = useAuth();
    const { data, error, reload } = useLoad<{ data: Member[] }>(`/shops/${shop.id}/members`);
    const [email, setEmail] = useState('');
    const [role, setRole] = useState<string>('staff');
    const [problem, setProblem] = useState<string | null>(null);

    const run = async (work: () => Promise<unknown>) => {
        try {
            await work();
            setProblem(null);
            setEmail('');
            reload();
            await refresh();
        } catch (reason) {
            setProblem(errorMessage(reason));
        }
    };

    const remove = (member: Member) => {
        if (window.confirm(`Xóa ${member.name} khỏi shop?`)) {
            void run(() => api('DELETE', `/shops/${shop.id}/members/${member.id}`));
        }
    };

    return (
        <Card title="Người trong shop">
            {!data ? (
                <Loading error={error} onRetry={reload} />
            ) : (
                <ul className="divide-y divide-stone-200">
                    {data.data.map((member) => (
                        <li key={member.id} className="flex flex-wrap items-center justify-between gap-2 py-3">
                            <div className="min-w-0">
                                <p className="font-medium">
                                    {member.name}
                                    {member.email === user?.email && ' (bạn)'}
                                </p>
                                <p className="break-all text-sm text-stone-600">
                                    {member.email} · {roleNames[member.role]}
                                </p>
                            </div>
                            <Button
                                variant="danger"
                                aria-label={`Xóa ${member.name}`}
                                onClick={() => remove(member)}
                            >
                                Xóa
                            </Button>
                        </li>
                    ))}
                </ul>
            )}

            <form
                className="mt-4 grid items-start gap-3 border-t border-stone-200 pt-4 sm:grid-cols-[1fr_12rem_auto]"
                onSubmit={(event) => {
                    event.preventDefault();
                    void run(() => api('POST', `/shops/${shop.id}/members`, { email, role }));
                }}
            >
                <Field
                    label="Thêm người bằng email"
                    type="email"
                    required
                    value={email}
                    onChange={(event) => setEmail(event.target.value)}
                    hint="Người đó cần có tài khoản ShipLedger trước."
                />
                <SelectField label="Vai trò" value={role} onChange={setRole} options={roleNames} />
                <Button type="submit" variant="secondary" className="sm:mt-6">
                    Thêm
                </Button>
            </form>
            {problem && <Notice>{problem}</Notice>}
        </Card>
    );
}

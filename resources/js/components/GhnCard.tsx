import { useState, type FormEvent } from 'react';
import { api, errorMessage } from '../api';
import { parseMoney } from '../format';
import { useLoad } from '../useLoad';
import { useShop } from './ShopLayout';
import { Button, Card, Field, Loading, Notice, SelectField } from './ui';

type Account = {
    environment: string;
    carrier_shop_id: string;
    default_goods_cost: number | null;
    token_rejected: boolean;
};
type Webhook = { url: string; header: string; secret: string };

export default function GhnCard() {
    const shop = useShop();
    const { data, error, reload } = useLoad<{ account: Account | null }>(`/shops/${shop.id}/carrier-accounts/ghn`);

    return (
        <Card title="Kết nối Giao Hàng Nhanh">
            {!data ? <Loading error={error} onRetry={reload} /> : <GhnForm account={data.account} onSaved={reload} />}
        </Card>
    );
}

function GhnForm({ account, onSaved }: { account: Account | null; onSaved: () => void }) {
    const shop = useShop();
    const [environment, setEnvironment] = useState(account?.environment ?? 'staging');
    const [webhook, setWebhook] = useState<Webhook | null>(null);
    const [message, setMessage] = useState<{ tone: 'error' | 'good'; text: string } | null>(null);

    const save = async (form: HTMLFormElement, rotate: boolean) => {
        const values = Object.fromEntries(new FormData(form)) as Record<string, string>;

        try {
            const result = await api<{ webhook: Webhook | null }>('PUT', `/shops/${shop.id}/carrier-accounts/ghn`, {
                environment,
                carrier_shop_id: values.carrier_shop_id.trim(),
                token: values.token.trim() || null,
                default_goods_cost: values.default_goods_cost ? parseMoney(values.default_goods_cost) : null,
                rotate_webhook: rotate,
            });
            setWebhook(result.webhook);
            setMessage({ tone: 'good', text: 'Đã lưu kết nối GHN.' });
            onSaved();
        } catch (reason) {
            setMessage({ tone: 'error', text: errorMessage(reason) });
        }
    };

    return (
        <form
            className="space-y-4"
            onSubmit={(event: FormEvent<HTMLFormElement>) => {
                event.preventDefault();
                void save(event.currentTarget, false);
            }}
        >
            {account?.token_rejected && <Notice>GHN đã từ chối token. Hãy nhập token mới.</Notice>}
            <div className="grid gap-4 sm:grid-cols-2">
                <SelectField
                    label="Môi trường"
                    value={environment}
                    onChange={setEnvironment}
                    options={{ staging: 'Thử nghiệm', production: 'Thật' }}
                />
                <Field
                    label="Mã shop trên GHN"
                    name="carrier_shop_id"
                    inputMode="numeric"
                    pattern="\d+"
                    required
                    defaultValue={account?.carrier_shop_id}
                />
                <Field
                    label="Token GHN"
                    name="token"
                    type="password"
                    autoComplete="off"
                    required={!account}
                    hint={account ? 'Để trống thì giữ token cũ' : 'Lấy trong trang quản lý của GHN'}
                />
                <Field
                    label="Giá vốn mặc định (đồng)"
                    name="default_goods_cost"
                    inputMode="numeric"
                    defaultValue={account?.default_goods_cost ?? ''}
                    hint="Dùng cho đơn chưa nhập giá vốn"
                />
            </div>

            {message && <Notice tone={message.tone}>{message.text}</Notice>}

            {webhook && (
                <div className="space-y-2 rounded-lg border border-amber-300 bg-amber-50 p-4">
                    <p className="font-medium">Chép ba dòng này vào phần webhook của GHN. Chúng chỉ hiện một lần.</p>
                    <dl className="space-y-2 text-sm">
                        {[
                            ['Đường dẫn', webhook.url],
                            ['Tên header', webhook.header],
                            ['Giá trị header', webhook.secret],
                        ].map(([label, value]) => (
                            <div key={label}>
                                <dt className="text-stone-700">{label}</dt>
                                <dd className="font-mono break-all select-all">{value}</dd>
                            </div>
                        ))}
                    </dl>
                </div>
            )}

            <div className="flex flex-wrap gap-3">
                <Button type="submit">{account ? 'Lưu kết nối' : 'Kết nối GHN'}</Button>
                {account && (
                    <Button
                        variant="secondary"
                        onClick={(event) => {
                            const form = event.currentTarget.form!;

                            if (window.confirm('Đường dẫn webhook cũ sẽ ngừng hoạt động. Tạo cái mới?')) {
                                void save(form, true);
                            }
                        }}
                    >
                        Tạo đường dẫn webhook mới
                    </Button>
                )}
            </div>
        </form>
    );
}

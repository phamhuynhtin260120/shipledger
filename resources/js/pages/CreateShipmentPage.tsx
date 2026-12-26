import { useRef, useState, type FormEvent } from 'react';
import { Link, useNavigate } from 'react-router-dom';
import { api, ApiError, errorMessage } from '../api';
import { useShop } from '../components/ShopLayout';
import { Badge, Button, Card, Empty, Field, Loading, Notice, PageTitle, SelectField } from '../components/ui';
import { money, parseMoney } from '../format';
import { useLoad } from '../useLoad';

type Place = { id: number; name: string };
type FormOptions = {
    environment: 'staging' | 'production' | null;
    default_goods_cost: number | null;
    provinces: Place[];
};

/** Mã cố định cho một lần mở form: bấm gửi bao nhiêu lần thì GHN vẫn chỉ thấy một đơn. */
function newCode(): string {
    const day = new Date().toISOString().slice(2, 10).replaceAll('-', '');
    const random = crypto.getRandomValues(new Uint32Array(1))[0].toString(36).toUpperCase().padStart(7, '0');

    return `SL-${day}-${random}`;
}

export default function CreateShipmentPage() {
    const shop = useShop();
    const { data, error, reload } = useLoad<FormOptions>(`/shops/${shop.id}/shipment-form`);

    if (error || !data) {
        return <Loading error={error} onRetry={reload} />;
    }

    if (data.environment === null) {
        return (
            <>
                <PageTitle>Tạo đơn mới</PageTitle>
                <Empty>
                    <p>Shop chưa kết nối GHN nên chưa tạo đơn được.</p>
                    {shop.role === 'owner' ? (
                        <Link to={`/shops/${shop.id}/settings`} className="mt-2 inline-block text-emerald-800 underline">
                            Kết nối GHN trong Cài đặt
                        </Link>
                    ) : (
                        <p className="mt-2">Hãy nhờ chủ shop kết nối trong Cài đặt.</p>
                    )}
                </Empty>
            </>
        );
    }

    return <ShipmentForm options={data} />;
}

function ShipmentForm({ options }: { options: FormOptions }) {
    const shop = useShop();
    const navigate = useNavigate();
    const form = useRef<HTMLFormElement>(null);
    const isReal = options.environment === 'production';
    const [code, setCode] = useState(newCode);
    const [provinceId, setProvinceId] = useState('');
    const [ward, setWard] = useState('');
    const [payer, setPayer] = useState('shop');
    const [inspection, setInspection] = useState('look');
    const [fee, setFee] = useState<number | null>(null);
    const [error, setError] = useState<ApiError | null>(null);
    const [unfinishedId, setUnfinishedId] = useState<number | null>(null);
    const [busy, setBusy] = useState<'quote' | 'create' | null>(null);

    const values = () => {
        const text = new FormData(form.current!);
        const read = (name: string) => String(text.get(name) ?? '').trim();

        return {
            code: code.trim(),
            buyer_name: read('buyer_name'),
            buyer_phone: read('buyer_phone').replace(/[\s.-]/g, ''),
            address: read('address'),
            province: options.provinces.find((place) => String(place.id) === provinceId)?.name ?? '',
            ward,
            content: read('content'),
            weight: parseMoney(read('weight')),
            length: parseMoney(read('length')),
            width: parseMoney(read('width')),
            height: parseMoney(read('height')),
            cod: parseMoney(read('cod')),
            goods_cost: read('goods_cost') === '' ? null : parseMoney(read('goods_cost')),
            fee_payer: payer,
            inspection,
            note: read('note') || null,
        };
    };

    const run = async (kind: 'quote' | 'create', action: () => Promise<void>) => {
        setBusy(kind);
        setError(null);

        try {
            await action();
        } catch (reason) {
            const failure = reason instanceof ApiError ? reason : new ApiError(0, errorMessage(reason));
            const requestId = (failure.body as { request_id?: number } | null)?.request_id;
            setError(failure);
            setUnfinishedId((current) => (failure.status === 409 && requestId ? requestId : current));
        } finally {
            setBusy(null);
        }
    };

    const quote = () => {
        if (form.current!.reportValidity()) {
            void run('quote', async () => {
                const result = await api<{ fee: number }>('POST', `/shops/${shop.id}/shipments/quote`, values());
                setFee(result.fee);
            });
        }
    };

    const create = (event: FormEvent) => {
        event.preventDefault();

        if (isReal && !window.confirm('Đây là môi trường THẬT. GHN sẽ tới lấy hàng và có thể tính phí. Tạo đơn?')) {
            return;
        }

        void run('create', async () => {
            const result = await api<{ data: { id: number } }>('POST', `/shops/${shop.id}/shipments`, values());
            navigate(`/shops/${shop.id}/shipments/${result.data.id}`);
        });
    };

    const retry = () =>
        void run('create', async () => {
            const result = await api<{ data: { id: number } }>(
                'POST',
                `/shops/${shop.id}/shipment-requests/${unfinishedId}/retry`,
            );
            navigate(`/shops/${shop.id}/shipments/${result.data.id}`);
        });

    const fieldError = (name: string) => error?.fields[name]?.[0];

    return (
        <>
            <PageTitle
                action={
                    <Badge tone={isReal ? 'warn' : 'neutral'}>
                        {isReal ? 'GHN thật: đơn sẽ được lấy và giao' : 'GHN thử nghiệm'}
                    </Badge>
                }
            >
                Tạo đơn mới
            </PageTitle>

            <form ref={form} onSubmit={create} onChange={() => setFee(null)} className="max-w-3xl space-y-5">
                <fieldset disabled={busy !== null || unfinishedId !== null} className="space-y-5">
                    <Card title="Người nhận">
                        <div className="grid gap-x-4 gap-y-2 sm:grid-cols-2">
                            <Field label="Tên" name="buyer_name" required maxLength={255} />
                            <Field
                                label="Số điện thoại"
                                name="buyer_phone"
                                type="tel"
                                required
                                error={fieldError('buyer_phone')}
                            />
                            <SelectField
                                label="Tỉnh, thành phố"
                                required
                                value={provinceId}
                                onChange={(value) => {
                                    setProvinceId(value);
                                    setWard('');
                                }}
                                options={[['', 'Chọn'], ...options.provinces.map((p) => [String(p.id), p.name] as const)]}
                            />
                            <WardField provinceId={provinceId} value={ward} onChange={setWard} />
                            <div className="sm:col-span-2">
                                <Field label="Số nhà, tên đường" name="address" required maxLength={500} />
                            </div>
                        </div>
                    </Card>

                    <Card title="Gói hàng">
                        <Field label="Trong gói có gì" name="content" required maxLength={500} hint="Ví dụ: 2 áo thun" />
                        <div className="mt-2 grid grid-cols-2 gap-x-4 gap-y-2 sm:grid-cols-4">
                            <Field
                                label="Nặng (gram)"
                                name="weight"
                                inputMode="numeric"
                                required
                                hint="Dưới 20 kg"
                                error={fieldError('weight')}
                            />
                            <Field label="Dài (cm)" name="length" inputMode="numeric" required error={fieldError('length')} />
                            <Field label="Rộng (cm)" name="width" inputMode="numeric" required error={fieldError('width')} />
                            <Field label="Cao (cm)" name="height" inputMode="numeric" required error={fieldError('height')} />
                        </div>
                    </Card>

                    <Card title="Tiền và giao hàng">
                        <div className="grid gap-x-4 gap-y-2 sm:grid-cols-2">
                            <Field
                                label="Thu hộ COD (đồng)"
                                name="cod"
                                inputMode="numeric"
                                required
                                hint="Không thu thì ghi 0"
                                error={fieldError('cod')}
                            />
                            <Field
                                label="Giá vốn (đồng)"
                                name="goods_cost"
                                inputMode="numeric"
                                hint={
                                    options.default_goods_cost === null
                                        ? 'Để tính tiền mất nếu hàng thất lạc'
                                        : `Để trống thì dùng ${money(options.default_goods_cost)}`
                                }
                            />
                            <SelectField
                                label="Ai trả phí ship"
                                value={payer}
                                onChange={setPayer}
                                options={{ shop: 'Shop trả', buyer: 'Người nhận trả' }}
                            />
                            <SelectField
                                label="Khi nhận hàng"
                                value={inspection}
                                onChange={setInspection}
                                options={{ none: 'Không cho xem hàng', look: 'Cho xem, không thử', try: 'Cho thử hàng' }}
                            />
                            <Field label="Lời nhắn cho người giao" name="note" maxLength={500} />
                            <Field
                                label="Mã đơn của shop"
                                required
                                maxLength={50}
                                value={code}
                                onChange={(event) => setCode(event.target.value)}
                                hint="Tự tạo sẵn, đổi được"
                                error={fieldError('code')}
                            />
                        </div>
                    </Card>
                </fieldset>

                {error && <Notice>{error.message}</Notice>}
                {fee !== null && <Notice tone="good">Phí ship dự kiến: {money(fee)}</Notice>}

                {unfinishedId === null ? (
                    <div className="flex flex-wrap gap-3">
                        <Button type="submit" disabled={busy !== null}>
                            {busy === 'create' ? 'Đang gửi GHN...' : 'Tạo đơn'}
                        </Button>
                        <Button variant="secondary" disabled={busy !== null} onClick={quote}>
                            {busy === 'quote' ? 'Đang hỏi GHN...' : 'Xem phí ship'}
                        </Button>
                    </div>
                ) : (
                    <Button disabled={busy !== null} onClick={retry}>
                        {busy === 'create' ? 'Đang hỏi GHN...' : 'Thử lại'}
                    </Button>
                )}
            </form>
        </>
    );
}

function WardField({
    provinceId,
    value,
    onChange,
}: {
    provinceId: string;
    value: string;
    onChange: (name: string) => void;
}) {
    if (provinceId === '') {
        return (
            <SelectField
                label="Phường, xã"
                required
                value=""
                onChange={onChange}
                options={{ '': 'Chọn tỉnh, thành phố trước' }}
            />
        );
    }

    // key: đổi tỉnh thì tải lại từ đầu, không hiện nhầm phường của tỉnh cũ.
    return <LoadedWardField key={provinceId} provinceId={provinceId} value={value} onChange={onChange} />;
}

function LoadedWardField({
    provinceId,
    value,
    onChange,
}: {
    provinceId: string;
    value: string;
    onChange: (name: string) => void;
}) {
    const shop = useShop();
    const { data, error, reload } = useLoad<{ wards: Place[] }>(
        `/shops/${shop.id}/shipment-form/provinces/${provinceId}/wards`,
    );

    if (error) {
        return <Loading error={error} onRetry={reload} />;
    }

    return (
        <SelectField
            label="Phường, xã"
            required
            value={value}
            onChange={onChange}
            options={[
                ['', data ? 'Chọn' : 'Đang tải...'],
                ...(data?.wards ?? []).map((ward) => [ward.name, ward.name] as const),
            ]}
        />
    );
}

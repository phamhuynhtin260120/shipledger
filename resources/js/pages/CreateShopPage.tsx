import { useState, type FormEvent } from 'react';
import { useNavigate } from 'react-router-dom';
import { api, errorMessage } from '../api';
import { useAuth, type ShopSummary } from '../auth';
import { Button, Field, Notice } from '../components/ui';

export default function CreateShopPage() {
    const { refresh } = useAuth();
    const navigate = useNavigate();
    const [name, setName] = useState('');
    const [error, setError] = useState<string | null>(null);

    const submit = async (event: FormEvent) => {
        event.preventDefault();

        try {
            const shop = await api<ShopSummary>('POST', '/shops', { name });
            await refresh();
            navigate(`/shops/${shop.id}`);
        } catch (reason) {
            setError(errorMessage(reason));
        }
    };

    return (
        <main className="mx-auto max-w-sm px-4 py-12">
            <h1 className="mb-6 text-2xl font-semibold">Tạo shop</h1>
            <form onSubmit={submit} className="space-y-4">
                {error && <Notice>{error}</Notice>}
                <Field
                    label="Tên shop"
                    required
                    maxLength={120}
                    value={name}
                    onChange={(event) => setName(event.target.value)}
                    hint="Bạn sẽ là chủ shop và có thể mời thêm người sau."
                />
                <Button type="submit" className="w-full">
                    Tạo shop
                </Button>
            </form>
        </main>
    );
}

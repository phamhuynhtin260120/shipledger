import { useEffect, useState } from 'react';

type Health = 'checking' | 'ok' | 'down';

const message: Record<Health, string> = {
    checking: 'Đang kiểm tra...',
    ok: 'Database còn sống',
    down: 'Không kết nối được database',
};

export default function App() {
    const [health, setHealth] = useState<Health>('checking');

    useEffect(() => {
        const check = () =>
            fetch('/api/health/ready')
                .then((response) => setHealth(response.ok ? 'ok' : 'down'))
                .catch(() => setHealth('down'));

        check();
        const timer = setInterval(check, 5000);

        return () => clearInterval(timer);
    }, []);

    return (
        <main className="mx-auto max-w-xl p-8">
            <h1 className="text-2xl font-semibold">ShipLedger</h1>
            <p className="mt-2">{message[health]}</p>
        </main>
    );
}
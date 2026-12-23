import { createContext, useContext, useEffect, useState, type ReactNode } from 'react';
import { api, ApiError, errorMessage } from './api';
import { Loading } from './components/ui';

export type Role = 'owner' | 'staff' | 'warehouse';
export type ShopSummary = { id: number; name: string; role: Role };
export type User = { id: number; name: string; email: string; shops: ShopSummary[] };

type Auth = { user: User | null; setUser: (user: User | null) => void; refresh: () => Promise<void> };

const AuthContext = createContext<Auth | null>(null);

export function AuthProvider({ children }: { children: ReactNode }) {
    const [user, setUser] = useState<User | null>(null);
    const [isReady, setIsReady] = useState(false);
    const [error, setError] = useState<string | null>(null);

    const refresh = async () => {
        try {
            setUser(await api<User>('GET', '/me'));
            setError(null);
            setIsReady(true);
        } catch (reason) {
            // 401 là chuyện bình thường: người này chưa đăng nhập.
            if (reason instanceof ApiError && reason.status === 401) {
                setUser(null);
                setIsReady(true);
            } else {
                setError(errorMessage(reason));
            }
        }
    };

    useEffect(() => {
        void refresh();
    }, []);

    if (!isReady) {
        return (
            <main className="mx-auto max-w-md p-6">
                <Loading error={error} onRetry={refresh} />
            </main>
        );
    }

    return <AuthContext value={{ user, setUser, refresh }}>{children}</AuthContext>;
}

export function useAuth(): Auth {
    const auth = useContext(AuthContext);

    if (!auth) {
        throw new Error('useAuth phải nằm trong AuthProvider');
    }

    return auth;
}

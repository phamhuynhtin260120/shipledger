import { useState, type FormEvent } from 'react';
import { Link } from 'react-router-dom';
import { api, ApiError, errorMessage } from '../api';
import { useAuth, type User } from '../auth';
import { Button, Field, Notice } from '../components/ui';

export default function AuthPage({ mode }: { mode: 'login' | 'register' }) {
    const { setUser } = useAuth();
    const [error, setError] = useState<unknown>(null);
    const [isSending, setIsSending] = useState(false);
    const isRegister = mode === 'register';
    const fields = error instanceof ApiError ? error.fields : {};

    const submit = async (event: FormEvent<HTMLFormElement>) => {
        event.preventDefault();
        setIsSending(true);

        try {
            setUser(await api<User>('POST', `/${mode}`, Object.fromEntries(new FormData(event.currentTarget))));
        } catch (reason) {
            setError(reason);
            setIsSending(false);
        }
    };

    return (
        <main className="mx-auto max-w-sm px-4 py-12">
            <p className="text-lg font-semibold text-emerald-800">ShipLedger</p>
            <h1 className="mt-1 mb-6 text-2xl font-semibold">{isRegister ? 'Tạo tài khoản' : 'Đăng nhập'}</h1>

            <form onSubmit={submit} className="space-y-4">
                {error !== null && Object.keys(fields).length === 0 && <Notice>{errorMessage(error)}</Notice>}
                {isRegister && (
                    <Field label="Tên của bạn" name="name" autoComplete="name" required error={fields.name?.[0]} />
                )}
                <Field
                    label="Email"
                    name="email"
                    type="email"
                    autoComplete="email"
                    required
                    error={fields.email?.[0]}
                />
                <Field
                    label="Mật khẩu"
                    name="password"
                    type="password"
                    autoComplete={isRegister ? 'new-password' : 'current-password'}
                    required
                    hint={isRegister ? 'Ít nhất 8 ký tự' : undefined}
                    error={fields.password?.[0]}
                />
                <Button type="submit" disabled={isSending} className="w-full">
                    {isSending ? 'Đang gửi...' : isRegister ? 'Tạo tài khoản' : 'Đăng nhập'}
                </Button>
            </form>

            <p className="mt-6 text-stone-700">
                {isRegister ? 'Đã có tài khoản? ' : 'Chưa có tài khoản? '}
                <Link className="font-medium text-emerald-800 underline" to={isRegister ? '/login' : '/register'}>
                    {isRegister ? 'Đăng nhập' : 'Tạo tài khoản'}
                </Link>
            </p>
        </main>
    );
}

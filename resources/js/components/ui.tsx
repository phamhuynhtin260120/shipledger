import { useId, type ButtonHTMLAttributes, type InputHTMLAttributes, type ReactNode } from 'react';

type Variant = 'primary' | 'secondary' | 'danger';

const variants: Record<Variant, string> = {
    primary: 'bg-emerald-700 text-white hover:bg-emerald-800',
    secondary: 'border border-stone-300 bg-white text-stone-800 hover:bg-stone-100',
    danger: 'border border-red-300 bg-white text-red-700 hover:bg-red-50',
};

export function Button({
    variant = 'primary',
    className = '',
    ...props
}: ButtonHTMLAttributes<HTMLButtonElement> & { variant?: Variant }) {
    return (
        <button
            type="button"
            className={`min-h-11 rounded-lg px-4 py-2 font-medium focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-emerald-700 disabled:opacity-50 ${variants[variant]} ${className}`}
            {...props}
        />
    );
}

export function Field({
    label,
    hint,
    error,
    ...props
}: InputHTMLAttributes<HTMLInputElement> & { label: string; hint?: string; error?: string }) {
    const id = useId();

    return (
        <div>
            <label htmlFor={id} className="mb-1 block text-sm font-medium">
                {label}
            </label>
            <input
                id={id}
                aria-invalid={Boolean(error)}
                aria-describedby={`${id}-note`}
                className="min-h-11 w-full rounded-lg border border-stone-300 bg-white px-3 py-2 aria-invalid:border-red-600"
                {...props}
            />
            <p id={`${id}-note`} className={`mt-1 text-sm ${error ? 'text-red-700' : 'text-stone-600'}`}>
                {error ?? hint}
            </p>
        </div>
    );
}

export function SelectField({
    label,
    value,
    onChange,
    options,
    required = false,
}: {
    label: string;
    value: string;
    onChange: (value: string) => void;
    /** Dùng mảng khi khóa là số: JavaScript luôn xếp lại khóa số của object. */
    options: Record<string, string> | readonly (readonly [string, string])[];
    required?: boolean;
}) {
    const id = useId();
    const entries = Array.isArray(options) ? options : Object.entries(options);

    return (
        <div>
            <label htmlFor={id} className="mb-1 block text-sm font-medium">
                {label}
            </label>
            <select
                id={id}
                required={required}
                value={value}
                onChange={(event) => onChange(event.target.value)}
                className="min-h-11 w-full rounded-lg border border-stone-300 bg-white px-3 py-2"
            >
                {entries.map(([key, text]) => (
                    <option key={key} value={key}>
                        {text}
                    </option>
                ))}
            </select>
        </div>
    );
}

export function Card({ title, children }: { title?: string; children: ReactNode }) {
    return (
        <section className="rounded-xl border border-stone-200 bg-white p-4 sm:p-5">
            {title && <h2 className="mb-3 text-lg font-semibold">{title}</h2>}
            {children}
        </section>
    );
}

export function Stat({ label, value }: { label: string; value: string | number }) {
    return (
        <div className="rounded-xl border border-stone-200 bg-white p-4">
            <p className="text-sm text-stone-600">{label}</p>
            <p className="mt-1 text-2xl font-semibold tabular-nums">{value}</p>
        </div>
    );
}

export function Badge({ children, tone = 'neutral' }: { children: ReactNode; tone?: 'neutral' | 'good' | 'warn' }) {
    const tones = {
        neutral: 'bg-stone-100 text-stone-800',
        good: 'bg-emerald-100 text-emerald-900',
        warn: 'bg-amber-100 text-amber-900',
    };

    return (
        <span className={`inline-block rounded-md px-2 py-0.5 text-sm whitespace-nowrap ${tones[tone]}`}>
            {children}
        </span>
    );
}

export function Notice({ children, tone = 'error' }: { children: ReactNode; tone?: 'error' | 'good' }) {
    return (
        <p
            role={tone === 'error' ? 'alert' : 'status'}
            className={`rounded-lg px-4 py-3 ${tone === 'error' ? 'bg-red-50 text-red-800' : 'bg-emerald-50 text-emerald-900'}`}
        >
            {children}
        </p>
    );
}

/** Ba tình huống trước khi có dữ liệu: lỗi, đang tải, trống. */
export function Loading({ error, onRetry }: { error: string | null; onRetry: () => void }) {
    if (error) {
        return (
            <div className="space-y-3">
                <Notice>{error}</Notice>
                <Button variant="secondary" onClick={onRetry}>
                    Thử lại
                </Button>
            </div>
        );
    }

    return (
        <p role="status" className="py-8 text-stone-600">
            Đang tải...
        </p>
    );
}

export function Empty({ children }: { children: ReactNode }) {
    return (
        <div className="rounded-xl border border-dashed border-stone-300 px-4 py-10 text-center text-stone-600">
            {children}
        </div>
    );
}

export function PageTitle({ children, action }: { children: ReactNode; action?: ReactNode }) {
    return (
        <div className="mb-5 flex flex-wrap items-center justify-between gap-3">
            <h1 className="text-2xl font-semibold">{children}</h1>
            {action}
        </div>
    );
}

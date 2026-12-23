import { Button } from './ui';

export default function Pager({
    meta,
    onChange,
}: {
    meta: { current_page: number; last_page: number; total: number };
    onChange: (page: number) => void;
}) {
    if (meta.last_page <= 1) {
        return null;
    }

    return (
        <div className="mt-4 flex items-center justify-between gap-3">
            <Button
                variant="secondary"
                disabled={meta.current_page === 1}
                onClick={() => onChange(meta.current_page - 1)}
            >
                Trang trước
            </Button>
            <span className="text-sm text-stone-600">
                Trang {meta.current_page}/{meta.last_page}
            </span>
            <Button
                variant="secondary"
                disabled={meta.current_page === meta.last_page}
                onClick={() => onChange(meta.current_page + 1)}
            >
                Trang sau
            </Button>
        </div>
    );
}

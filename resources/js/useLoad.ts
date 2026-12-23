import { useCallback, useEffect, useState } from 'react';
import { api, errorMessage } from './api';

/** Tải dữ liệu khi mở trang. Đổi path thì tải lại, kết quả của path cũ bị bỏ qua. */
export function useLoad<T>(path: string) {
    const [data, setData] = useState<T | null>(null);
    const [error, setError] = useState<string | null>(null);
    const [version, setVersion] = useState(0);

    useEffect(() => {
        let isCurrent = true;

        api<T>('GET', path)
            .then((result) => {
                if (isCurrent) {
                    setData(result);
                    setError(null);
                }
            })
            .catch((reason) => {
                if (isCurrent) {
                    setError(errorMessage(reason));
                }
            });

        return () => {
            isCurrent = false;
        };
    }, [path, version]);

    const reload = useCallback(() => setVersion((current) => current + 1), []);

    return { data, error, reload };
}

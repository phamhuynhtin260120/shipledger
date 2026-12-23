import { useEffect, useState } from 'react';

/** Hỏi máy chủ mỗi 15 giây. Chỉ hiện chữ khi có chuyện. */
export default function HealthBanner() {
    const [isDown, setIsDown] = useState(false);

    useEffect(() => {
        const check = () =>
            fetch('/api/health/ready')
                .then((response) => setIsDown(!response.ok))
                .catch(() => setIsDown(true));

        check();
        const timer = setInterval(check, 15000);

        return () => clearInterval(timer);
    }, []);

    if (!isDown) {
        return null;
    }

    return (
        <p role="alert" className="bg-red-700 px-4 py-2 text-center text-white">
            Không kết nối được database. Dữ liệu trên màn hình có thể đã cũ.
        </p>
    );
}

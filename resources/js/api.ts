/** Mọi lần gọi API đều đi qua file này: gửi cookie, chống CSRF, đổi lỗi thành ApiError. */

export class ApiError extends Error {
    constructor(
        public status: number,
        message: string,
        public fields: Record<string, string[]> = {},
        public body: unknown = null,
    ) {
        super(message);
    }
}

const defaultMessages: Record<number, string> = {
    401: 'Phiên đăng nhập đã hết. Hãy đăng nhập lại.',
    403: 'Bạn không có quyền làm việc này.',
    404: 'Không tìm thấy dữ liệu.',
    413: 'File quá lớn.',
    429: 'Bạn thao tác quá nhanh. Hãy đợi một lát.',
};

function readCookie(name: string): string {
    const found = document.cookie.split('; ').find((part) => part.startsWith(`${name}=`));

    return found ? decodeURIComponent(found.slice(name.length + 1)) : '';
}

async function send(method: string, path: string, body?: unknown): Promise<Response> {
    const isFile = body instanceof FormData;

    return fetch(`/api${path}`, {
        method,
        headers: {
            Accept: 'application/json',
            'X-XSRF-TOKEN': readCookie('XSRF-TOKEN'),
            ...(body && !isFile ? { 'Content-Type': 'application/json' } : {}),
        },
        body: isFile ? body : body ? JSON.stringify(body) : undefined,
    });
}

export async function api<T>(method: string, path: string, body?: unknown): Promise<T> {
    let response: Response;

    try {
        if (method !== 'GET' && !readCookie('XSRF-TOKEN')) {
            await fetch('/sanctum/csrf-cookie');
        }

        response = await send(method, path, body);

        // 419: mã CSRF đã cũ. Xin mã mới rồi thử lại đúng một lần.
        if (response.status === 419) {
            await fetch('/sanctum/csrf-cookie');
            response = await send(method, path, body);
        }
    } catch {
        throw new ApiError(0, 'Không kết nối được máy chủ. Hãy kiểm tra mạng rồi thử lại.');
    }

    if (response.status === 204) {
        return undefined as T;
    }

    const data = await response.json().catch(() => null);

    if (!response.ok) {
        const message =
            defaultMessages[response.status] ??
            (response.status >= 500 ? 'Máy chủ đang gặp lỗi. Hãy thử lại sau.' : 'Có lỗi xảy ra.');

        throw new ApiError(
            response.status,
            [409, 422, 429].includes(response.status) ? (data?.message ?? message) : message,
            data?.errors,
            data,
        );
    }

    return data as T;
}

export function errorMessage(error: unknown): string {
    return error instanceof ApiError ? error.message : 'Có lỗi xảy ra.';
}

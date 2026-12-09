/**
 * Klien HTTP JSON same-origin untuk endpoint SalesPO (sesi cookie + CSRF).
 *
 * - Cookie sesi dikirim otomatis (credentials: same-origin).
 * - CSRF: browser modern mengirim Sec-Fetch-Site: same-origin (diterima Laravel 13);
 *   token X-XSRF-TOKEN dari cookie ikut dikirim sebagai cadangan.
 * - Kesalahan dinormalkan menjadi ApiError dengan pesan berbahasa Indonesia.
 */

export type FieldErrors = Record<string, string>;

export class ApiError extends Error {
    readonly status: number;
    readonly errors: FieldErrors;
    readonly retryAfter: number | null;

    constructor(
        status: number,
        message: string,
        errors: FieldErrors = {},
        retryAfter: number | null = null,
    ) {
        super(message);
        this.name = 'ApiError';
        this.status = status;
        this.errors = errors;
        this.retryAfter = retryAfter;
    }

    /** Tidak ada respons dari server (offline, DNS, timeout). */
    get isNetwork(): boolean {
        return this.status === 0;
    }

    /** Sesi habis / belum login — pengguna perlu masuk lagi. */
    get isAuth(): boolean {
        return this.status === 401 || this.status === 419;
    }

    /** Gangguan sementara yang aman dicoba ulang. */
    get isTransient(): boolean {
        return (
            this.status === 0 ||
            this.status === 408 ||
            this.status === 429 ||
            this.status >= 500
        );
    }
}

export type ApiResponse<T> = {
    status: number;
    data: T;
    headers: Headers;
};

export type ApiOptions = {
    method?: 'GET' | 'POST' | 'PUT' | 'PATCH' | 'DELETE';
    body?: unknown;
    headers?: Record<string, string>;
    signal?: AbortSignal;
    /** Batas waktu (ms). Default 20 detik. */
    timeout?: number;
};

const DEFAULT_MESSAGES: Record<number, string> = {
    0: 'Tidak dapat terhubung ke server. Periksa koneksi internet Anda.',
    401: 'Sesi Anda berakhir. Silakan masuk kembali.',
    403: 'Anda tidak memiliki akses untuk tindakan ini.',
    404: 'Data tidak ditemukan.',
    408: 'Server terlalu lama merespons. Coba lagi.',
    409: 'Data telah berubah. Muat ulang lalu coba lagi.',
    413: 'Data yang dikirim terlalu besar.',
    419: 'Sesi Anda berakhir. Muat ulang halaman lalu masuk kembali.',
    422: 'Periksa kembali isian Anda.',
    429: 'Terlalu banyak permintaan. Tunggu sebentar lalu coba lagi.',
    500: 'Terjadi gangguan pada server. Coba lagi beberapa saat lagi.',
    503: 'Server sedang dalam pemeliharaan. Coba lagi nanti.',
};

export function messageForStatus(status: number): string {
    return (
        DEFAULT_MESSAGES[status] ??
        (status >= 500
            ? DEFAULT_MESSAGES[500]
            : 'Permintaan tidak dapat diproses.')
    );
}

/** Pesan bawaan framework (bahasa Inggris) diganti pesan Indonesia yang lebih jelas. */
const GENERIC_MESSAGES = new Set([
    'Unauthenticated.',
    'This action is unauthorized.',
    'CSRF token mismatch.',
    'Too Many Attempts.',
    'Not Found',
    'Forbidden',
    'Server Error',
    'Service Unavailable',
    'Page Expired',
]);

function isGenericMessage(message: string): boolean {
    return (
        GENERIC_MESSAGES.has(message) ||
        message.startsWith('No query results for model')
    );
}

function xsrfToken(): string | null {
    const match = document.cookie.match(/(?:^|;\s*)XSRF-TOKEN=([^;]*)/);

    return match ? decodeURIComponent(match[1]) : null;
}

function flattenErrors(errors: unknown): FieldErrors {
    const result: FieldErrors = {};

    if (errors === null || typeof errors !== 'object') {
        return result;
    }

    for (const [key, value] of Object.entries(errors)) {
        if (Array.isArray(value) && typeof value[0] === 'string') {
            result[key] = value[0];
        } else if (typeof value === 'string') {
            result[key] = value;
        }
    }

    return result;
}

function retryAfterSeconds(headers: Headers): number | null {
    const value = headers.get('Retry-After');

    if (value === null) {
        return null;
    }

    const seconds = Number(value);

    if (Number.isFinite(seconds)) {
        return Math.max(0, seconds);
    }

    const date = Date.parse(value);

    return Number.isNaN(date)
        ? null
        : Math.max(0, Math.round((date - Date.now()) / 1000));
}

export async function api<T = unknown>(
    url: string,
    options: ApiOptions = {},
): Promise<ApiResponse<T>> {
    const controller = new AbortController();
    const timeout = window.setTimeout(
        () => controller.abort(),
        options.timeout ?? 20000,
    );
    const abort = () => controller.abort();
    options.signal?.addEventListener('abort', abort, { once: true });

    const headers: Record<string, string> = {
        Accept: 'application/json',
        'X-Requested-With': 'XMLHttpRequest',
        ...options.headers,
    };

    const token = xsrfToken();

    if (token !== null) {
        headers['X-XSRF-TOKEN'] = token;
    }

    let body: string | undefined;

    if (options.body !== undefined) {
        headers['Content-Type'] = 'application/json';
        body = JSON.stringify(options.body);
    }

    let response: Response;

    try {
        response = await fetch(url, {
            method: options.method ?? 'GET',
            headers,
            body,
            credentials: 'same-origin',
            cache: 'no-store',
            redirect: 'follow',
            signal: controller.signal,
        });
    } catch (error) {
        if (options.signal?.aborted) {
            throw error;
        }

        throw new ApiError(
            0,
            controller.signal.aborted
                ? messageForStatus(408)
                : messageForStatus(0),
        );
    } finally {
        window.clearTimeout(timeout);
        options.signal?.removeEventListener('abort', abort);
    }

    // Dialihkan ke halaman login (sesi habis) → anggap 401.
    if (response.redirected && new URL(response.url).pathname === '/login') {
        throw new ApiError(401, messageForStatus(401));
    }

    if (response.status === 304) {
        return {
            status: 304,
            data: null as T,
            headers: response.headers,
        };
    }

    const isJson = (response.headers.get('Content-Type') ?? '').includes(
        'application/json',
    );
    let payload: unknown = null;

    if (isJson) {
        try {
            payload = await response.json();
        } catch {
            payload = null;
        }
    }

    if (!response.ok) {
        const data = (payload ?? {}) as {
            message?: unknown;
            errors?: unknown;
        };
        const errors = flattenErrors(data.errors);
        const serverMessage =
            typeof data.message === 'string' &&
            data.message !== '' &&
            !isGenericMessage(data.message)
                ? data.message
                : null;

        // Pesan validasi pertama lebih jelas dari ringkasan "(dan N kesalahan lainnya)".
        const message =
            response.status === 422
                ? (Object.values(errors)[0] ??
                  serverMessage ??
                  messageForStatus(422))
                : response.status >= 500
                  ? messageForStatus(response.status)
                  : (serverMessage ?? messageForStatus(response.status));

        throw new ApiError(
            response.status,
            message,
            errors,
            retryAfterSeconds(response.headers),
        );
    }

    if (!isJson) {
        // Respons HTML (mis. halaman offline dari service worker) bukan data API.
        throw new ApiError(0, messageForStatus(0));
    }

    return {
        status: response.status,
        data: payload as T,
        headers: response.headers,
    };
}

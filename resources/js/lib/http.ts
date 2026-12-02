export interface HttpError extends Error {
    status: number;
    code?: string;
    payload?: unknown;
}

export interface RequestOptions extends RequestInit {
    timeoutMs?: number;
    correlationId?: string;
    idempotencyKey?: string;
    deviceId?: string;
}

export function getCsrfToken(): string {
    const meta = document.querySelector<HTMLMetaElement>('meta[name="csrf-token"]');
    return meta?.content ?? '';
}

export async function apiRequest<T>(url: string, options: RequestOptions = {}): Promise<T> {
    const {
        timeoutMs = 15000,
        correlationId = crypto.randomUUID(),
        idempotencyKey,
        deviceId,
        headers,
        ...rest
    } = options;
    const controller = new AbortController();
    const timer = setTimeout(() => controller.abort(), timeoutMs);

    const requestHeaders: Record<string, string> = {
        Accept: 'application/json',
        'Content-Type': 'application/json',
        'X-CSRF-TOKEN': getCsrfToken(),
        'X-Correlation-ID': correlationId,
        'X-Requested-With': 'XMLHttpRequest',
    };

    if (idempotencyKey) {
        requestHeaders['X-Idempotency-Key'] = idempotencyKey;
    }
    if (deviceId) {
        requestHeaders['X-Device-Id'] = deviceId;
    }

    try {
        const response = await fetch(url, {
            ...rest,
            signal: controller.signal,
            credentials: 'same-origin',
            headers: {
                ...requestHeaders,
                ...(headers as Record<string, string> | undefined),
            },
        });

        const text = await response.text();
        let data: unknown = null;
        try {
            data = text ? JSON.parse(text) : null;
        } catch {
            data = text;
        }

        if (!response.ok) {
            const err = new Error(`HTTP ${response.status}`) as HttpError;
            err.status = response.status;
            err.payload = data;
            if (response.status === 419 || response.status === 401) {
                err.code = 'AUTH_EXPIRED';
            } else if (response.status === 409) {
                err.code = 'CONFLICT';
            }
            throw err;
        }

        return data as T;
    } finally {
        clearTimeout(timer);
    }
}

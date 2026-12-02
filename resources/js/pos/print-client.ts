import type { InvoicePayload } from '../../../tools/print-bridge/src/escpos';

export interface PrintBridgeClientOptions {
    bridgeUrl: string;
    deviceToken: string;
    printerId: string;
}

export interface PrintDispatchResult {
    printed: boolean;
    fallbackUsed: boolean;
    error?: string;
}

export async function dispatchPrintJob(
    options: PrintBridgeClientOptions,
    job: InvoicePayload,
    browserFallback: () => void = () => window.print(),
): Promise<PrintDispatchResult> {
    try {
        const res = await fetch(`${options.bridgeUrl.replace(/\/$/, '')}/print`, {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                Authorization: `Bearer ${options.deviceToken}`,
            },
            body: JSON.stringify({
                printer_id: options.printerId,
                job,
            }),
        });
        if (!res.ok) {
            browserFallback();
            return { printed: false, fallbackUsed: true, error: `HTTP ${res.status}` };
        }
        return { printed: true, fallbackUsed: false };
    } catch (err) {
        browserFallback();
        return {
            printed: false,
            fallbackUsed: true,
            error: err instanceof Error ? err.message : 'BRIDGE_UNREACHABLE',
        };
    }
}

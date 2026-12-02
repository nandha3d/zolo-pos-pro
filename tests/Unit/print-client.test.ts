import { describe, expect, it, vi } from 'vitest';
import type { AddressInfo } from 'node:net';
import { dispatchPrintJob } from '../../resources/js/pos/print-client';
import { createPrintBridgeServer } from '../../tools/print-bridge/src/server';

describe('POS Print Bridge Client', () => {
    it('dispatches print job to local bridge without triggering fallback', async () => {
        const server = createPrintBridgeServer({
            host: '127.0.0.1',
            port: 0,
            deviceToken: 'bridge-tok',
            allowedOrigins: ['https://zolopos.test'],
            printers: { p1: { id: 'p1', type: 'memory' } },
        });
        await new Promise<void>((resolve) => server.listen(0, '127.0.0.1', resolve));
        const port = (server.address() as AddressInfo).port;

        try {
            const fallback = vi.fn();
            const res = await dispatchPrintJob(
                { bridgeUrl: `http://127.0.0.1:${port}`, deviceToken: 'bridge-tok', printerId: 'p1' },
                {
                    invoice_no: 'INV-100',
                    token_no: '12',
                    outlet_name: 'Zolo-POS- Pro',
                    items: [{ name: 'Juice', qty: 1, total: '5.00' }],
                    total_payable: '5.00',
                },
                fallback,
            );
            expect(res.printed).toBe(true);
            expect(res.fallbackUsed).toBe(false);
            expect(fallback).not.toHaveBeenCalled();
        } finally {
            await new Promise<void>((resolve, reject) => server.close((e) => (e ? reject(e) : resolve())));
        }
    });

    it('falls back to browser print when bridge is unreachable', async () => {
        const fallback = vi.fn();
        const res = await dispatchPrintJob(
            { bridgeUrl: 'http://127.0.0.1:1', deviceToken: 'tok', printerId: 'p1' },
            {
                invoice_no: 'INV-101',
                outlet_name: 'Zolo-POS- Pro',
                items: [{ name: 'Tea', qty: 1, total: '2.00' }],
                total_payable: '2.00',
            },
            fallback,
        );
        expect(res.printed).toBe(false);
        expect(res.fallbackUsed).toBe(true);
        expect(fallback).toHaveBeenCalledTimes(1);
    });
});

import { describe, expect, it } from 'vitest';
import type { AddressInfo } from 'node:net';
import crypto from 'node:crypto';
import { buildEscPosInvoiceBytes, encodeRasterBitImage, GS } from '../../tools/print-bridge/src/escpos';
import { createPrintBridgeServer } from '../../tools/print-bridge/src/server';

describe('Desktop Print Bridge & ESC/POS Builder', () => {
    it('renders token_no, bilingual item names, and GS v 0 Arabic raster bitmap', () => {
        const rasterRow = new Uint8Array([0xff, 0x81, 0x81, 0xff]);
        const raster = encodeRasterBitImage(4, [rasterRow]);
        expect(raster[0]).toBe(GS);
        expect(raster[1]).toBe(0x76);
        expect(raster[2]).toBe(0x30);

        const bytes = buildEscPosInvoiceBytes({
            invoice_no: 'INV-2026-001',
            token_no: 'T-42',
            outlet_name: 'Zolo Supermarket',
            counter_name: 'Counter 1',
            items: [{ name: 'Coffee', secondary_name: 'قهوة', qty: 2, total: '10.00' }],
            total_payable: '10.00',
            arabic_raster_rows: [rasterRow],
            arabic_raster_width_bytes: 4,
        });

        const text = new TextDecoder().decode(bytes);
        expect(text).toContain('Token No: T-42');
        expect(text).toContain('Coffee / قهوة');
    });

    it('enforces origin allowlist, bearer token, and allowlisted printer destinations', async () => {
        const server = createPrintBridgeServer({
            host: '127.0.0.1',
            port: 0,
            deviceToken: 'secret-counter-token',
            allowedOrigins: ['https://zolopos.test'],
            printers: {
                'counter-1': { id: 'counter-1', type: 'memory' },
            },
        });

        await new Promise<void>((resolve) => server.listen(0, '127.0.0.1', resolve));
        const port = (server.address() as AddressInfo).port;
        const base = `http://127.0.0.1:${port}`;

        try {
            const badOrigin = await fetch(`${base}/print`, {
                method: 'POST',
                headers: { Origin: 'https://evil.example', Authorization: 'Bearer secret-counter-token' },
            });
            expect(badOrigin.status).toBe(403);

            const noAuth = await fetch(`${base}/print`, {
                method: 'POST',
                headers: { Origin: 'https://zolopos.test' },
            });
            expect(noAuth.status).toBe(401);

            const ok = await fetch(`${base}/print`, {
                method: 'POST',
                headers: {
                    Origin: 'https://zolopos.test',
                    Authorization: 'Bearer secret-counter-token',
                    'Content-Type': 'application/json',
                },
                body: JSON.stringify({
                    printer_id: 'counter-1',
                    job: {
                        invoice_no: 'INV-1',
                        token_no: '7',
                        outlet_name: 'Zolo-POS- Pro',
                        items: [{ name: 'Tea', qty: 1, total: '3.00' }],
                        total_payable: '3.00',
                    },
                }),
            });
            expect(ok.status).toBe(200);
            const json = (await ok.json()) as { status: string; bytes: number };
            expect(json.status).toBe('sent');
            expect(json.bytes).toBeGreaterThan(20);
        } finally {
            await new Promise<void>((resolve, reject) => server.close((e) => (e ? reject(e) : resolve())));
        }
    });

    it('enforces HMAC signed envelopes, nonce idempotent spool, and loopback host allowlist', async () => {
        const secret = 'bridge-hmac-secret-test';
        const server = createPrintBridgeServer({
            host: '127.0.0.1',
            port: 0,
            deviceToken: 'secret-counter-token',
            allowedOrigins: ['https://zolopos.test'],
            allowedHosts: ['127.0.0.1', 'localhost'],
            hmacSecret: secret,
            printers: {
                'counter-1': { id: 'counter-1', type: 'memory' },
            },
        });

        await new Promise<void>((resolve) => server.listen(0, '127.0.0.1', resolve));
        const port = (server.address() as AddressInfo).port;
        const base = `http://127.0.0.1:${port}`;

        try {
            const envelope = {
                company_id: 1,
                exp: Math.floor(Date.now() / 1000) + 120,
                job_id: 'job-001',
                job_type: 'receipt',
                nonce: 'nonce-abc-123',
                outlet_id: 1,
                printer_id: 'counter-1',
            };
            const canonical = JSON.stringify(envelope);
            const sig = crypto.createHmac('sha256', secret).update(canonical).digest('hex');

            const unsignedRes = await fetch(`${base}/print`, {
                method: 'POST',
                headers: { Authorization: 'Bearer secret-counter-token', 'Content-Type': 'application/json' },
                body: JSON.stringify({
                    printer_id: 'counter-1',
                    job: {
                        invoice_no: 'INV-HMAC-1',
                        outlet_name: 'Zolo',
                        items: [{ name: 'Tea', qty: 1, total: '2.00' }],
                        total_payable: '2.00',
                    },
                }),
            });
            expect(unsignedRes.status).toBe(403);

            const signedPayload = JSON.stringify({
                printer_id: 'counter-1',
                envelope,
                signature: sig,
                job: {
                    invoice_no: 'INV-HMAC-1',
                    outlet_name: 'Zolo',
                    items: [{ name: 'Tea', qty: 1, total: '2.00' }],
                    total_payable: '2.00',
                },
            });

            const firstRes = await fetch(`${base}/print`, {
                method: 'POST',
                headers: { Authorization: 'Bearer secret-counter-token', 'Content-Type': 'application/json' },
                body: signedPayload,
            });
            expect(firstRes.status).toBe(200);

            const replayRes = await fetch(`${base}/print`, {
                method: 'POST',
                headers: { Authorization: 'Bearer secret-counter-token', 'Content-Type': 'application/json' },
                body: signedPayload,
            });
            expect(replayRes.status).toBe(200);
            const replayJson = (await replayRes.json()) as { idempotent_replay?: boolean };
            expect(replayJson.idempotent_replay).toBe(true);
        } finally {
            await new Promise<void>((resolve, reject) => server.close((e) => (e ? reject(e) : resolve())));
        }
    });
});

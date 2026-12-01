import http from 'node:http';
import net from 'node:net';
import crypto from 'node:crypto';
import { buildEscPosInvoiceBytes, type InvoicePayload } from './escpos';

export interface PrinterDestination {
    id: string;
    type: 'tcp' | 'memory';
    host?: string;
    port?: number;
}

export interface BridgeConfig {
    host: string;
    port: number;
    deviceToken: string;
    allowedOrigins: string[];
    printers: Record<string, PrinterDestination>;
    maxPayloadBytes?: number;
}

function constantTimeEquals(a: string, b: string): boolean {
    const bufA = Buffer.from(a);
    const bufB = Buffer.from(b);
    if (bufA.length !== bufB.length) {
        return false;
    }
    return crypto.timingSafeEqual(bufA, bufB);
}

export async function dispatchToTcpPrinter(host: string, port: number, data: Uint8Array): Promise<void> {
    return new Promise((resolve, reject) => {
        const socket = net.createConnection({ host, port, timeout: 5000 }, () => {
            socket.write(data, (err) => {
                socket.end();
                if (err) reject(err);
                else resolve();
            });
        });
        socket.on('error', reject);
        socket.on('timeout', () => {
            socket.destroy();
            reject(new Error('PRINTER_TIMEOUT'));
        });
    });
}

export function createPrintBridgeServer(config: BridgeConfig): http.Server {
    const maxBytes = config.maxPayloadBytes ?? 512 * 1024;

    return http.createServer(async (req, res) => {
        const origin = req.headers.origin ?? '';
        if (origin && !config.allowedOrigins.includes(origin)) {
            res.writeHead(403, { 'Content-Type': 'application/json' });
            res.end(JSON.stringify({ error: 'ORIGIN_NOT_ALLOWED' }));
            return;
        }

        if (origin) {
            res.setHeader('Access-Control-Allow-Origin', origin);
            res.setHeader('Vary', 'Origin');
            res.setHeader('Access-Control-Allow-Headers', 'Authorization, Content-Type');
            res.setHeader('Access-Control-Allow-Methods', 'GET, POST, OPTIONS');
        }

        if (req.method === 'OPTIONS') {
            res.writeHead(204);
            res.end();
            return;
        }

        if (req.url === '/health' && req.method === 'GET') {
            res.writeHead(200, { 'Content-Type': 'application/json' });
            res.end(JSON.stringify({ status: 'ok', service: 'zolo-print-bridge' }));
            return;
        }

        if (req.url !== '/print' || req.method !== 'POST') {
            res.writeHead(404, { 'Content-Type': 'application/json' });
            res.end(JSON.stringify({ error: 'NOT_FOUND' }));
            return;
        }

        const authHeader = req.headers.authorization ?? '';
        const token = authHeader.startsWith('Bearer ') ? authHeader.slice(7) : '';
        if (!token || !constantTimeEquals(token, config.deviceToken)) {
            res.writeHead(401, { 'Content-Type': 'application/json' });
            res.end(JSON.stringify({ error: 'UNAUTHORIZED' }));
            return;
        }

        const chunks: Buffer[] = [];
        let size = 0;
        for await (const chunk of req) {
            const buf = Buffer.from(chunk);
            size += buf.length;
            if (size > maxBytes) {
                res.writeHead(413, { 'Content-Type': 'application/json' });
                res.end(JSON.stringify({ error: 'PAYLOAD_TOO_LARGE' }));
                return;
            }
            chunks.push(buf);
        }

        let body: { printer_id?: string; job?: InvoicePayload };
        try {
            body = JSON.parse(Buffer.concat(chunks).toString('utf8'));
        } catch {
            res.writeHead(400, { 'Content-Type': 'application/json' });
            res.end(JSON.stringify({ error: 'INVALID_JSON' }));
            return;
        }

        const printer = body.printer_id ? config.printers[body.printer_id] : undefined;
        if (!printer || !body.job || !body.job.invoice_no || !Array.isArray(body.job.items)) {
            res.writeHead(422, { 'Content-Type': 'application/json' });
            res.end(JSON.stringify({ error: 'INVALID_PRINT_JOB_OR_PRINTER' }));
            return;
        }

        const bytes = buildEscPosInvoiceBytes(body.job);
        if (printer.type === 'tcp' && printer.host && printer.port) {
            await dispatchToTcpPrinter(printer.host, printer.port, bytes);
        }

        res.writeHead(200, { 'Content-Type': 'application/json' });
        res.end(JSON.stringify({ status: 'sent', bytes: bytes.length, printer_id: printer.id }));
    });
}

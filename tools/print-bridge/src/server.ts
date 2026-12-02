import http from 'node:http';
import net from 'node:net';
import crypto from 'node:crypto';
import { buildEscPosInvoiceBytes, type InvoicePayload } from './escpos.ts';

export interface PrinterDestination {
    id: string;
    type: 'tcp' | 'memory';
    host?: string;
    port?: number;
}

export interface SignedPrintEnvelope {
    job_id: string;
    company_id: number;
    outlet_id: number;
    printer_id: number | string;
    job_type: string;
    sale_no?: string | null;
    nonce: string;
    exp: number;
}

export interface BridgeConfig {
    host: string;
    port: number;
    deviceToken: string;
    allowedOrigins: string[];
    allowedHosts?: string[];
    hmacSecret?: string;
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

function extractHostWithoutPort(hostHeader: string | undefined): string {
    if (!hostHeader) return '';
    if (hostHeader.startsWith('[')) {
        const end = hostHeader.indexOf(']');
        return end > 0 ? hostHeader.slice(0, end + 1).toLowerCase() : hostHeader.toLowerCase();
    }
    return hostHeader.split(':')[0].toLowerCase();
}

function verifySignedEnvelope(envelope: SignedPrintEnvelope, signature: string, secret: string): boolean {
    const nowSec = Math.floor(Date.now() / 1000);
    if (!envelope.nonce || !envelope.job_id || typeof envelope.exp !== 'number' || envelope.exp < nowSec) {
        return false;
    }

    const keys = Object.keys(envelope).sort();
    const sorted: Record<string, unknown> = {};
    for (const k of keys) {
        sorted[k] = (envelope as unknown as Record<string, unknown>)[k];
    }
    const canonical = JSON.stringify(sorted);
    const expected = crypto.createHmac('sha256', secret).update(canonical).digest('hex');
    return constantTimeEquals(expected, signature);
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
    const allowedHosts = config.allowedHosts ?? ['127.0.0.1', 'localhost', '[::1]'];
    const idempotentSpool = new Map<string, { status: string; bytes: number; printer_id: string }>();

    return http.createServer(async (req, res) => {
        const hostName = extractHostWithoutPort(req.headers.host);
        if (hostName && !allowedHosts.includes(hostName)) {
            res.writeHead(403, { 'Content-Type': 'application/json' });
            res.end(JSON.stringify({ error: 'HOST_NOT_ALLOWED' }));
            return;
        }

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

        let body: {
            printer_id?: string;
            job?: InvoicePayload;
            envelope?: SignedPrintEnvelope;
            signature?: string;
            nonce?: string;
        };
        try {
            body = JSON.parse(Buffer.concat(chunks).toString('utf8'));
        } catch {
            res.writeHead(400, { 'Content-Type': 'application/json' });
            res.end(JSON.stringify({ error: 'INVALID_JSON' }));
            return;
        }

        if (config.hmacSecret) {
            if (!body.envelope || !body.signature || !verifySignedEnvelope(body.envelope, body.signature, config.hmacSecret)) {
                res.writeHead(403, { 'Content-Type': 'application/json' });
                res.end(JSON.stringify({ error: 'INVALID_JOB_SIGNATURE' }));
                return;
            }
        }

        const spoolKey = body.envelope?.nonce || body.nonce || null;
        if (spoolKey && idempotentSpool.has(spoolKey)) {
            const cached = idempotentSpool.get(spoolKey)!;
            res.writeHead(200, { 'Content-Type': 'application/json' });
            res.end(JSON.stringify({ ...cached, idempotent_replay: true }));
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

        const receipt = { status: 'sent', bytes: bytes.length, printer_id: printer.id };
        if (spoolKey) {
            idempotentSpool.set(spoolKey, receipt);
        }

        res.writeHead(200, { 'Content-Type': 'application/json' });
        res.end(JSON.stringify(receipt));
    });
}

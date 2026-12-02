export interface InvoiceLine {
    name: string;
    secondary_name?: string;
    qty: number;
    total: string;
}

export interface InvoicePayload {
    invoice_no: string;
    token_no?: string;
    outlet_name: string;
    counter_name?: string;
    primary_lang?: string;
    secondary_lang?: string;
    items: InvoiceLine[];
    total_payable: string;
    arabic_raster_rows?: Uint8Array[];
    arabic_raster_width_bytes?: number;
    open_drawer?: boolean;
}

export const ESC = 0x1b;
export const GS = 0x1d;

/**
 * Encodes a 1-bit monochrome bitmap into ESC/POS `GS v 0` raster bit-image bytes
 * so Arabic and non-Latin text renders on any thermal printer regardless of codepage.
 */
export function encodeRasterBitImage(widthBytes: number, rows: Uint8Array[]): Uint8Array {
    const height = rows.length;
    if (widthBytes <= 0 || height <= 0) {
        return new Uint8Array(0);
    }
    const header = Uint8Array.from([
        GS,
        0x76,
        0x30,
        0x00,
        widthBytes & 0xff,
        (widthBytes >> 8) & 0xff,
        height & 0xff,
        (height >> 8) & 0xff,
    ]);
    const totalLen = header.length + widthBytes * height;
    const out = new Uint8Array(totalLen);
    out.set(header, 0);
    let offset = header.length;
    for (const row of rows) {
        out.set(row.subarray(0, widthBytes), offset);
        offset += widthBytes;
    }
    return out;
}

export function sanitizeEscPosText(text: string): string {
    return text.replace(/[\x00-\x08\x0b-\x1f\x7f]/g, '');
}

export function buildEscPosInvoiceBytes(payload: InvoicePayload): Uint8Array {
    const chunks: Uint8Array[] = [];
    const enc = new TextEncoder();

    // Initialize printer
    chunks.push(Uint8Array.from([ESC, 0x40]));

    const lines: string[] = [
        sanitizeEscPosText(payload.outlet_name),
        `Invoice: ${sanitizeEscPosText(payload.invoice_no)}`,
    ];

    if (payload.token_no && payload.token_no.trim() !== '') {
        lines.push(`Token No: ${sanitizeEscPosText(payload.token_no.trim())}`);
    }
    if (payload.counter_name) {
        lines.push(`Counter: ${sanitizeEscPosText(payload.counter_name)}`);
    }
    lines.push('--------------------------------');

    for (const item of payload.items) {
        const label = item.secondary_name
            ? `${item.name} / ${item.secondary_name}`
            : item.name;
        lines.push(`${sanitizeEscPosText(label)} x${item.qty}  ${sanitizeEscPosText(item.total)}`);
    }

    lines.push('--------------------------------');
    lines.push(`Total: ${sanitizeEscPosText(payload.total_payable)}`);
    lines.push('\n\n');

    chunks.push(enc.encode(lines.join('\n')));

    if (payload.arabic_raster_rows && payload.arabic_raster_width_bytes) {
        chunks.push(encodeRasterBitImage(payload.arabic_raster_width_bytes, payload.arabic_raster_rows));
    }

    if (payload.open_drawer) {
        chunks.push(Uint8Array.from([ESC, 0x70, 0x00, 0x19, 0xfa]));
    }

    // Full cut
    chunks.push(Uint8Array.from([GS, 0x56, 0x00]));

    const totalLength = chunks.reduce((acc, c) => acc + c.length, 0);
    const result = new Uint8Array(totalLength);
    let pos = 0;
    for (const chunk of chunks) {
        result.set(chunk, pos);
        pos += chunk.length;
    }
    return result;
}

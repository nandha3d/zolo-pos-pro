import { apiRequest, type HttpError } from '../lib/http';
import {
    deletePendingOperation,
    listPendingOperations,
    makePartitionKey,
    markOperationSynced,
    putPendingOperation,
    type PendingOperation,
    type ScopePartition,
} from './offline-db';

export interface SyncPreviewRow {
    operation_id: string;
    local_order_id: string;
    customer_name: string;
    order_type: string;
    total_payable: number;
    created_at: string;
    attempts: number;
    status: PendingOperation['status'];
    last_error: string | null;
}

export async function sha256Hex(input: string): Promise<string> {
    const bytes = new TextEncoder().encode(input);
    const digest = await crypto.subtle.digest('SHA-256', bytes);
    return Array.from(new Uint8Array(digest))
        .map((b) => b.toString(16).padStart(2, '0'))
        .join('');
}

export async function enqueueOfflineSale(
    scope: ScopePartition,
    localOrderId: string,
    payload: Record<string, unknown>,
): Promise<PendingOperation> {
    const serialized = JSON.stringify(payload);
    const op: PendingOperation = {
        operation_id: crypto.randomUUID(),
        partition_key: makePartitionKey(scope),
        local_order_id: localOrderId,
        server_id: null,
        version: 1,
        action: 'create_sale',
        payload,
        payload_hash: await sha256Hex(serialized),
        created_at: new Date().toISOString(),
        attempts: 0,
        status: 'pending',
        last_error: null,
    };
    await putPendingOperation(op);
    return op;
}

export async function getRemainingSyncPreview(scope: ScopePartition): Promise<SyncPreviewRow[]> {
    const ops = await listPendingOperations(scope);
    return ops.map((op) => ({
        operation_id: op.operation_id,
        local_order_id: op.local_order_id,
        customer_name: String(op.payload.customer_name ?? 'Walk-in'),
        order_type: String(op.payload.order_type ?? 'Dine In'),
        total_payable: Number(op.payload.total_payable ?? 0),
        created_at: op.created_at,
        attempts: op.attempts,
        status: op.status,
        last_error: op.last_error,
    }));
}

export function exportPendingOperationsJson(rows: SyncPreviewRow[]): string {
    return JSON.stringify(
        {
            exported_at: new Date().toISOString(),
            count: rows.length,
            pending_sales: rows,
        },
        null,
        2,
    );
}

async function withMultiTabLock<T>(lockName: string, fn: () => Promise<T>): Promise<T> {
    if (typeof navigator !== 'undefined' && navigator.locks) {
        return navigator.locks.request(lockName, { ifAvailable: true }, async (lock) => {
            if (!lock) {
                throw new Error('SYNC_LOCK_BUSY');
            }
            return fn();
        });
    }
    return fn();
}

export async function replayPendingQueue(
    scope: ScopePartition,
    syncEndpoint = '/api/v1/pos/sync/offline-batch',
): Promise<{ synced: number; conflicts: number; remaining: number }> {
    const lockName = `zolo-sync:${makePartitionKey(scope)}`;
    return withMultiTabLock(lockName, async () => {
        const ops = await listPendingOperations(scope);
        let synced = 0;
        let conflicts = 0;

        for (const op of ops) {
            if (op.status === 'conflict') {
                conflicts++;
                continue;
            }

            try {
                const response = await apiRequest<{ results: Array<{
                    operation_id: string; status: string; code: number; message?: string;
                }> }>(syncEndpoint, {
                    method: 'POST',
                    idempotencyKey: op.operation_id,
                    deviceId: scope.deviceId,
                    body: JSON.stringify({
                        device_id: scope.deviceId,
                        operations: [{
                            operation_id: op.operation_id,
                            action: op.action === 'create_sale' ? 'finalize_sale' : op.action,
                            payload: op.payload,
                        }],
                    }),
                });
                const result = response.results?.find((entry) => entry.operation_id === op.operation_id);
                if (!result || !['synced', 'replayed'].includes(result.status) || result.code !== 200) {
                    throw Object.assign(new Error(result?.message ?? 'Server did not acknowledge the sale.'), { status: result?.code });
                }
                await markOperationSynced(op.operation_id, scope);
                await deletePendingOperation(op.operation_id, scope);
                synced++;
            } catch (error) {
                const httpErr = error as HttpError;
                op.attempts += 1;
                op.last_error = httpErr.message ?? 'Sync failed';
                if (httpErr.status === 409 || httpErr.status === 422) {
                    op.status = 'conflict';
                    conflicts++;
                } else {
                    op.status = 'failed';
                }
                await putPendingOperation(op);
                if (httpErr.status !== 409 && httpErr.status !== 422) {
                    break;
                }
            }
        }

        const left = await listPendingOperations(scope);
        return { synced, conflicts, remaining: left.length };
    });
}

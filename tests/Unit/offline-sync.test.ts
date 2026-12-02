import 'fake-indexeddb/auto';
import { describe, expect, it, vi, beforeEach } from 'vitest';
import {
    deletePendingOperation,
    makePartitionKey,
} from '../../resources/js/pos/offline-db';
import {
    enqueueOfflineSale,
    exportPendingOperationsJson,
    getRemainingSyncPreview,
    replayPendingQueue,
} from '../../resources/js/pos/sync-queue';
import * as httpModule from '../../resources/js/lib/http';

describe('Offline Sync Queue & Remaining Sync Preview', () => {
    const scope = { tenantId: 1, outletId: 1, deviceId: 'counter-1' };
    const otherScope = { tenantId: 1, outletId: 2, deviceId: 'counter-2' };

    beforeEach(() => {
        vi.restoreAllMocks();
    });

    it('partitions pending sales by tenant/outlet/device and exposes Remaining Sync Preview', async () => {
        await enqueueOfflineSale(scope, 'LOC-1001', {
            customer_name: 'Walk-in',
            order_type: 'Take Away',
            total_payable: 45.5,
        });
        await enqueueOfflineSale(otherScope, 'LOC-2001', {
            customer_name: 'Other Outlet',
            order_type: 'Dine In',
            total_payable: 99.0,
        });

        const preview = await getRemainingSyncPreview(scope);
        expect(preview.some((r) => r.local_order_id === 'LOC-1001')).toBe(true);
        expect(preview.some((r) => r.local_order_id === 'LOC-2001')).toBe(false);

        const exported = JSON.parse(exportPendingOperationsJson(preview));
        expect(exported.count).toBe(preview.length);
    });

    it('marks 409 conflicts without silently dropping pending sales', async () => {
        const conflictScope = { tenantId: 9, outletId: 9, deviceId: 'counter-conflict' };
        await enqueueOfflineSale(conflictScope, 'LOC-9001', {
            customer_name: 'Conflict Customer',
            order_type: 'Dine In',
            total_payable: 18.0,
        });

        vi.spyOn(httpModule, 'apiRequest').mockRejectedValueOnce(
            Object.assign(new Error('HTTP 409'), { status: 409, code: 'CONFLICT' }),
        );

        const result = await replayPendingQueue(conflictScope, '/api/pos/sync');
        expect(result.synced).toBe(0);
        expect(result.conflicts).toBe(1);
        expect(result.remaining).toBe(1);
    });

    it('partitions by userId and refuses deleting unsynced or foreign-owned operations', async () => {
        const userA = { tenantId: 1, outletId: 1, deviceId: 'pos-1', userId: 4 };
        const userB = { tenantId: 1, outletId: 1, deviceId: 'pos-1', userId: 5 };
        expect(makePartitionKey(userA)).not.toBe(makePartitionKey(userB));

        const op = await enqueueOfflineSale(userA, 'LOC-USERA-1', {
            customer_name: 'Walk-in',
            order_type: 'Dine In',
            total_payable: 20.0,
        });

        await expect(deletePendingOperation(op.operation_id, userB)).rejects.toThrow(
            'OFFLINE_PARTITION_OWNERSHIP_DENIED',
        );
        await expect(deletePendingOperation(op.operation_id, userA)).rejects.toThrow(
            'CANNOT_DELETE_UNSYNCED_OPERATION',
        );
    });
});

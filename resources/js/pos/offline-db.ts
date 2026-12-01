export interface ScopePartition {
    tenantId: number | string;
    outletId: number | string;
    deviceId: string;
}

export interface PendingOperation {
    operation_id: string;
    partition_key: string;
    local_order_id: string;
    server_id: number | null;
    version: number;
    action: 'create_sale' | 'update_sale' | 'hold_sale' | 'cancel_sale';
    payload: Record<string, unknown>;
    payload_hash: string;
    created_at: string;
    attempts: number;
    status: 'pending' | 'syncing' | 'conflict' | 'failed';
    last_error: string | null;
}

export interface CatalogSnapshot {
    partition_key: string;
    version: string;
    updated_at: string;
    data: Record<string, unknown>;
}

const DB_NAME = 'zolo_pos_offline';
const DB_VERSION = 1;
const LEGACY_DB_NAME = 'irestora_plus';

export function makePartitionKey(scope: ScopePartition): string {
    return `${scope.tenantId}:${scope.outletId}:${scope.deviceId}`;
}

export function openOfflineDb(): Promise<IDBDatabase> {
    return new Promise((resolve, reject) => {
        const request = indexedDB.open(DB_NAME, DB_VERSION);
        request.onupgradeneeded = () => {
            const db = request.result;
            if (!db.objectStoreNames.contains('operations')) {
                const ops = db.createObjectStore('operations', { keyPath: 'operation_id' });
                ops.createIndex('by_partition', 'partition_key', { unique: false });
                ops.createIndex('by_status', 'status', { unique: false });
            }
            if (!db.objectStoreNames.contains('catalog')) {
                db.createObjectStore('catalog', { keyPath: 'partition_key' });
            }
        };
        request.onsuccess = () => resolve(request.result);
        request.onerror = () => reject(request.error);
    });
}

export async function putPendingOperation(op: PendingOperation): Promise<void> {
    const db = await openOfflineDb();
    return new Promise((resolve, reject) => {
        const tx = db.transaction(['operations'], 'readwrite');
        tx.objectStore('operations').put(op);
        tx.oncomplete = () => {
            db.close();
            resolve();
        };
        tx.onerror = () => {
            db.close();
            reject(tx.error);
        };
    });
}

export async function listPendingOperations(scope: ScopePartition): Promise<PendingOperation[]> {
    const db = await openOfflineDb();
    const partitionKey = makePartitionKey(scope);
    return new Promise((resolve, reject) => {
        const tx = db.transaction(['operations'], 'readonly');
        const index = tx.objectStore('operations').index('by_partition');
        const req = index.getAll(IDBKeyRange.only(partitionKey));
        req.onsuccess = () => {
            const rows = (req.result as PendingOperation[]).sort((a, b) =>
                a.created_at.localeCompare(b.created_at),
            );
            db.close();
            resolve(rows);
        };
        req.onerror = () => {
            db.close();
            reject(req.error);
        };
    });
}

export async function deletePendingOperation(operationId: string): Promise<void> {
    const db = await openOfflineDb();
    return new Promise((resolve, reject) => {
        const tx = db.transaction(['operations'], 'readwrite');
        tx.objectStore('operations').delete(operationId);
        tx.oncomplete = () => {
            db.close();
            resolve();
        };
        tx.onerror = () => {
            db.close();
            reject(tx.error);
        };
    });
}

export async function saveCatalogSnapshot(snapshot: CatalogSnapshot): Promise<void> {
    const db = await openOfflineDb();
    return new Promise((resolve, reject) => {
        const tx = db.transaction(['catalog'], 'readwrite');
        tx.objectStore('catalog').put(snapshot);
        tx.oncomplete = () => {
            db.close();
            resolve();
        };
        tx.onerror = () => {
            db.close();
            reject(tx.error);
        };
    });
}

/**
 * Reads legacy `irestora_plus` pending `sales` records without deleting them,
 * allowing safe migration into `zolo_pos_offline` before legacy DB retirement.
 */
export async function readLegacyPendingSales(): Promise<Record<string, unknown>[]> {
    const databases = typeof indexedDB.databases === 'function' ? await indexedDB.databases() : [];
    const hasLegacy = databases.some((d) => d.name === LEGACY_DB_NAME);
    if (!hasLegacy) {
        return [];
    }

    return new Promise((resolve, reject) => {
        const req = indexedDB.open(LEGACY_DB_NAME, 1);
        req.onsuccess = () => {
            const db = req.result;
            if (!db.objectStoreNames.contains('sales')) {
                db.close();
                resolve([]);
                return;
            }
            const tx = db.transaction(['sales'], 'readonly');
            const getAll = tx.objectStore('sales').getAll();
            getAll.onsuccess = () => {
                db.close();
                resolve((getAll.result as Record<string, unknown>[]) ?? []);
            };
            getAll.onerror = () => {
                db.close();
                reject(getAll.error);
            };
        };
        req.onerror = () => reject(req.error);
    });
}

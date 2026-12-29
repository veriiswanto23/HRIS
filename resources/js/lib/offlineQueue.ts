export interface QueuedAttendance {
    client_uuid: string;
    type: 'clock_in' | 'clock_out';
    client_recorded_at: string;
    latitude: number;
    longitude: number;
    accuracy_meters: number | null;
    is_mock_location: boolean;
    device_info: string;
    selfie_blob: Blob;
    selfie_name: string;
    site_name: string | null;
    sync_status: 'menunggu_sinkronisasi' | 'gagal';
    last_error?: string;
}

const DB_NAME = 'hris_offline_db';
const DB_VERSION = 1;
const STORE_NAME = 'attendance_queue';

function openDb(): Promise<IDBDatabase> {
    return new Promise((resolve, reject) => {
        const req = indexedDB.open(DB_NAME, DB_VERSION);
        req.onupgradeneeded = () => {
            const db = req.result;
            if (!db.objectStoreNames.contains(STORE_NAME)) {
                db.createObjectStore(STORE_NAME, { keyPath: 'client_uuid' });
            }
        };
        req.onsuccess = () => resolve(req.result);
        req.onerror = () => reject(req.error);
    });
}

export async function enqueueAttendance(item: QueuedAttendance): Promise<void> {
    const db = await openDb();
    return new Promise((resolve, reject) => {
        const tx = db.transaction(STORE_NAME, 'readwrite');
        tx.objectStore(STORE_NAME).put(item);
        tx.oncomplete = () => resolve();
        tx.onerror = () => reject(tx.error);
    });
}

export async function listQueuedAttendance(): Promise<QueuedAttendance[]> {
    if (typeof indexedDB === 'undefined') return [];
    const db = await openDb();
    return new Promise((resolve, reject) => {
        const tx = db.transaction(STORE_NAME, 'readonly');
        const req = tx.objectStore(STORE_NAME).getAll();
        req.onsuccess = () => resolve((req.result as QueuedAttendance[]) || []);
        req.onerror = () => reject(req.error);
    });
}

export async function removeQueuedAttendance(clientUuid: string): Promise<void> {
    const db = await openDb();
    return new Promise((resolve, reject) => {
        const tx = db.transaction(STORE_NAME, 'readwrite');
        tx.objectStore(STORE_NAME).delete(clientUuid);
        tx.oncomplete = () => resolve();
        tx.onerror = () => reject(tx.error);
    });
}

export async function syncQueuedAttendances(
    csrfToken: string,
    postUrl: string,
): Promise<{ synced: number; failed: number }> {
    const items = await listQueuedAttendance();
    let synced = 0;
    let failed = 0;

    for (const item of items) {
        try {
            const form = new FormData();
            form.append('type', item.type);
            form.append('client_uuid', item.client_uuid);
            form.append('client_recorded_at', item.client_recorded_at);
            form.append('recorded_offline', '1');
            form.append('latitude', String(item.latitude));
            form.append('longitude', String(item.longitude));
            if (item.accuracy_meters !== null) {
                form.append('accuracy_meters', String(item.accuracy_meters));
            }
            form.append('is_mock_location', item.is_mock_location ? '1' : '0');
            form.append('device_info', item.device_info);
            form.append('selfie', item.selfie_blob, item.selfie_name);

            const res = await fetch(postUrl, {
                method: 'POST',
                headers: {
                    Accept: 'application/json',
                    'X-CSRF-TOKEN': csrfToken,
                    'X-Requested-With': 'XMLHttpRequest',
                },
                body: form,
                credentials: 'same-origin',
            });

            if (res.ok) {
                await removeQueuedAttendance(item.client_uuid);
                synced++;
            } else {
                const errJson = await res.json().catch(() => ({ message: 'Gagal sinkronisasi' }));
                await enqueueAttendance({
                    ...item,
                    sync_status: 'gagal',
                    last_error: errJson.message || `HTTP ${res.status}`,
                });
                failed++;
            }
        } catch {
            // Masih offline — biarkan dalam antrean menunggu sinkronisasi
            failed++;
        }
    }

    return { synced, failed };
}

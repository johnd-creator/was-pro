import { usePage } from '@inertiajs/vue3';
import { ref, onMounted, onBeforeUnmount, watch } from 'vue';
import { useOrganizationContext } from '@/composables/useOrganizationContext';
import type { GeoInput } from '@/lib/geo';

interface Draft {
    geotag: GeoInput | null;
    waste_type_id: string;
    quantity: string | number;
    field_key: string;
    field_scope: string;
}
function open() {
    return new Promise<IDBDatabase>((resolve, reject) => {
        const req = indexedDB.open('waspro-field', 1);
        req.onupgradeneeded = () => req.result.createObjectStore('drafts');
        req.onsuccess = () => resolve(req.result);
        req.onerror = () => reject(req.error);
    });
}
async function storage(
    key: string,
    action: 'get' | 'put' | 'delete',
    value?: unknown,
) {
    const db = await open();
    try {
        return await new Promise<unknown>((resolve, reject) => {
            const tx = db.transaction('drafts', 'readwrite');
            const os = tx.objectStore('drafts');
            const req =
                action === 'get'
                    ? os.get(key)
                    : action === 'delete'
                      ? os.delete(key)
                      : os.put(value, key);
            tx.oncomplete = () => resolve(req.result);
            tx.onabort = () => reject(tx.error);
        });
    } finally {
        db.close();
    }
}
export function useFieldDraft<T extends Draft>(
    form: T,
    data: () => T,
    submit: () => void,
    blocked: () => boolean,
) {
    const page = usePage(),
        { context } = useOrganizationContext();
    const status = ref(''),
        offline = ref(false),
        ready = ref(false),
        queued = ref(false);
    let key: CryptoKey,
        slot = '',
        scope = '',
        alive = true,
        done = false,
        sequence = Promise.resolve();
    function identity() {
        return (
            String(page.props.auth.user?.id) +
            '/' +
            (context.value?.organization?.id ?? '')
        );
    }
    function save() {
        if (!ready.value || done || !slot || identity() !== scope)
            return sequence;
        const payload = JSON.stringify({
            form: data(),
            queued: queued.value,
            stale: blocked(),
        });
        const photo = form.geotag?.photo;
        sequence = sequence
            .then(async () => {
                const iv = crypto.getRandomValues(new Uint8Array(12));
                const bytes = await new Blob([
                    payload,
                    '\n',
                    ...(photo ? [photo] : []),
                ]).arrayBuffer();
                const buffer = await crypto.subtle.encrypt(
                    { name: 'AES-GCM', iv },
                    key,
                    bytes,
                );
                await storage(slot, 'put', {
                    iv,
                    buffer,
                    mime: photo?.type,
                    name: photo?.name,
                });
                status.value = queued.value
                    ? 'Menunggu koneksi untuk mengirim draf.'
                    : 'Draf otomatis tersimpan di tab ini.';
            })
            .catch(() => {
                status.value =
                    'Draf lokal gagal disimpan. Tetap buka halaman ini.';
            });
        return sequence;
    }
    function network() {
        offline.value = !navigator.onLine;
        if (
            !offline.value &&
            queued.value &&
            ready.value &&
            identity() === scope &&
            alive &&
            !blocked()
        )
            submit();
    }
    function queue() {
        queued.value = true;
        void save();
    }
    function clear() {
        done = true;
        queued.value = false;
        if (slot) {
            sessionStorage.removeItem('waspro:' + scope);
            void sequence.then(() => storage(slot, 'delete')).catch(() => {});
        }
    }
    onMounted(async () => {
        scope = identity();
        network();
        window.addEventListener('online', network);
        window.addEventListener('offline', network);
        try {
            if (!context.value?.organization?.id || !page.props.auth.user?.id)
                throw new Error();
            const session = 'waspro:' + scope;
            const secret =
                sessionStorage.getItem(session) || crypto.randomUUID();
            sessionStorage.setItem(session, secret);
            key = await crypto.subtle.importKey(
                'raw',
                await crypto.subtle.digest(
                    'SHA-256',
                    new TextEncoder().encode(secret),
                ),
                'AES-GCM',
                false,
                ['encrypt', 'decrypt'],
            );
            slot = session + ':' + secret.slice(0, 8);
            const row = (await storage(slot, 'get')) as
                | {
                      iv: Uint8Array;
                      buffer: ArrayBuffer;
                      name?: string;
                      mime?: string;
                  }
                | undefined;
            if (!alive) return;
            if (row) {
                const bytes = new Uint8Array(
                    await crypto.subtle.decrypt(
                        { name: 'AES-GCM', iv: new Uint8Array(row.iv) },
                        key,
                        row.buffer,
                    ),
                );
                const split = bytes.indexOf(10);
                const saved = JSON.parse(
                    new TextDecoder().decode(bytes.slice(0, split)),
                );
                if (saved.form.field_scope !== scope) throw new Error();
                if (saved.stale) saved.form.geotag = null;
                else if (row.name && saved.form.geotag)
                    saved.form.geotag.photo = new File(
                        [bytes.slice(split + 1)],
                        row.name,
                        { type: row.mime },
                    );
                Object.assign(form, saved.form);
                queued.value = saved.queued && !saved.stale;
                status.value = saved.stale
                    ? 'Draf dipulihkan. Ambil ulang lokasi.'
                    : 'Draf dari tab ini dipulihkan.';
            } else {
                form.field_key = crypto.randomUUID();
                form.field_scope = scope;
            }
        } catch {
            slot = '';
            status.value =
                'Penyimpanan offline tidak tersedia. Simpan saat terhubung.';
        }
        ready.value = true;
        network();
    });
    watch(
        () => data(),
        () => {
            if (ready.value && !done) {
                queued.value = false;
                void save();
            }
        },
        { deep: true, flush: 'sync' },
    );
    watch(blocked, () => {
        void save();
    });
    onBeforeUnmount(() => {
        alive = false;
        window.removeEventListener('online', network);
        window.removeEventListener('offline', network);
    });
    return {
        done: () => done,
        cancel: () => {
            queued.value = false;
            void save();
        },
        ready,
        offline,
        status,
        queued,
        queue,
        clear,
        available: () => !!slot,
        valid: () => scope === identity(),
    };
}

export const labels = {
    record: 'Pencatatan B3',
    receipt: 'Penerimaan TPS',
    hauling: 'Pengangkutan',
    handover: 'Serah terima',
    production: 'Produksi FABA',
    utilization: 'Pemanfaatan FABA',
};
export type EventKey = keyof typeof labels;
export type GeoInput = {
    method: string;
    latitude?: number;
    longitude?: number;
    accuracy?: number;
    captured_at?: string;
    reason?: string;
    photo?: File;
};
export type GeoPoint = {
    id: number;
    event: EventKey;
    reference_id: string;
    latitude?: number | null;
    longitude?: number | null;
    area?: {
        name: string;
        latitude: number;
        longitude: number;
        radius: number;
        distance: number;
    } | null;
    accuracy?: number;
    quality: string;
    captured_at?: string;
    created_at: string;
    actor_name?: string;
    reason?: string;
    has_photo?: boolean;
};
export type GeoConfig = {
    modes: Record<EventKey, string>;
    exceptions: boolean;
    accuracy: number;
};

export function currentLocationIds(tags: GeoPoint[]) {
    const latest = new Map<string, number>();
    for (const tag of tags) {
        const key = tag.event + ':' + tag.reference_id;
        latest.set(key, Math.max(latest.get(key) ?? 0, tag.id));
    }
    return new Set(latest.values());
}

export function gpsFailure(code?: number) {
    if (code === 1)
        return 'Izin lokasi ditolak. Aktifkan izin di pengaturan perangkat atau browser.';
    if (code === 3)
        return 'Pencarian lokasi melebihi batas waktu. Coba lagi di tempat dengan sinyal lebih baik.';
    return 'Lokasi belum terbaca. Periksa GPS dan coba lagi.';
}

export function exceptionInput(current: GeoInput | null): GeoInput {
    return {
        method: 'exception',
        reason: current?.reason,
        photo: current?.photo,
    };
}

export function captureBlocked(busy: boolean, stale: boolean) {
    return busy || stale;
}

export function hasEvidenceAccess(tag: GeoPoint) {
    return (
        (tag.latitude != null && tag.longitude != null) ||
        tag.has_photo !== undefined
    );
}

type AuditEvent = {
    module?: string;
    reference_id?: string;
    occurred_at: string;
};

/** Select the version that was on file at the time of the decision.
 * An offline capture can be backdated, so only server timestamps determine the version.
 */
export function locationEvidence(tags: GeoPoint[]) {
    const versions = new Map<string, GeoPoint[]>();
    for (const t of tags) {
        if (t.event !== 'record' && t.event !== 'hauling') continue;
        if (!Number.isFinite(Date.parse(t.created_at))) continue;
        const key = t.event + ':' + t.reference_id;
        const list = versions.get(key) ?? [];
        list.push(t);
        versions.set(key, list);
    }
    for (const list of versions.values()) {
        list.sort(
            (a, b) =>
                Date.parse(b.created_at) - Date.parse(a.created_at) ||
                b.id - a.id,
        );
    }
    return (event: AuditEvent) => {
        if (!event.reference_id) return;
        const kind =
            event.module === 'waste_records'
                ? 'record'
                : event.module === 'waste_haulings'
                  ? 'hauling'
                  : undefined;
        if (!kind) return;
        const at = Date.parse(event.occurred_at);
        const list = versions.get(kind + ':' + event.reference_id);
        if (!list?.length || !Number.isFinite(at)) return;
        const tag =
            list.find((t) => Date.parse(t.created_at) <= at) ??
            list[list.length - 1];
        return {
            id: hasEvidenceAccess(tag) ? tag.id : null,
            label:
                (tag.quality === 'exception' ? 'Kendala GPS' : 'Bukti') +
                (kind === 'record' ? ' pencatatan' : ' pengangkutan'),
            later: Date.parse(tag.created_at) > at,
        };
    };
}

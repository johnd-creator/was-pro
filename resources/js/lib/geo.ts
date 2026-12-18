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

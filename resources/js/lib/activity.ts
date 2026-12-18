export interface Activity {
    id: string;
    action: string;
    actor_name: string | null;
    actor_role: string | null;
    occurred_at: string;
    summary?: string;
    before?: Record<string, unknown>;
    after?: Record<string, unknown>;
}
export const statuses: Record<string, string> = {
    draft: 'Draf',
    pending_review: 'Menunggu tinjauan',
    pending_approval: 'Menunggu persetujuan',
    approved: 'Disetujui',
    rejected: 'Ditolak',
    cancelled: 'Dibatalkan',
    closed: 'Ditutup',
    submitted: 'Diajukan',
    revision_requested: 'Perlu revisi',
};
export function eventTitle(event: Activity) {
    const a = event.after,
        b = event.before;
    if (event.summary) return event.summary;
    if (a?.schedule_decision !== b?.schedule_decision && a?.schedule_decision)
        return (
            {
                pending: 'Perubahan jadwal diajukan',
                approved: 'Jadwal baru disetujui',
                rejected: 'Perubahan jadwal ditolak',
            } as Record<string, string>
        )[String(a.schedule_decision)];
    if (a?.status !== b?.status)
        return statuses[String(a?.status)] ?? String(a?.status);
    return (
        (
            {
                create: 'Dibuat',
                update: 'Diperbarui',
                delete: 'Dihapus',
                force_delete: 'Dihapus',
            } as Record<string, string>
        )[event.action] ?? event.action
    );
}
export function activityTime(value: string) {
    const utc = /^\d{4}-\d\d-\d\d[ T]\d\d:\d\d:\d\d(?:\.\d+)?$/.test(value)
        ? value.replace(' ', 'T') + 'Z'
        : value;
    const date = new Date(utc);
    if (!Number.isFinite(date.getTime())) return '—';
    return date.toLocaleString('id-ID', {
        day: 'numeric',
        month: 'short',
        year: 'numeric',
        hour: '2-digit',
        minute: '2-digit',
        timeZoneName: 'short',
    });
}

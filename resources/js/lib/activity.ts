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

export function adminChanges(
    changes: Record<string, unknown>,
    permissions: { slug: string; name: string }[],
    roles: { id: string; name: string }[],
) {
    const lines: string[] = [];
    const fields: Record<string, string> = {
        name: 'Nama',
        role_id: 'Peran',
        organization_id: 'Organisasi',
        is_super_admin: 'Super Admin',
        is_active: 'Aktif',
        code: 'Kode',
    };
    const actions: Record<string, string> = {
        view_all: 'Melihat semua',
        view_own: 'Melihat milik sendiri',
        approve: 'Menyetujui',
        reject: 'Menolak',
        submit: 'Mengajukan',
        create: 'Membuat',
        delete: 'Menghapus',
        cancel: 'Membatalkan',
        edit: 'Mengubah',
        view: 'Melihat',
    };
    const modules: Record<string, string> = {
        waste_hauling: 'pengangkutan limbah',
        waste_records: 'catatan limbah',
        users: 'akun pengguna',
        roles: 'peran',
        faba_approvals: 'laporan FABA',
    };
    function translate(slug: string) {
        const [group, action] = slug.split('.');
        if (modules[group] && actions[action])
            return actions[action] + ' ' + modules[group];
        return permissions.find((p) => p.slug === slug)?.name ?? slug;
    }
    for (const key of ['ditambahkan', 'dicabut'] as const) {
        const list = changes[key];
        if (Array.isArray(list) && list.length)
            lines.push(
                (key === 'ditambahkan' ? 'Izin ditambahkan' : 'Izin dicabut') +
                    ' · ' +
                    list.map(translate).join(', '),
            );
    }
    const before = (changes.sebelum ?? {}) as Record<string, unknown>;
    const after = (changes.sesudah ?? changes) as Record<string, unknown>;
    function value(key: string, v: unknown) {
        if (v == null) return '—';
        if (typeof v === 'boolean') return v ? 'Ya' : 'Tidak';
        if (key === 'role_id')
            return roles.find((r) => r.id === v)?.name ?? String(v);
        return String(v);
    }
    for (const [key, label] of Object.entries(fields)) {
        if (!(key in after) || before[key] === after[key]) continue;
        const old = key in before ? value(key, before[key]) + ' → ' : '';
        lines.push(label + ' · ' + old + value(key, after[key]));
    }
    return lines;
}

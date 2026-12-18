export function scannedRecord(value: string, example: string, org: string) {
    try {
        const u = new URL(value),
            base = new URL(example);
        const id = u.pathname.split('/').pop() || '';
        if (
            !/^[a-f0-9]{8}-(?:[a-f0-9]{4}-){3}[a-f0-9]{12}$/i.test(id) ||
            u.origin !== base.origin ||
            u.pathname !== base.pathname.replace('PASSPORT', id) ||
            u.searchParams.get('organization_id') !== org ||
            !org
        )
            return null;
        return id;
    } catch {
        return null;
    }
}
export function allocate(
    rows: {
        id: string;
        unit: string;
        expiry_date?: string | null;
        available_quantity: number;
    }[],
    unit: string,
    capacity: number,
) {
    let left = Math.round(capacity * 100);
    const items = [];
    for (const r of [...rows].sort((a, b) =>
        (a.expiry_date || '9999').localeCompare(b.expiry_date || '9999'),
    )) {
        if (items.length === 50 || left <= 0) break;
        const n = Math.min(left, Math.round(r.available_quantity * 100));
        if (r.unit !== unit || !(n > 0)) continue;
        items.push({ waste_record_id: r.id, quantity: n / 100 });
        left -= n;
    }
    return items;
}
export function project(balance: number, rate: number, capacity: number) {
    if (
        ![balance, rate, capacity].every(Number.isFinite) ||
        balance < 0 ||
        capacity <= 0
    )
        return null;
    return {
        days:
            balance >= capacity
                ? 0
                : rate > 0
                  ? Math.ceil((capacity - balance) / rate)
                  : null,
        values: [7, 30, 90].map((days) => ({
            days,
            value: Math.max(0, Math.round((balance + days * rate) * 100) / 100),
        })),
        extra: Math.max(
            0,
            Math.ceil((rate - (capacity - balance) / 30) * 100) / 100,
        ),
    };
}

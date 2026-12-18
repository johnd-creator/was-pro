import type { HaulingPlan } from '@/types/hauling-plan';
export function statusFor(p: HaulingPlan, today: string) {
    if (p.status === 'closed') return 'Ditutup';
    if (p.status === 'rejected') return 'Ditolak';
    if (p.schedule_decision === 'pending') return 'Perubahan jadwal';
    if (p.status === 'pending_approval') return 'Menunggu persetujuan';
    if (p.approved_actual_quantity >= p.quantity) return 'Selesai';
    if (p.remaining_plan_quantity > 0 && p.planned_date < today)
        return 'Melewati jadwal';
    if (p.pending_actual_quantity > 0) return 'Realisasi ditinjau';
    if (p.approved_actual_quantity > 0) return 'Realisasi sebagian';
    return 'Disetujui';
}
export function totals(items: { unit: string; quantity: number }[]) {
    const amounts = new Map<string, number>();
    for (const item of items)
        amounts.set(
            item.unit,
            (amounts.get(item.unit) ?? 0) + Math.round(item.quantity * 100),
        );
    return Array.from(
        amounts,
        ([unit, n]) => (n / 100).toLocaleString('id-ID') + ' ' + unit,
    ).join(' · ');
}
export function calendarDays(day: string, week: boolean) {
    const start = new Date(day + 'T12:00:00');
    if (!week) start.setDate(1);
    const last = new Date(
        start.getFullYear(),
        start.getMonth() + 1,
        0,
    ).getDate();
    const offset = (start.getDay() + 6) % 7;
    start.setDate(start.getDate() - offset);
    return Array.from(
        { length: week ? 7 : Math.ceil((last + offset) / 7) * 7 },
        (_, i) => {
            const date = new Date(start);
            date.setDate(start.getDate() + i);
            return date;
        },
    );
}

export interface MaterialTotals {
    production: number;
    utilization: number;
    closing_balance: number;
}
export interface TrendMonth extends MaterialTotals {
    month: number;
    label: string;
    fly_ash: MaterialTotals;
    bottom_ash: MaterialTotals;
}
export interface Analysis {
    rates?: Partial<Record<'fly_ash' | 'bottom_ash', number>>;
    process: {
        approved: number;
        rejected: number;
        pending: number;
        hours: string | null;
        corrections: number;
        revisions: number;
        months: number;
    };
    growth: Partial<Record<'fly_ash' | 'bottom_ash', number>>;
    destinations: Array<{ name: string; material: string; volume: number }>;
}
export function ratio(used: number, produced: number) {
    return produced > 0
        ? ((used * 100) / produced).toLocaleString('id-ID', {
              maximumFractionDigits: 1,
          }) + '%'
        : '—';
}
export function destinations(rows: Analysis['destinations'], material: string) {
    const grouped = new Map<string, number>();
    for (const row of rows)
        if (material === 'all' || row.material === material)
            grouped.set(row.name, (grouped.get(row.name) ?? 0) + row.volume);
    return [...grouped.entries()].sort((a, b) => b[1] - a[1]).slice(0, 5);
}

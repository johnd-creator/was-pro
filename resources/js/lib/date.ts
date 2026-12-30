export function formatLocalDate(date = new Date()): string {
    const year = String(date.getFullYear()).padStart(4, '0');
    const month = String(date.getMonth() + 1).padStart(2, '0');
    const day = String(date.getDate()).padStart(2, '0');

    return `${year}-${month}-${day}`;
}

export function displayDay(value?: string | null): string {
    if (!value) return '—';
    const date = new Date(value.slice(0, 10) + 'T12:00:00');
    return Number.isNaN(date.valueOf())
        ? '—'
        : date.toLocaleDateString('id-ID', {
              day: 'numeric',
              month: 'short',
              year: 'numeric',
          });
}

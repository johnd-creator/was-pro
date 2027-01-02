const quantityFormat = new Intl.NumberFormat('id-ID', {
    minimumFractionDigits: 2,
    maximumFractionDigits: 3,
});

export function displayQuantity(
    value: number | string | null | undefined,
    unit?: string | null,
): string {
    if (value == null || (typeof value === 'string' && !value.trim()))
        return '—';
    const amount = Number(value);
    if (!Number.isFinite(amount)) return '—';
    return [quantityFormat.format(amount), unit?.trim()]
        .filter(Boolean)
        .join('\u00a0');
}

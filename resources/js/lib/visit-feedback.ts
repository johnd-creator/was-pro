export function failureMessage(status: number, writing: boolean) {
    if (status === 403)
        return 'Akses ditolak. Anda tidak memiliki izin untuk tindakan ini.';
    if (status === 401 || status === 419)
        return 'Sesi berakhir. Masuk kembali sebelum melanjutkan.';
    if (status === 404) return 'Data yang diminta tidak tersedia.';
    if (status === 422) return 'Periksa kembali isian yang ditandai.';
    if (writing)
        return 'Penyimpanan belum dapat dikonfirmasi. Periksa data sebelum mengirim ulang.';
    return status === 0
        ? 'Koneksi terputus. Data belum dapat dimuat.'
        : 'Data gagal dimuat. Silakan coba lagi.';
}

export function canRetryRead(
    method: string,
    status: number,
    url: URL,
    origin: string,
) {
    return (
        method === 'get' &&
        url.origin === origin &&
        !url.username &&
        !url.password &&
        isSafeReadPath(url.pathname) &&
        (status === 0 || status === 408 || status === 429 || status >= 500)
    );
}

export function isSafeReadPath(path: string): boolean {
    return /^\/(?:dashboard|waste-management\/(?:records|haulings|hauling-plans)(?:\/[0-9a-f-]{36})?|waste-management\/faba(?:\/(?:production|utilization|adjustments|approvals|recaps))?)$/.test(
        path,
    );
}

export function sameReadContext(before: string, current: string): boolean {
    return before === current && before !== '';
}

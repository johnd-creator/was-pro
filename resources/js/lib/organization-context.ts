export function scopeOrganizationUrl(
    href: string,
    organizationId: string,
    origin: string,
): string {
    const url = new URL(href, origin);
    if (
        url.origin !== origin ||
        !(
            url.pathname === '/dashboard' ||
            url.pathname === '/panduan' ||
            url.pathname.startsWith('/waste-management/')
        )
    ) {
        return href;
    }

    if (!url.searchParams.has('organization_id')) {
        url.searchParams.set('organization_id', organizationId);
    }

    return `${url.pathname}${url.search}${url.hash}`;
}

/** Keep only portable filters on known list pages. Entity IDs and search text belong to the previous workspace. */
export function organizationDestination(
    current: string,
    destinations: string[],
    fallback: string,
    organizationId: string,
): string {
    const base = 'https://waspro.invalid';
    const source = new URL(current, base);
    const keep =
        source.origin === base &&
        source.pathname.startsWith('/waste-management/') &&
        destinations.includes(source.pathname);
    const target = new URL(keep ? source.pathname : fallback, base);
    target.searchParams.set('organization_id', organizationId);
    if (keep) {
        const portable = {
            month: /^(?:\d{4}-)?(?:0?[1-9]|1[0-2])$/,
            year: /^\d{4}$/,
            status: /^[a-z_]{1,32}$/,
            view: /^(calendar|list|month|year)$/,
        };
        for (const [key, format] of Object.entries(portable)) {
            const value = source.searchParams.get(key);
            if (value && format.test(value))
                target.searchParams.set(key, value);
        }
    }
    return target.pathname + target.search;
}

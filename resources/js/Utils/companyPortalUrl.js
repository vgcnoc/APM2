/**
 * Resolves the portal origin and absolute URL for a target company_id
 * using shared Inertia `company_portal_origins` props (mapped from COMPANY_DOMAINS).
 */
export function resolveCompanyOrigin(pageProps, companyId = null) {
    const map = pageProps?.company_portal_origins || {};
    const targetId = companyId ?? pageProps?.current_company?.id ?? null;

    if (targetId !== null && targetId !== undefined && targetId !== '' && map.by_company) {
        const mapped = map.by_company[String(targetId)];
        if (mapped) {
            return String(mapped).replace(/\/+$/, '');
        }
    }

    if (map.default) {
        return String(map.default).replace(/\/+$/, '');
    }

    if (typeof window !== 'undefined' && window.location?.origin) {
        return String(window.location.origin).replace(/\/+$/, '');
    }

    return '';
}

export function buildCompanyPortalUrl(pageProps, companyId = null, path = '/') {
    const origin = resolveCompanyOrigin(pageProps, companyId);
    const cleanPath = String(path || '/').replace(/^\/+/, '');
    if (!origin) {
        return cleanPath ? `/${cleanPath}` : '/';
    }
    return cleanPath ? `${origin}/${cleanPath}` : origin;
}

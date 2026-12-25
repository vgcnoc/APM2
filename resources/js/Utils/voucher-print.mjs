const FILTER_KEYS = ['category', 'search', 'status', 'profile_id', 'reseller_id', 'area_id', 'start_date', 'end_date'];

/** Use applied server filters, not the current page, checkbox IDs, or an unfinished search. */
export function filteredVoucherPrintParams(filters = {}) {
    const params = new URLSearchParams({ scope: 'filtered' });
    for (const key of FILTER_KEYS) {
        const value = filters?.[key];
        if ((typeof value === 'string' || typeof value === 'number') && value !== '') {
            params.set(key, String(value));
        }
    }
    return params;
}

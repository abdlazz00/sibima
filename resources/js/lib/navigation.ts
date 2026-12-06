export function showHref(routeName: string, id: number | string, query?: object, defaultPerPage = 15): string {
    const baseUrl = route(routeName, id);

    if (!query) {
        return baseUrl;
    }

    const params = new URLSearchParams();

    for (const [key, value] of Object.entries(query)) {
        if (key === 'page' || (typeof value !== 'string' && typeof value !== 'number' && typeof value !== 'boolean')) {
            continue;
        }

        if (value === false) {
            continue;
        }

        const stringValue = String(value).trim();

        if (stringValue === '' || stringValue === 'all') {
            continue;
        }

        if (key === 'per_page' && Number(stringValue) === defaultPerPage) {
            continue;
        }

        params.set(key, stringValue);
    }

    const search = params.toString();

    return search ? `${baseUrl}?${search}` : baseUrl;
}

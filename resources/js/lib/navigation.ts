export function showHref(
    routeName: string,
    id: number | string,
    query?: Record<string, string | number | boolean | null | undefined>,
    defaultPerPage = 15,
): string {
    const baseUrl = route(routeName, id);

    if (!query) {
        return baseUrl;
    }

    const params = new URLSearchParams();

    for (const [key, value] of Object.entries(query)) {
        if (key === 'page' || value === null || value === undefined || value === false) {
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

import type { FilterDefinition } from '@/types/catalog';

function escapeRegExp(value: string): string {
    return value.replace(/[.*+?^${}()|[\]\\]/g, '\\$&');
}

/**
 * Matches an options filter's parameter names: `key[]` and the indexed `key[0]` form PHP writes.
 */
function optionParamPattern(key: string): RegExp {
    return new RegExp(`^${escapeRegExp(key)}\\[\\d*\\]$`);
}

/**
 * The values of an options filter (`key[]=value`) in the given parameters.
 */
export function optionParamValues(
    params: URLSearchParams,
    key: string,
): string[] {
    const pattern = optionParamPattern(key);
    const values: string[] = [];

    params.forEach((value, name) => {
        if (pattern.test(name)) {
            values.push(value);
        }
    });

    return values;
}

/**
 * Replaces an options filter's values with `key[]=value` pairs.
 */
export function setOptionParamValues(
    params: URLSearchParams,
    key: string,
    values: string[],
): void {
    const pattern = optionParamPattern(key);
    // Collect first: deleting while iterating the live parameters would skip entries.
    const names = Array.from(params.keys()).filter((name) =>
        pattern.test(name),
    );

    for (const name of names) {
        params.delete(name);
    }

    for (const value of values) {
        params.append(`${key}[]`, value);
    }
}

/**
 * `?a=1&genre[]=Drama`, or an empty string without parameters. Brackets stay readable.
 */
export function toQueryString(params: URLSearchParams): string {
    const query = params.toString().replace(/%5B/gi, '[').replace(/%5D/gi, ']');

    return query === '' ? '' : `?${query}`;
}

/**
 * A path with a canonical query (as the backend sends it, without `?`) appended.
 */
export function withQuery(path: string, query: string): string {
    return query === '' ? path : `${path}?${query}`;
}

function numberParam(value: string | null): number | null {
    if (value === null || value.trim() === '') {
        return null;
    }

    const number = Number(value);

    return Number.isFinite(number) ? number : null;
}

/**
 * The filter definitions with their selection read from a pending visit's parameters, so the panel shows
 * a change at once instead of after the response.
 */
export function withPendingSelection(
    filters: FilterDefinition[],
    params: URLSearchParams | null,
): FilterDefinition[] {
    if (params === null) {
        return filters;
    }

    return filters.map((filter): FilterDefinition => {
        switch (filter.kind) {
            case 'options':
            case 'people':
                return {
                    ...filter,
                    selected: optionParamValues(params, filter.key),
                };
            case 'range':
                return {
                    ...filter,
                    selectedMin: numberParam(params.get(`${filter.key}_min`)),
                    selectedMax: numberParam(params.get(`${filter.key}_max`)),
                };
            case 'date-range':
                return {
                    ...filter,
                    selectedFrom: params.get(`${filter.key}_from`) || null,
                    selectedTo: params.get(`${filter.key}_to`) || null,
                };
            case 'toggle':
                return { ...filter, selected: params.get(filter.key) === '1' };
        }
    });
}

/**
 * How many values a filter has selected, for the section badge.
 */
export function selectedCount(filter: FilterDefinition): number {
    switch (filter.kind) {
        case 'options':
        case 'people':
            return filter.selected.length;
        case 'range':
            return filter.selectedMin !== null || filter.selectedMax !== null
                ? 1
                : 0;
        case 'date-range':
            return filter.selectedFrom !== null || filter.selectedTo !== null
                ? 1
                : 0;
        case 'toggle':
            return filter.selected ? 1 : 0;
    }
}

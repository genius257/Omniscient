import { useCallback, useSyncExternalStore } from 'react';

type StorageKind = 'local' | 'session';

const prefix = 'omniscient.catalog.';

/** Fired on the window after this tab writes a value, so every reader updates. */
const changeEvent = 'omniscient:catalog-storage';

function storage(kind: StorageKind): Storage | null {
    try {
        return kind === 'local' ? window.localStorage : window.sessionStorage;
    } catch {
        // Storage can be blocked (privacy settings); the catalog then simply does not remember.
        return null;
    }
}

export function readStored(kind: StorageKind, key: string): string | null {
    try {
        return storage(kind)?.getItem(prefix + key) ?? null;
    } catch {
        return null;
    }
}

export function storeValue(
    kind: StorageKind,
    key: string,
    value: string | null,
): void {
    try {
        if (value === null) {
            storage(kind)?.removeItem(prefix + key);
        } else {
            storage(kind)?.setItem(prefix + key, value);
        }
    } catch {
        // Full or blocked storage: nothing to remember then.
    }

    window.dispatchEvent(new Event(changeEvent));
}

function subscribe(onChange: () => void): () => void {
    window.addEventListener(changeEvent, onChange);
    window.addEventListener('storage', onChange);

    return () => {
        window.removeEventListener(changeEvent, onChange);
        window.removeEventListener('storage', onChange);
    };
}

/**
 * A string kept in local or session storage under `omniscient.catalog.{key}`, shared by every component that
 * reads the same key.
 */
export function useStoredValue(
    kind: StorageKind,
    key: string,
): [string | null, (value: string | null) => void] {
    const value = useSyncExternalStore(
        subscribe,
        () => readStored(kind, key),
        () => null,
    );

    const store = useCallback(
        (next: string | null) => storeValue(kind, key, next),
        [kind, key],
    );

    return [value, store];
}

/**
 * The session storage key of the saved view last picked in a library tab.
 */
export function pickedViewKey(libraryId: number, tabSlug: string): string {
    return `view.${libraryId}.${tabSlug}`;
}

/**
 * The local storage key of the grid/table choice of a library tab (or a search tab).
 */
export function modeKey(libraryId: number | null, tabSlug: string): string {
    return `mode.${libraryId ?? 'search'}.${tabSlug}`;
}

/**
 * The local storage key of the open filter sections, per library type.
 */
export function sectionsKey(libraryType: string | null): string {
    return `sections.${libraryType ?? 'search'}`;
}

/**
 * Reads the remembered open sections (filter key -> open).
 */
export function readOpenSections(
    libraryType: string | null,
): Record<string, boolean> {
    try {
        const parsed: unknown = JSON.parse(
            readStored('local', sectionsKey(libraryType)) ?? '{}',
        );

        return parsed !== null && typeof parsed === 'object'
            ? (parsed as Record<string, boolean>)
            : {};
    } catch {
        return {};
    }
}

export function rememberOpenSection(
    libraryType: string | null,
    filterKey: string,
    open: boolean,
): void {
    storeValue(
        'local',
        sectionsKey(libraryType),
        JSON.stringify({ ...readOpenSections(libraryType), [filterKey]: open }),
    );
}

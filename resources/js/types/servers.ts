export type LibraryType = 'movie' | 'show' | 'music';

export type MinimumRole = 'guest' | 'user' | 'admin';

/**
 * A choice the backend offers for a select, e.g. `{ value: 'guest', label: 'Guest' }`.
 */
export type Option<T> = { value: T; label: string };

export type LinkedLibrary = {
    id: number;
    title: string;
    type: LibraryType;
    typeLabel: string;
    syncEnabled: boolean;
    minimumRole: MinimumRole;
    lastSyncedAt: string | null;
};

export type LinkedServer = {
    id: number;
    name: string;
    version: string | null;
    platform: string | null;
    /** The base URL Omniscient uses (shown to admins only). */
    address: string;
    /** False when someone else shared the server with this account; null when unknown (manual link). */
    owned: boolean | null;
    lastSeenAt: string | null;
    lastSyncedAt: string | null;
    libraries: LinkedLibrary[];
};

export type ServerStatus = {
    online: boolean;
    latencyMs: number | null;
    error: string | null;
};

export type LinkStep = 'sign-in' | 'server' | 'address' | 'libraries';

export type PlexSignIn = {
    /** True while a plex.tv PIN is pending. */
    waiting: boolean;
    expiresAt: string | null;
};

export type DiscoveredServer = {
    identifier: string;
    name: string;
    owned: boolean;
    version: string | null;
    platform: string | null;
    online: boolean;
    linked: boolean;
};

export type ChosenServer = {
    identifier: string;
    name: string;
    owned: boolean | null;
    version: string | null;
    platform: string | null;
    linked: boolean;
};

export type ServerConnection = {
    uri: string;
    kind: 'local' | 'remote';
    protocol: 'http' | 'https';
    reachable: boolean;
    latencyMs: number | null;
    error: string | null;
    recommended: boolean;
};

export type DiscoveredLibrary = {
    key: string;
    title: string;
    type: LibraryType;
    typeLabel: string;
    sync: boolean;
    minimumRole: MinimumRole;
};

export type UnsupportedLibrary = {
    title: string;
    type: string;
};

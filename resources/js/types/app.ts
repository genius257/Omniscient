import type { LibraryType } from '@/types/servers';

/**
 * The shared `app` prop: facts about this Omniscient install.
 */
export type AppInfo = {
    version: string;
    repositoryUrl: string;
    bugReportUrl: string;
};

export type RegistrationMode = 'open' | 'invite' | 'closed';

/**
 * One entry of the shared `navLibraries` prop: a library the viewer may see, listed in the sidebar by title.
 */
export type NavLibrary = {
    id: number;
    title: string;
    type: LibraryType;
    /** The library page (its default tab). */
    href: string;
};

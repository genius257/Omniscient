import type { LibraryType } from '@/types/servers';

export type DiagnosticsLibrary = {
    id: number;
    title: string;
    type: LibraryType;
    typeLabel: string;
    anonymizeByDefault: boolean;
};

export type DiagnosticsServer = {
    id: number;
    name: string;
    libraries: DiagnosticsLibrary[];
};

export type DiagnosticsItemLimit = {
    default: number;
    max: number;
};

export type DiagnosticsSearchItem = {
    ratingKey: string;
    title: string;
    type: string;
    year: number | null;
    libraryId: number;
};

export type DiagnosticsSearchResponse = {
    items: DiagnosticsSearchItem[];
};

/**
 * The JSON body of `POST admin/diagnostics/export`.
 */
export type DiagnosticsExportRequest = {
    server: number;
    libraries: {
        id: number;
        included: boolean;
        item_limit: number;
        anonymize: boolean;
    }[];
    items: { rating_key: string; library_id: number }[];
};

import { Head, Link, useHttp } from '@inertiajs/react';
import { Eye, Info } from 'lucide-react';
import { useState } from 'react';
import DiagnosticsController from '@/actions/App/Http/Controllers/Admin/DiagnosticsController';
import ExportPreview from '@/components/admin/diagnostics/export-preview';
import type { DiagnosticsPreview } from '@/components/admin/diagnostics/export-preview';
import ExtraItemsPicker from '@/components/admin/diagnostics/extra-items-picker';
import LibraryOptionsTable from '@/components/admin/diagnostics/library-options-table';
import type { LibraryExportOptions } from '@/components/admin/diagnostics/library-options-table';
import AlertError from '@/components/alert-error';
import Heading from '@/components/heading';
import { Alert, AlertDescription } from '@/components/ui/alert';
import { Button } from '@/components/ui/button';
import { Label } from '@/components/ui/label';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import { Spinner } from '@/components/ui/spinner';
import AdminLayout from '@/layouts/admin/layout';
import AppLayout from '@/layouts/app-layout';
import { index } from '@/routes/admin/diagnostics';
import { index as serversIndex } from '@/routes/admin/servers';
import type {
    DiagnosticsExportRequest,
    DiagnosticsItemLimit,
    DiagnosticsSearchItem,
    DiagnosticsServer,
} from '@/types';

type Props = {
    servers: DiagnosticsServer[];
    itemLimit: DiagnosticsItemLimit;
};

export default function AdminDiagnostics({ servers, itemLimit }: Props) {
    const [serverId, setServerId] = useState<number | undefined>(
        servers[0]?.id,
    );
    const server = servers.find((candidate) => candidate.id === serverId);

    return (
        <>
            <Head title="Diagnostics" />

            <h1 className="sr-only">Diagnostics</h1>

            <section className="max-w-3xl space-y-6">
                <Heading
                    variant="small"
                    title="Diagnostics export"
                    description="Download a scrubbed sample of your library data to attach to a bug report or to help build test data. Nothing is sent anywhere."
                />

                <Alert>
                    <Info />
                    <AlertDescription>
                        <ul className="list-disc space-y-1 pl-4">
                            <li>
                                Always removed: tokens, server addresses and IP
                                addresses, server name and IDs, account names,
                                emails and usernames, watch history.
                            </li>
                            <li>
                                Anonymize also replaces titles, people, file
                                paths (folder structure is kept) and external
                                IDs.
                            </li>
                        </ul>
                    </AlertDescription>
                </Alert>

                {server === undefined ? (
                    <div className="flex flex-col items-center gap-4 rounded-lg border border-dashed px-4 py-10 text-center">
                        <p className="text-sm text-muted-foreground">
                            Link a server first: the export reads from a linked
                            server.
                        </p>
                        <Button asChild variant="outline">
                            <Link href={serversIndex()}>Go to Servers</Link>
                        </Button>
                    </div>
                ) : (
                    <>
                        {servers.length > 1 && (
                            <div className="grid gap-2">
                                <Label htmlFor="diagnostics-server">
                                    Server
                                </Label>
                                <Select
                                    value={String(server.id)}
                                    onValueChange={(value) =>
                                        setServerId(Number(value))
                                    }
                                >
                                    <SelectTrigger
                                        id="diagnostics-server"
                                        className="w-full sm:w-72"
                                    >
                                        <SelectValue />
                                    </SelectTrigger>
                                    <SelectContent>
                                        {servers.map((candidate) => (
                                            <SelectItem
                                                key={candidate.id}
                                                value={String(candidate.id)}
                                            >
                                                {candidate.name}
                                            </SelectItem>
                                        ))}
                                    </SelectContent>
                                </Select>
                            </div>
                        )}

                        <DiagnosticsExport
                            key={server.id}
                            server={server}
                            itemLimit={itemLimit}
                        />
                    </>
                )}
            </section>
        </>
    );
}

/**
 * Options, preview and download for one server. Keyed by server, so switching servers starts fresh.
 * Any change clears the preview, so a download always matches what was previewed.
 */
function DiagnosticsExport({
    server,
    itemLimit,
}: {
    server: DiagnosticsServer;
    itemLimit: DiagnosticsItemLimit;
}) {
    const [options, setOptions] = useState<
        Record<number, LibraryExportOptions>
    >(() =>
        Object.fromEntries(
            server.libraries.map((library) => [
                library.id,
                {
                    included: false,
                    itemLimit: String(itemLimit.default),
                    anonymize: library.anonymizeByDefault,
                },
            ]),
        ),
    );
    const [pickedItems, setPickedItems] = useState<DiagnosticsSearchItem[]>([]);
    const [preview, setPreview] = useState<DiagnosticsPreview | null>(null);
    const [requestError, setRequestError] = useState<string | null>(null);
    const exportRequest = useHttp<
        DiagnosticsExportRequest,
        Record<string, unknown>
    >({ server: server.id, libraries: [], items: [] });

    const optionsChanged = () => {
        exportRequest.cancel();
        setPreview(null);
    };

    const changeLibrary = (
        libraryId: number,
        changes: Partial<LibraryExportOptions>,
    ) => {
        setOptions((current) => ({
            ...current,
            [libraryId]: { ...current[libraryId], ...changes },
        }));
        optionsChanged();
    };

    const addItem = (item: DiagnosticsSearchItem) => {
        setPickedItems((current) =>
            current.some((picked) => picked.ratingKey === item.ratingKey)
                ? current
                : [...current, item],
        );
        optionsChanged();
    };

    const removeItem = (item: DiagnosticsSearchItem) => {
        setPickedItems((current) =>
            current.filter((picked) => picked.ratingKey !== item.ratingKey),
        );
        optionsChanged();
    };

    const hasSelection =
        pickedItems.length > 0 ||
        Object.values(options).some((library) => library.included);

    const createPreview = () => {
        const payload: DiagnosticsExportRequest = {
            server: server.id,
            libraries: server.libraries.map((library) => ({
                id: library.id,
                included: options[library.id].included,
                item_limit: Number.parseInt(options[library.id].itemLimit, 10),
                anonymize: options[library.id].anonymize,
            })),
            items: pickedItems.map((item) => ({
                rating_key: item.ratingKey,
                library_id: item.libraryId,
            })),
        };

        setRequestError(null);
        setPreview(null);
        exportRequest.transform(() => payload);
        exportRequest
            .post(DiagnosticsController.export.url(), {
                onSuccess: (document) =>
                    setPreview({
                        document,
                        json: JSON.stringify(document, null, 2),
                    }),
                onHttpException: (response) =>
                    setRequestError(
                        `The export could not be created (HTTP ${response.status}).`,
                    ),
                onNetworkError: () =>
                    setRequestError(
                        'The export could not be created: Omniscient did not answer.',
                    ),
            })
            .catch(() => {
                // Cancelled by an option change, or failed: handled above.
            });
    };

    const errorMessages = [
        ...Object.values(exportRequest.errors as Record<string, string>),
        ...(requestError === null ? [] : [requestError]),
    ];

    return (
        <div className="space-y-10">
            <section className="space-y-4">
                <Heading
                    variant="small"
                    title="Libraries"
                    description={`Tick the libraries to include. Items: how many items to take from each (1 to ${itemLimit.max}).`}
                />
                <LibraryOptionsTable
                    libraries={server.libraries}
                    options={options}
                    itemLimit={itemLimit}
                    onChange={changeLibrary}
                />
            </section>

            <section className="space-y-4">
                <Heading
                    variant="small"
                    title="Extra items"
                    description="Add specific items, for example one that shows a bug. A picked item uses its library's Anonymize setting, even if that library is not ticked."
                />
                <ExtraItemsPicker
                    serverId={server.id}
                    libraries={server.libraries}
                    pickedItems={pickedItems}
                    onAdd={addItem}
                    onRemove={removeItem}
                />
            </section>

            <section className="space-y-4">
                {errorMessages.length > 0 && (
                    <AlertError
                        title="The export could not be created."
                        errors={errorMessages}
                    />
                )}

                <div className="flex flex-wrap items-center gap-3">
                    <Button
                        type="button"
                        onClick={createPreview}
                        disabled={exportRequest.processing || !hasSelection}
                    >
                        {exportRequest.processing ? <Spinner /> : <Eye />}
                        Preview
                    </Button>
                    {exportRequest.processing && (
                        <p className="text-sm text-muted-foreground">
                            Reading from the server. This can take a while.
                        </p>
                    )}
                    {!hasSelection && (
                        <p className="text-sm text-muted-foreground">
                            Tick a library or add an item first.
                        </p>
                    )}
                </div>

                {preview !== null && <ExportPreview preview={preview} />}
            </section>
        </div>
    );
}

AdminDiagnostics.layout = [
    [
        AppLayout,
        {
            breadcrumbs: [
                { title: 'Admin', href: serversIndex() },
                { title: 'Diagnostics', href: index() },
            ],
        },
    ],
    AdminLayout,
];

import { router } from '@inertiajs/react';
import { toast } from 'sonner';
import LibraryController from '@/actions/App/Http/Controllers/Admin/LibraryController';
import MinimumRoleSelect from '@/components/admin/servers/minimum-role-select';
import RelativeTime from '@/components/admin/sync/relative-time';
import { Checkbox } from '@/components/ui/checkbox';
import { cn } from '@/lib/utils';
import type { LinkedLibrary, LinkedServer, MinimumRole, Option } from '@/types';

type Props = {
    libraries: LinkedLibrary[];
    minimumRoles: Option<MinimumRole>[];
};

/**
 * A server's libraries. Changing "Sync" or the minimum role saves right away and shows the change before the server answers.
 */
export default function ServerLibrariesTable({
    libraries,
    minimumRoles,
}: Props) {
    const updateLibrary = (
        library: LinkedLibrary,
        changes: Partial<Pick<LinkedLibrary, 'syncEnabled' | 'minimumRole'>>,
        data: { sync_enabled: boolean } | { minimum_role: MinimumRole },
    ) => {
        router
            .optimistic<{ servers: LinkedServer[] }>((props) => ({
                servers: props.servers.map((server) => ({
                    ...server,
                    libraries: server.libraries.map((candidate) =>
                        candidate.id === library.id
                            ? { ...candidate, ...changes }
                            : candidate,
                    ),
                })),
            }))
            .patch(LibraryController.update.url(library.id), data, {
                preserveScroll: true,
                onError: (errors) => {
                    const message = errors.sync_enabled ?? errors.minimum_role;

                    // A `server` error shows above the server cards instead.
                    if (message !== undefined || errors.server === undefined) {
                        toast.error(
                            message ?? 'The library could not be updated.',
                        );
                    }
                },
            });
    };

    if (libraries.length === 0) {
        return (
            <p className="rounded-lg border border-dashed px-4 py-6 text-center text-sm text-muted-foreground">
                No libraries found. Add one in Plex, then use Refresh libraries.
            </p>
        );
    }

    return (
        <div className="overflow-x-auto rounded-lg border">
            <table className="w-full text-sm">
                <thead className="border-b bg-muted/50 text-left text-muted-foreground">
                    <tr>
                        <th className="px-4 py-2 font-medium">Library</th>
                        <th className="px-4 py-2 font-medium">Type</th>
                        <th className="w-0 px-4 py-2 font-medium">Sync</th>
                        <th className="w-0 px-4 py-2 font-medium whitespace-nowrap">
                            Minimum role
                        </th>
                    </tr>
                </thead>
                <tbody className="divide-y">
                    {libraries.map((library) => (
                        <tr
                            key={library.id}
                            className={cn(
                                !library.syncEnabled && 'text-muted-foreground',
                            )}
                        >
                            <td className="px-4 py-2">
                                <div className="grid gap-0.5">
                                    <span className="font-medium">
                                        {library.title}
                                    </span>
                                    {library.lastSyncedAt !== null ? (
                                        <span className="text-xs text-muted-foreground">
                                            Synced{' '}
                                            <RelativeTime
                                                value={library.lastSyncedAt}
                                            />
                                        </span>
                                    ) : (
                                        library.syncEnabled && (
                                            <span className="text-xs text-muted-foreground">
                                                Not synced yet
                                            </span>
                                        )
                                    )}
                                </div>
                            </td>
                            <td className="px-4 py-2">{library.typeLabel}</td>
                            <td className="px-4 py-2">
                                <Checkbox
                                    checked={library.syncEnabled}
                                    onCheckedChange={(checked) =>
                                        updateLibrary(
                                            library,
                                            { syncEnabled: checked === true },
                                            { sync_enabled: checked === true },
                                        )
                                    }
                                    aria-label={`Sync ${library.title}`}
                                />
                            </td>
                            <td className="px-4 py-2">
                                <MinimumRoleSelect
                                    value={library.minimumRole}
                                    onValueChange={(value) =>
                                        updateLibrary(
                                            library,
                                            {
                                                minimumRole:
                                                    value as MinimumRole,
                                            },
                                            {
                                                minimum_role:
                                                    value as MinimumRole,
                                            },
                                        )
                                    }
                                    options={minimumRoles}
                                    aria-label={`Minimum role for ${library.title}`}
                                    className="w-28"
                                />
                            </td>
                        </tr>
                    ))}
                </tbody>
            </table>
        </div>
    );
}

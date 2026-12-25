import { Form } from '@inertiajs/react';
import { useState } from 'react';
import LinkServerController from '@/actions/App/Http/Controllers/Admin/LinkServerController';
import MinimumRoleSelect from '@/components/admin/servers/minimum-role-select';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Spinner } from '@/components/ui/spinner';
import { cn } from '@/lib/utils';
import type {
    ChosenServer,
    DiscoveredLibrary,
    MinimumRole,
    Option,
    UnsupportedLibrary,
} from '@/types';

type Props = {
    server: ChosenServer | undefined;
    address: string | undefined;
    libraries: DiscoveredLibrary[];
    unsupportedLibraries: UnsupportedLibrary[];
    minimumRoles: Option<MinimumRole>[];
};

/**
 * Last step: which libraries to sync and who can see them. Hidden inputs carry the choices as
 * `libraries[i][key]`, `libraries[i][sync]` (1/0) and `libraries[i][minimum_role]`.
 */
export default function LibrariesStep({
    server,
    address,
    libraries,
    unsupportedLibraries,
    minimumRoles,
}: Props) {
    const [choices, setChoices] = useState<DiscoveredLibrary[]>(libraries);

    const updateChoice = (
        key: string,
        changes: Partial<Pick<DiscoveredLibrary, 'sync' | 'minimumRole'>>,
    ) => {
        setChoices((current) =>
            current.map((library) =>
                library.key === key ? { ...library, ...changes } : library,
            ),
        );
    };

    return (
        <Form
            {...LinkServerController.store.form()}
            options={{ preserveScroll: true, preserveState: 'errors' }}
            className="flex flex-col gap-6"
        >
            {({ processing, errors }) => (
                <>
                    <div className="grid gap-1 rounded-lg border p-4">
                        <p className="font-medium">{server?.name}</p>
                        {address && (
                            <p
                                className="truncate font-mono text-sm text-muted-foreground"
                                title={address}
                            >
                                {address}
                            </p>
                        )}
                    </div>

                    {choices.length === 0 ? (
                        <p className="rounded-lg border border-dashed px-4 py-6 text-center text-sm text-muted-foreground">
                            This server has no movie, TV or music libraries.
                        </p>
                    ) : (
                        <div className="overflow-x-auto rounded-lg border">
                            <table className="w-full text-sm">
                                <thead className="border-b bg-muted/50 text-left text-muted-foreground">
                                    <tr>
                                        <th className="w-0 px-4 py-2 font-medium">
                                            Sync
                                        </th>
                                        <th className="px-4 py-2 font-medium">
                                            Library
                                        </th>
                                        <th className="px-4 py-2 font-medium">
                                            Type
                                        </th>
                                        <th className="px-4 py-2 font-medium">
                                            Minimum role
                                        </th>
                                    </tr>
                                </thead>
                                <tbody className="divide-y">
                                    {choices.map((library, index) => (
                                        <tr
                                            key={library.key}
                                            className={cn(
                                                !library.sync &&
                                                    'text-muted-foreground',
                                            )}
                                        >
                                            <td className="px-4 py-2">
                                                <input
                                                    type="hidden"
                                                    name={`libraries[${index}][key]`}
                                                    value={library.key}
                                                />
                                                <input
                                                    type="hidden"
                                                    name={`libraries[${index}][sync]`}
                                                    value={
                                                        library.sync ? '1' : '0'
                                                    }
                                                />
                                                <input
                                                    type="hidden"
                                                    name={`libraries[${index}][minimum_role]`}
                                                    value={library.minimumRole}
                                                />
                                                <Checkbox
                                                    checked={library.sync}
                                                    onCheckedChange={(
                                                        checked,
                                                    ) =>
                                                        updateChoice(
                                                            library.key,
                                                            {
                                                                sync:
                                                                    checked ===
                                                                    true,
                                                            },
                                                        )
                                                    }
                                                    aria-label={`Sync ${library.title}`}
                                                />
                                            </td>
                                            <td className="px-4 py-2 font-medium">
                                                {library.title}
                                            </td>
                                            <td className="px-4 py-2">
                                                {library.typeLabel}
                                            </td>
                                            <td className="px-4 py-2">
                                                <MinimumRoleSelect
                                                    value={library.minimumRole}
                                                    onValueChange={(value) =>
                                                        updateChoice(
                                                            library.key,
                                                            {
                                                                minimumRole:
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
                    )}

                    <LibraryErrors errors={errors} />

                    <p className="text-sm text-muted-foreground">
                        Minimum role: who can see this library. Guest = anyone
                        who can browse.
                    </p>

                    {unsupportedLibraries.length > 0 && (
                        <div className="grid gap-1 text-sm text-muted-foreground opacity-70">
                            <p className="font-medium">Not supported</p>
                            <ul className="grid gap-0.5">
                                {unsupportedLibraries.map((library) => (
                                    <li
                                        key={`${library.type}-${library.title}`}
                                    >
                                        {library.title}{' '}
                                        <span className="text-xs">
                                            ({library.type})
                                        </span>
                                    </li>
                                ))}
                            </ul>
                        </div>
                    )}

                    <div>
                        <Button type="submit" disabled={processing}>
                            {processing && <Spinner />}
                            {server?.linked ? 'Update server' : 'Link server'}
                        </Button>
                    </div>
                </>
            )}
        </Form>
    );
}

/**
 * Validation messages for `libraries` and `libraries.*.*`, without repeats.
 */
function LibraryErrors({ errors }: { errors: Record<string, string> }) {
    const messages = Array.from(
        new Set(
            Object.entries(errors)
                .filter(
                    ([key]) =>
                        key === 'libraries' || key.startsWith('libraries.'),
                )
                .map(([, message]) => message),
        ),
    );

    return messages.map((message) => (
        <InputError key={message} message={message} />
    ));
}

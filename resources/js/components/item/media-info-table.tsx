import { FlagPills } from '@/components/item/pills';
import { cn } from '@/lib/utils';
import type { ItemVersion, StreamRow } from '@/types/item';

type Props = {
    versions: ItemVersion[];
    canSeeFiles: boolean;
};

const cell = 'px-2.5 py-1.5 align-top whitespace-nowrap';

/**
 * Every version's streams in one table (user-approved): the version cell spans its streams, then stream,
 * codec, details with the flags as pills, and language. The table scrolls sideways in its own box. Admins
 * also get each version's file paths under it.
 */
export function MediaInfoTable({ versions, canSeeFiles }: Props) {
    const files = canSeeFiles
        ? versions.flatMap((version) =>
              (version.files ?? []).map((file) => ({
                  ...file,
                  versionNumber: version.number,
              })),
          )
        : [];

    return (
        <div className="min-w-0">
            <div className="min-w-0 overflow-x-auto rounded-lg border bg-card">
                <table className="w-full text-sm">
                    <thead className="border-b text-left text-muted-foreground">
                        <tr>
                            <th scope="col" className={cn(cell, 'font-medium')}>
                                Version
                            </th>
                            <th scope="col" className={cn(cell, 'font-medium')}>
                                Stream
                            </th>
                            <th scope="col" className={cn(cell, 'font-medium')}>
                                Codec
                            </th>
                            <th scope="col" className={cn(cell, 'font-medium')}>
                                Details
                            </th>
                            <th scope="col" className={cn(cell, 'font-medium')}>
                                Language
                            </th>
                        </tr>
                    </thead>
                    {versions.map((version, versionIndex) => (
                        <VersionRows
                            key={version.id}
                            version={version}
                            isLast={versionIndex === versions.length - 1}
                        />
                    ))}
                </table>
            </div>

            {files.length > 0 && (
                <ul className="mt-2.5 flex flex-col gap-1 text-sm">
                    {files.map((file) => (
                        <li key={`${file.versionNumber}:${file.path}`}>
                            <span className="text-muted-foreground">
                                Version {file.versionNumber}
                            </span>{' '}
                            <span className="font-mono text-xs break-all">
                                {file.path}
                            </span>
                            {file.size !== null && (
                                <>
                                    {' '}
                                    <span className="whitespace-nowrap text-muted-foreground">
                                        {file.size}
                                    </span>
                                </>
                            )}
                        </li>
                    ))}
                </ul>
            )}
        </div>
    );
}

/**
 * One version's rows as their own row group; the version cell spans them all. A line under each version's last
 * row separates it from the next.
 */
function VersionRows({
    version,
    isLast,
}: {
    version: ItemVersion;
    isLast: boolean;
}) {
    const versionCell = (
        <th
            scope="rowgroup"
            rowSpan={Math.max(version.streams.length, 1)}
            className={cn(cell, 'text-left font-normal', !isLast && 'border-b')}
        >
            <div>{version.number}</div>
            <div className="text-muted-foreground">{version.label}</div>
        </th>
    );

    if (version.streams.length === 0) {
        return (
            <tbody>
                <tr>
                    {versionCell}
                    <td
                        colSpan={4}
                        className={cn(
                            cell,
                            'text-muted-foreground',
                            !isLast && 'border-b',
                        )}
                    >
                        No stream details
                    </td>
                </tr>
            </tbody>
        );
    }

    return (
        <tbody>
            {version.streams.map((stream, index) => {
                const isLastRow = index === version.streams.length - 1;
                const rowCell = cn(
                    cell,
                    isLastRow
                        ? !isLast && 'border-b'
                        : 'border-b border-border/50',
                );

                return (
                    // Streams have no ID; their position within the version is stable.
                    <tr key={`${index}:${stream.kind}:${stream.codec}`}>
                        {index === 0 && versionCell}
                        <td className={rowCell}>{stream.label}</td>
                        <td className={rowCell}>{stream.codec}</td>
                        <td className={rowCell}>
                            <StreamDetails stream={stream} />
                        </td>
                        <td className={rowCell}>
                            {stream.language ?? <Muted>—</Muted>}
                        </td>
                    </tr>
                );
            })}
        </tbody>
    );
}

/**
 * The details text followed by the flags as pills, or a muted dash when there are neither.
 */
function StreamDetails({ stream }: { stream: StreamRow }) {
    if (stream.details === null && stream.flags.length === 0) {
        return <Muted>—</Muted>;
    }

    return (
        <span className="inline-flex items-center gap-1.5">
            {stream.details !== null && <span>{stream.details}</span>}
            {stream.details !== null && stream.flags.length > 0 && ' '}
            <FlagPills items={stream.flags} />
        </span>
    );
}

function Muted({ children }: { children: string }) {
    return <span className="text-muted-foreground">{children}</span>;
}

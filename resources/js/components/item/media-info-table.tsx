import { FilePath } from '@/components/item/file-path';
import { FlagPills } from '@/components/item/pills';
import { cn } from '@/lib/utils';
import type { ItemFile, ItemVersion, StreamRow } from '@/types/item';

type Props = {
    versions: ItemVersion[];
    canSeeFiles: boolean;
};

const cell = 'px-2.5 py-1.5 align-top whitespace-nowrap';

/**
 * Every version's streams in one table (user-approved): the version cell spans its rows, then stream, codec,
 * details with the flags as pills, and language. The table scrolls sideways in its own box. For admins each
 * version's rows start with its files as shaded rows (path and size) spanning the stream columns.
 */
export function MediaInfoTable({ versions, canSeeFiles }: Props) {
    return (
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
                        files={canSeeFiles ? (version.files ?? []) : []}
                        isLast={versionIndex === versions.length - 1}
                    />
                ))}
            </table>
        </div>
    );
}

/**
 * One version's rows as their own row group: its files first, then its streams ("No stream details" when it
 * has neither); the version cell spans them all. A line under each version's last row separates it from the
 * next.
 */
function VersionRows({
    version,
    files,
    isLast,
}: {
    version: ItemVersion;
    files: ItemFile[];
    isLast: boolean;
}) {
    const rowCount = files.length + version.streams.length;
    const rowBorder = (index: number) =>
        index === Math.max(rowCount, 1) - 1
            ? !isLast && 'border-b'
            : 'border-b border-border/50';
    const versionCell = (
        <th
            scope="rowgroup"
            rowSpan={Math.max(rowCount, 1)}
            className={cn(cell, 'text-left font-normal', !isLast && 'border-b')}
        >
            <div>{version.number}</div>
            <div className="text-muted-foreground">{version.label}</div>
        </th>
    );

    if (rowCount === 0) {
        return (
            <tbody>
                <tr>
                    {versionCell}
                    <td
                        colSpan={4}
                        className={cn(
                            cell,
                            'text-muted-foreground',
                            rowBorder(0),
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
            {files.map((file, index) => (
                <tr key={`file:${file.path}`}>
                    {index === 0 && versionCell}
                    <td
                        colSpan={4}
                        className={cn(
                            'bg-muted/40 px-2.5 py-2',
                            rowBorder(index),
                        )}
                    >
                        <div className="flex items-baseline gap-3.5">
                            <span className="text-xs whitespace-nowrap text-muted-foreground">
                                {files.length > 1
                                    ? `Part ${index + 1}`
                                    : 'File'}
                            </span>
                            <FilePath
                                path={file.path}
                                className="min-w-0 flex-1"
                            />
                            {file.size !== null && (
                                <span className="whitespace-nowrap text-muted-foreground tabular-nums">
                                    {file.size}
                                </span>
                            )}
                        </div>
                    </td>
                </tr>
            ))}
            {version.streams.map((stream, streamIndex) => {
                const index = files.length + streamIndex;
                const rowCell = cn(cell, rowBorder(index));

                return (
                    // Streams have no ID; their position within the version is stable.
                    <tr key={`${streamIndex}:${stream.kind}:${stream.codec}`}>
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

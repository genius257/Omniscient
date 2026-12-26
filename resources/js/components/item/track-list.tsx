import { Link } from '@inertiajs/react';
import { cn } from '@/lib/utils';
import type { TrackDisc } from '@/types/item';

type Props = {
    discs: TrackDisc[];
};

/**
 * An album's tracks as one table, so the columns line up across discs, with a "Disc 1" heading row only
 * when the album has several discs. A track that names its own artist shows it on a muted second line under
 * the title (user-approved layout A1); the cells line up on the first line.
 */
export function TrackList({ discs }: Props) {
    return (
        <div className="min-w-0 overflow-x-auto">
            <table className="w-full text-sm">
                <thead className="sr-only">
                    <tr>
                        <th scope="col">Number</th>
                        <th scope="col">Title</th>
                        <th scope="col">Duration</th>
                        <th scope="col">Format</th>
                    </tr>
                </thead>
                {discs.map((disc, index) => (
                    <tbody key={disc.number ?? `disc-${index}`}>
                        {discs.length > 1 && (
                            <tr>
                                <th
                                    scope="colgroup"
                                    colSpan={4}
                                    className={cn(
                                        'pb-1.5 text-left text-sm font-medium text-muted-foreground',
                                        index > 0 && 'pt-6',
                                    )}
                                >
                                    Disc {disc.number ?? index + 1}
                                </th>
                            </tr>
                        )}
                        {disc.tracks.map((track, trackIndex) => (
                            <tr
                                key={track.id}
                                className={cn(
                                    'align-baseline',
                                    trackIndex < disc.tracks.length - 1 &&
                                        'border-b border-border/50',
                                )}
                            >
                                <td className="w-0 py-1.5 pr-3 text-right whitespace-nowrap text-muted-foreground tabular-nums">
                                    {track.number}
                                </td>
                                <td className="py-1.5 pr-3">
                                    <Link
                                        href={track.href}
                                        className="rounded-sm hover:underline focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none"
                                    >
                                        {track.title}
                                    </Link>
                                    {track.artist !== null && (
                                        <span className="block text-xs text-muted-foreground">
                                            {track.artist}
                                        </span>
                                    )}
                                </td>
                                <td className="w-0 py-1.5 pr-3 text-right whitespace-nowrap tabular-nums">
                                    {track.duration}
                                </td>
                                <td className="w-0 py-1.5 whitespace-nowrap text-muted-foreground">
                                    {track.format}
                                </td>
                            </tr>
                        ))}
                    </tbody>
                ))}
            </table>
        </div>
    );
}

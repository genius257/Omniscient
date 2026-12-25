import { Link } from '@inertiajs/react';
import { cn } from '@/lib/utils';
import type { TrackDisc } from '@/types/item';

type Props = {
    discs: TrackDisc[];
};

/**
 * An album's tracks as one table, so the columns line up across discs, with a "Disc 1" heading row only
 * when the album has several discs. The artist column appears only when a track names its own artist.
 */
export function TrackList({ discs }: Props) {
    const hasArtists = discs.some((disc) =>
        disc.tracks.some((track) => track.artist !== null),
    );
    const columnCount = hasArtists ? 5 : 4;

    return (
        <div className="min-w-0 overflow-x-auto">
            <table className="w-full text-sm">
                <thead className="sr-only">
                    <tr>
                        <th scope="col">Number</th>
                        <th scope="col">Title</th>
                        {hasArtists && <th scope="col">Artist</th>}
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
                                    colSpan={columnCount}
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
                                </td>
                                {hasArtists && (
                                    <td className="py-1.5 pr-3 text-muted-foreground">
                                        {track.artist}
                                    </td>
                                )}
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

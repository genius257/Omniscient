import { Link } from '@inertiajs/react';
import { HighlightPills } from '@/components/item/pills';
import { Artwork } from '@/components/media/artwork';
import type { EpisodeRow } from '@/types/item';

type Props = {
    episodes: EpisodeRow[];
};

/**
 * A season's episodes as rows: the still, "E05 · Title" linking to the episode, when it aired and how long it
 * runs, its key facts and the start of its summary.
 */
export function EpisodeList({ episodes }: Props) {
    return (
        <ol className="flex flex-col gap-4">
            {episodes.map((episode) => {
                const facts = [episode.aired, episode.duration].filter(
                    (fact) => fact !== null,
                );

                return (
                    <li key={episode.id} className="flex min-w-0 gap-4">
                        <Link
                            href={episode.href}
                            tabIndex={-1}
                            aria-hidden
                            className="w-28 shrink-0 sm:w-40"
                        >
                            <Artwork
                                src={episode.thumbUrl}
                                alt=""
                                shape="wide"
                                type="episode"
                            />
                        </Link>
                        <div className="min-w-0 flex-1">
                            <h3 className="font-medium">
                                <Link
                                    href={episode.href}
                                    className="rounded-sm hover:underline focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none"
                                >
                                    {episode.number} · {episode.title}
                                </Link>
                            </h3>
                            {facts.length > 0 && (
                                <p className="text-sm text-muted-foreground">
                                    {facts.join(' · ')}
                                </p>
                            )}
                            <HighlightPills
                                items={episode.highlights}
                                className="mt-1.5"
                            />
                            {episode.summary !== null && (
                                <p className="mt-1.5 line-clamp-2 max-w-[72ch] text-sm text-foreground/80">
                                    {episode.summary}
                                </p>
                            )}
                        </div>
                    </li>
                );
            })}
        </ol>
    );
}

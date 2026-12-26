import { useState } from 'react';
import { FilterLink } from '@/components/item/filter-link';
import { cn } from '@/lib/utils';
import type { CastMember, CrewMember } from '@/types/item';

type Props = {
    cast: CastMember[];
    crew: CrewMember[];
};

type Person = {
    key: string;
    name: string;
    initials: string;
    photoUrl: string | null;
    credit: string | null;
    href: string | null;
    tooltip: string | null;
};

/**
 * Cast first, then crew: each person as a circle with their photo or initials, the name and the role or
 * job. A person with an `href` links to the library filtered by them; on hover the entry gets a soft
 * background and the name is underlined.
 */
export function PeopleGrid({ cast, crew }: Props) {
    const people: Person[] = [
        ...cast.map((member, index) => ({
            key: `cast:${index}:${member.name}`,
            name: member.name,
            initials: member.initials,
            photoUrl: member.photoUrl,
            credit: member.role,
            href: member.href,
            tooltip: member.tooltip,
        })),
        ...crew.map((member, index) => ({
            key: `crew:${index}:${member.name}`,
            name: member.name,
            initials: member.initials,
            photoUrl: member.photoUrl,
            credit: member.job,
            href: member.href,
            tooltip: member.tooltip,
        })),
    ];

    return (
        <ul className="grid grid-cols-[repeat(auto-fill,minmax(170px,1fr))] gap-3.5">
            {people.map((person) => (
                <li key={person.key} className="min-w-0">
                    {person.href === null ? (
                        <div className="flex min-w-0 items-center gap-2.5">
                            <PersonDetails person={person} />
                        </div>
                    ) : (
                        // The negative margins keep the entry where a plain one sits; the padding gives the hover
                        // background room around the circle and the text.
                        <FilterLink
                            href={person.href}
                            tooltip={person.tooltip}
                            className="group -my-1 -mr-2 -ml-1 flex min-w-0 items-center gap-2.5 rounded-lg py-1 pr-2 pl-1 transition-colors hover:bg-muted/50"
                        >
                            <PersonDetails person={person} />
                        </FilterLink>
                    )}
                </li>
            ))}
        </ul>
    );
}

/**
 * The avatar circle, the name and the credit. Plain entries show a truncated name or credit in full as a
 * native title; linked entries leave that to their tooltip, which names the person, so two tooltips never
 * show at once.
 */
function PersonDetails({ person }: { person: Person }) {
    const isLink = person.href !== null;

    return (
        <>
            <Avatar initials={person.initials} photoUrl={person.photoUrl} />
            <div className="min-w-0">
                <div
                    className={cn(
                        'truncate',
                        isLink && 'underline-offset-3 group-hover:underline',
                    )}
                    title={isLink ? undefined : person.name}
                >
                    {person.name}
                </div>
                {person.credit !== null && (
                    <div
                        className="truncate text-xs text-muted-foreground"
                        title={isLink ? undefined : person.credit}
                    >
                        {person.credit}
                    </div>
                )}
            </div>
        </>
    );
}

/**
 * The person's photo in a circle, over their initials: the initials show while the photo loads and stay when
 * there is no photo or it fails to load. Decorative, as the name is next to it.
 */
function Avatar({
    initials,
    photoUrl,
}: {
    initials: string;
    photoUrl: string | null;
}) {
    const [failedUrl, setFailedUrl] = useState<string | null>(null);

    return (
        <span
            aria-hidden
            className="relative grid size-11 shrink-0 place-items-center overflow-hidden rounded-full bg-muted text-sm font-semibold"
        >
            {initials}
            {photoUrl !== null && failedUrl !== photoUrl && (
                <img
                    src={photoUrl}
                    alt=""
                    loading="lazy"
                    decoding="async"
                    onError={() => setFailedUrl(photoUrl)}
                    className="absolute inset-0 size-full object-cover"
                />
            )}
        </span>
    );
}

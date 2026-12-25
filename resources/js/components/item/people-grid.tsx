import type { CastMember, CrewMember } from '@/types/item';

type Props = {
    cast: CastMember[];
    crew: CrewMember[];
};

type Person = {
    key: string;
    name: string;
    initials: string;
    credit: string | null;
};

/**
 * Cast first, then crew: each person as a circle with their initials, the name and the role or job.
 */
export function PeopleGrid({ cast, crew }: Props) {
    const people: Person[] = [
        ...cast.map((member, index) => ({
            key: `cast:${index}:${member.name}`,
            name: member.name,
            initials: member.initials,
            credit: member.role,
        })),
        ...crew.map((member, index) => ({
            key: `crew:${index}:${member.name}`,
            name: member.name,
            initials: member.initials,
            credit: member.job,
        })),
    ];

    return (
        <ul className="grid grid-cols-[repeat(auto-fill,minmax(170px,1fr))] gap-3.5">
            {people.map((person) => (
                <li
                    key={person.key}
                    className="flex min-w-0 items-center gap-2.5"
                >
                    <span
                        aria-hidden
                        className="grid size-11 shrink-0 place-items-center rounded-full bg-muted text-sm font-semibold"
                    >
                        {person.initials}
                    </span>
                    <div className="min-w-0">
                        <div className="truncate" title={person.name}>
                            {person.name}
                        </div>
                        {person.credit !== null && (
                            <div
                                className="truncate text-xs text-muted-foreground"
                                title={person.credit}
                            >
                                {person.credit}
                            </div>
                        )}
                    </div>
                </li>
            ))}
        </ul>
    );
}

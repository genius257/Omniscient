import type { LetterJump } from '@/types/catalog';

type Props = {
    letters: LetterJump[];
    onJump: (entry: LetterJump) => void;
};

/**
 * The thin A-Z list at the right edge of the results (when sorted by title). Letters without items are
 * dimmed and disabled.
 */
export function LetterStrip({ letters, onJump }: Props) {
    return (
        <nav
            aria-label="Jump to letter"
            className="flex w-7 shrink-0 [scrollbar-width:none] flex-col items-center overflow-y-auto py-2"
        >
            {letters.map((entry) => (
                <button
                    key={entry.letter}
                    type="button"
                    disabled={entry.page === null}
                    onClick={() => onJump(entry)}
                    aria-label={
                        entry.letter === '#'
                            ? 'Jump to titles that start with a digit or symbol'
                            : `Jump to ${entry.letter}`
                    }
                    className="w-6 shrink-0 rounded-sm py-px text-center text-[11px] leading-tight font-medium outline-none hover:bg-accent focus-visible:ring-2 focus-visible:ring-ring disabled:pointer-events-none disabled:opacity-35"
                >
                    {entry.letter}
                </button>
            ))}
        </nav>
    );
}

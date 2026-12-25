import { Search } from 'lucide-react';
import { KeyHint } from '@/components/search/key-hint';
import { isApplePlatform } from '@/hooks/use-search-shortcut';
import { cn } from '@/lib/utils';

/**
 * The top bar's search control: looks like a field on wider screens, an icon button on phones. Opens the
 * search palette.
 */
export function SearchTrigger({
    onClick,
    className,
}: {
    onClick: () => void;
    className?: string;
}) {
    return (
        <button
            type="button"
            onClick={onClick}
            aria-label="Search"
            aria-haspopup="dialog"
            aria-keyshortcuts={isApplePlatform ? 'Meta+K' : 'Control+K'}
            className={cn(
                'inline-flex size-9 shrink-0 items-center justify-center gap-2 rounded-lg border border-input text-sm text-muted-foreground shadow-xs transition-colors outline-none hover:border-ring hover:text-foreground focus-visible:border-ring focus-visible:ring-[3px] focus-visible:ring-ring/50 md:w-[260px] md:justify-start md:pr-2 md:pl-2.5 dark:bg-input/30',
                className,
            )}
        >
            <Search className="size-4 shrink-0" aria-hidden />
            <span className="hidden md:inline">Search…</span>
            <KeyHint className="ml-auto hidden md:inline-flex" aria-hidden>
                {isApplePlatform ? '⌘ K' : 'Ctrl K'}
            </KeyHint>
        </button>
    );
}

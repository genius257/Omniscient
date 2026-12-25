import { useCallback, useState } from 'react';
import { SearchPalette } from '@/components/search/search-palette';
import { SearchTrigger } from '@/components/search/search-trigger';
import { useSearchShortcut } from '@/hooks/use-search-shortcut';

/**
 * The top bar's search: the trigger, the palette it opens, and the Ctrl/Cmd+K shortcut.
 */
export function GlobalSearch({ className }: { className?: string }) {
    const [isOpen, setOpen] = useState(false);
    const open = useCallback(() => setOpen(true), []);

    useSearchShortcut(isOpen, open);

    return (
        <>
            <SearchTrigger onClick={open} className={className} />
            <SearchPalette open={isOpen} onOpenChange={setOpen} />
        </>
    );
}

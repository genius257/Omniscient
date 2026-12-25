import { BookmarkPlus, Check, ChevronDown, Settings2 } from 'lucide-react';
import { useId, useState } from 'react';
import { useCatalogNavigation } from '@/components/catalog/catalog-navigation';
import {
    pickedViewKey,
    useStoredValue,
} from '@/components/catalog/catalog-storage';
import { withQuery } from '@/components/catalog/catalog-url';
import { ManageViewsDialog } from '@/components/catalog/manage-views-dialog';
import { SaveViewDialog } from '@/components/catalog/save-view-dialog';
import { Button } from '@/components/ui/button';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuItem,
    DropdownMenuSeparator,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import { cn } from '@/lib/utils';
import type {
    CatalogLibrary,
    CatalogTabSummary,
    SavedViewSummary,
} from '@/types/catalog';

type Props = {
    library: CatalogLibrary;
    tab: CatalogTabSummary;
    views: SavedViewSummary[];
    query: string;
    resetHref: string;
};

/**
 * The "View" picker at the top of the filter panel: all items, the user's saved views, save and manage.
 */
export function ViewPicker({ library, tab, views, query, resetHref }: Props) {
    const { visit } = useCatalogNavigation();
    const [pickedId, setPickedId] = useStoredValue(
        'session',
        pickedViewKey(library.id, tab.slug),
    );
    const labelId = useId();
    const [isSaveOpen, setSaveOpen] = useState(false);
    const [isManageOpen, setManageOpen] = useState(false);

    const pickedView = views.find((view) => String(view.id) === pickedId);
    const matchingView =
        pickedView?.query === query
            ? pickedView
            : views.find((view) => view.query === query);

    let label = 'Custom filters';

    if (matchingView) {
        label = matchingView.name;
    } else if (query === '') {
        label = 'All items';
    } else if (pickedView) {
        label = `${pickedView.name} (edited)`;
    }

    return (
        <div className="grid gap-1.5">
            <span id={labelId} className="px-0.5 text-xs text-muted-foreground">
                View
            </span>

            <DropdownMenu modal={false}>
                <DropdownMenuTrigger asChild>
                    <Button
                        variant="outline"
                        className="w-full justify-between px-3 font-normal"
                        aria-describedby={labelId}
                    >
                        <span className="truncate">{label}</span>
                        <ChevronDown className="opacity-50" />
                    </Button>
                </DropdownMenuTrigger>
                <DropdownMenuContent
                    align="start"
                    className="w-(--radix-dropdown-menu-trigger-width) min-w-56"
                >
                    <DropdownMenuItem
                        onSelect={() => {
                            setPickedId(null);
                            visit(resetHref);
                        }}
                    >
                        <Check className={cn(query !== '' && 'invisible')} />
                        All items
                    </DropdownMenuItem>
                    {views.map((view) => (
                        <DropdownMenuItem
                            key={view.id}
                            onSelect={() => {
                                setPickedId(String(view.id));
                                visit(withQuery(resetHref, view.query));
                            }}
                        >
                            <Check
                                className={cn(
                                    view.query !== query && 'invisible',
                                )}
                            />
                            <span className="truncate">{view.name}</span>
                        </DropdownMenuItem>
                    ))}
                    <DropdownMenuSeparator />
                    <DropdownMenuItem onSelect={() => setSaveOpen(true)}>
                        <BookmarkPlus />
                        Save current view…
                    </DropdownMenuItem>
                    <DropdownMenuItem
                        disabled={views.length === 0}
                        onSelect={() => setManageOpen(true)}
                    >
                        <Settings2 />
                        Manage views…
                    </DropdownMenuItem>
                </DropdownMenuContent>
            </DropdownMenu>

            <SaveViewDialog
                open={isSaveOpen}
                onOpenChange={setSaveOpen}
                library={library}
                tab={tab}
                query={query}
                onSaved={(view) => setPickedId(String(view.id))}
            />
            <ManageViewsDialog
                open={isManageOpen}
                onOpenChange={setManageOpen}
                views={views}
                tabLabel={tab.label}
            />
        </div>
    );
}

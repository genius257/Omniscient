import { Form } from '@inertiajs/react';
import { showViewStatusToast } from '@/components/catalog/view-status-toast';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogClose,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import { store } from '@/routes/saved-views';
import type {
    CatalogLibrary,
    CatalogTabSummary,
    SavedViewSummary,
} from '@/types/catalog';

type Props = {
    open: boolean;
    onOpenChange: (open: boolean) => void;
    library: CatalogLibrary;
    tab: CatalogTabSummary;
    query: string;
    /** Called with the new view after it is saved. */
    onSaved: (view: SavedViewSummary) => void;
};

/**
 * Names the current filters, sort and layout of a library tab as a saved view.
 */
export function SaveViewDialog({
    open,
    onOpenChange,
    library,
    tab,
    query,
    onSaved,
}: Props) {
    return (
        <Dialog open={open} onOpenChange={onOpenChange}>
            <DialogContent>
                <DialogHeader>
                    <DialogTitle>Save current view</DialogTitle>
                    <DialogDescription>
                        Keeps the filters, sort and layout of {tab.label} under
                        a name. Only you see your views.
                    </DialogDescription>
                </DialogHeader>

                <Form
                    {...store.form({ library: library.id, tab: tab.slug })}
                    options={{
                        only: ['views', 'status'],
                        preserveScroll: true,
                        preserveState: true,
                    }}
                    onSuccess={(page) => {
                        const views =
                            (page.props.views as SavedViewSummary[] | null) ??
                            [];
                        // The newest view with this query is the one just saved.
                        const saved = views
                            .filter((view) => view.query === query)
                            .sort((a, b) => b.id - a.id)[0];

                        if (saved) {
                            onSaved(saved);
                        }

                        showViewStatusToast(page);
                        onOpenChange(false);
                    }}
                    className="space-y-6"
                >
                    {({ processing, errors }) => (
                        <>
                            <input type="hidden" name="query" value={query} />

                            <div className="grid gap-2">
                                <Label htmlFor="save-view-name">Name</Label>
                                <Input
                                    id="save-view-name"
                                    name="name"
                                    required
                                    maxLength={100}
                                    autoComplete="off"
                                    placeholder="4K HDR movies"
                                    autoFocus
                                />
                                <InputError message={errors.name} />
                                <InputError message={errors.query} />
                            </div>

                            <DialogFooter className="gap-2">
                                <DialogClose asChild>
                                    <Button type="button" variant="secondary">
                                        Cancel
                                    </Button>
                                </DialogClose>
                                <Button type="submit" disabled={processing}>
                                    {processing && <Spinner />}
                                    Save view
                                </Button>
                            </DialogFooter>
                        </>
                    )}
                </Form>
            </DialogContent>
        </Dialog>
    );
}

import { router } from '@inertiajs/react';
import { Trash2 } from 'lucide-react';
import { useState } from 'react';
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
import { Spinner } from '@/components/ui/spinner';
import { destroy, update } from '@/routes/saved-views';
import type { SavedViewSummary } from '@/types/catalog';

type Props = {
    open: boolean;
    onOpenChange: (open: boolean) => void;
    views: SavedViewSummary[];
    tabLabel: string;
};

/**
 * Only the view list comes back after a change; the results stay as they are.
 */
const viewRequestOptions: {
    only: string[];
    preserveScroll: boolean;
    preserveState: boolean;
} = {
    only: ['views', 'status'],
    preserveScroll: true,
    preserveState: true,
};

/**
 * Renames and deletes the signed-in user's saved views of a library tab.
 */
export function ManageViewsDialog({
    open,
    onOpenChange,
    views,
    tabLabel,
}: Props) {
    return (
        <Dialog open={open} onOpenChange={onOpenChange}>
            <DialogContent className="sm:max-w-lg">
                <DialogHeader>
                    <DialogTitle>Manage views</DialogTitle>
                    <DialogDescription>
                        Rename or delete your saved views of {tabLabel}.
                    </DialogDescription>
                </DialogHeader>

                {views.length === 0 ? (
                    <p className="text-sm text-muted-foreground">
                        No saved views left.
                    </p>
                ) : (
                    <ul className="divide-y rounded-md border">
                        {views.map((view) => (
                            <ManageViewRow key={view.id} view={view} />
                        ))}
                    </ul>
                )}

                <DialogFooter>
                    <DialogClose asChild>
                        <Button type="button" variant="secondary">
                            Done
                        </Button>
                    </DialogClose>
                </DialogFooter>
            </DialogContent>
        </Dialog>
    );
}

function firstError(errors: Record<string, string>): string {
    return (
        errors.name ??
        Object.values(errors)[0] ??
        'Something went wrong. Try again.'
    );
}

function ManageViewRow({ view }: { view: SavedViewSummary }) {
    const [name, setName] = useState(view.name);
    const [error, setError] = useState<string | null>(null);
    const [processing, setProcessing] = useState(false);
    const [confirmingDelete, setConfirmingDelete] = useState(false);
    const trimmedName = name.trim();
    const canRename = trimmedName !== '' && trimmedName !== view.name;

    const rename = () => {
        if (!canRename) {
            return;
        }

        router.put(
            update.url(view.id),
            { name: trimmedName },
            {
                ...viewRequestOptions,
                onStart: () => setProcessing(true),
                onFinish: () => setProcessing(false),
                onError: (errors) => setError(firstError(errors)),
                onSuccess: (page) => {
                    setError(null);
                    showViewStatusToast(page);
                },
            },
        );
    };

    const remove = () => {
        router.delete(destroy.url(view.id), {
            ...viewRequestOptions,
            onStart: () => setProcessing(true),
            onFinish: () => setProcessing(false),
            onError: (errors) => setError(firstError(errors)),
            onSuccess: showViewStatusToast,
        });
    };

    if (confirmingDelete) {
        return (
            <li className="flex flex-wrap items-center gap-2 p-2">
                <p className="min-w-0 flex-1 truncate px-1 text-sm">
                    Delete <span className="font-medium">{view.name}</span>?
                </p>
                <Button
                    type="button"
                    variant="secondary"
                    size="sm"
                    onClick={() => setConfirmingDelete(false)}
                >
                    Cancel
                </Button>
                <Button
                    type="button"
                    variant="destructive"
                    size="sm"
                    disabled={processing}
                    onClick={remove}
                >
                    {processing && <Spinner />}
                    Delete
                </Button>
                <InputError message={error ?? undefined} className="w-full" />
            </li>
        );
    }

    return (
        <li className="p-2">
            <form
                className="flex items-center gap-2"
                onSubmit={(event) => {
                    event.preventDefault();
                    rename();
                }}
            >
                <Input
                    value={name}
                    onChange={(event) => setName(event.target.value)}
                    maxLength={100}
                    aria-label={`Name of the view ${view.name}`}
                    aria-invalid={error !== null}
                    className="h-8"
                />
                <Button
                    type="submit"
                    variant="outline"
                    size="sm"
                    disabled={processing || !canRename}
                >
                    {processing && <Spinner />}
                    Rename
                </Button>
                <Button
                    type="button"
                    variant="ghost"
                    size="icon"
                    className="size-8 shrink-0"
                    aria-label={`Delete the view ${view.name}`}
                    onClick={() => {
                        setError(null);
                        setConfirmingDelete(true);
                    }}
                >
                    <Trash2 />
                </Button>
            </form>
            <InputError message={error ?? undefined} className="mt-1 px-1" />
        </li>
    );
}

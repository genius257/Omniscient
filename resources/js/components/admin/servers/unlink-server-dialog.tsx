import { Form } from '@inertiajs/react';
import ServerController from '@/actions/App/Http/Controllers/Admin/ServerController';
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
import { Spinner } from '@/components/ui/spinner';
import type { LinkedServer } from '@/types';

type Props = {
    server: LinkedServer;
    open: boolean;
    onOpenChange: (open: boolean) => void;
};

export default function UnlinkServerDialog({
    server,
    open,
    onOpenChange,
}: Props) {
    return (
        <Dialog open={open} onOpenChange={onOpenChange}>
            <DialogContent>
                <DialogHeader>
                    <DialogTitle>Unlink {server.name}?</DialogTitle>
                    <DialogDescription>
                        Omniscient forgets this server and its library settings.
                        Nothing changes on the Plex server.
                    </DialogDescription>
                </DialogHeader>

                <Form
                    {...ServerController.destroy.form(server.id)}
                    options={{ preserveScroll: true }}
                    onSuccess={() => onOpenChange(false)}
                    className="space-y-6"
                >
                    {({ processing, errors }) => (
                        <>
                            <InputError message={errors.server} />

                            <DialogFooter className="gap-2">
                                <DialogClose asChild>
                                    <Button type="button" variant="secondary">
                                        Cancel
                                    </Button>
                                </DialogClose>
                                <Button
                                    type="submit"
                                    variant="destructive"
                                    disabled={processing}
                                >
                                    {processing && <Spinner />}
                                    Unlink server
                                </Button>
                            </DialogFooter>
                        </>
                    )}
                </Form>
            </DialogContent>
        </Dialog>
    );
}

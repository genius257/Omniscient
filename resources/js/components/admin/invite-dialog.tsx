import { Form } from '@inertiajs/react';
import { Send } from 'lucide-react';
import { useState } from 'react';
import InviteController from '@/actions/App/Http/Controllers/Admin/InviteController';
import RoleSelect from '@/components/admin/role-select';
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
    DialogTrigger,
} from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import type { Role } from '@/types';

type Props = {
    roles: Role[];
};

export default function InviteDialog({ roles }: Props) {
    const [open, setOpen] = useState(false);

    return (
        <Dialog open={open} onOpenChange={setOpen}>
            <DialogTrigger asChild>
                <Button variant="outline">
                    <Send />
                    Invite
                </Button>
            </DialogTrigger>
            <DialogContent>
                <DialogHeader>
                    <DialogTitle>Invite someone</DialogTitle>
                    <DialogDescription>
                        Create a single-use registration link. You choose the
                        role the new account gets.
                    </DialogDescription>
                </DialogHeader>

                <Form
                    {...InviteController.store.form()}
                    options={{ preserveScroll: true }}
                    onSuccess={() => setOpen(false)}
                    className="space-y-6"
                >
                    {({ processing, errors }) => (
                        <>
                            <div className="grid gap-2">
                                <Label htmlFor="invite-role">Role</Label>
                                <RoleSelect
                                    id="invite-role"
                                    name="role"
                                    defaultValue="user"
                                    roles={roles}
                                    className="w-full"
                                />
                                <InputError message={errors.role} />
                            </div>

                            <div className="grid gap-2">
                                <Label htmlFor="invite-valid-for-days">
                                    Valid for (days)
                                </Label>
                                <Input
                                    id="invite-valid-for-days"
                                    type="number"
                                    name="valid_for_days"
                                    required
                                    min={1}
                                    max={30}
                                    defaultValue={7}
                                />
                                <InputError message={errors.valid_for_days} />
                            </div>

                            <DialogFooter className="gap-2">
                                <DialogClose asChild>
                                    <Button type="button" variant="secondary">
                                        Cancel
                                    </Button>
                                </DialogClose>
                                <Button type="submit" disabled={processing}>
                                    {processing && <Spinner />}
                                    Create invite link
                                </Button>
                            </DialogFooter>
                        </>
                    )}
                </Form>
            </DialogContent>
        </Dialog>
    );
}

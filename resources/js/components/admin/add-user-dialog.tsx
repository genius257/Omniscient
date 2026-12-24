import { Form } from '@inertiajs/react';
import { UserPlus } from 'lucide-react';
import { useState } from 'react';
import UserController from '@/actions/App/Http/Controllers/Admin/UserController';
import RoleSelect from '@/components/admin/role-select';
import InputError from '@/components/input-error';
import PasswordInput from '@/components/password-input';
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
    passwordRules: string;
};

export default function AddUserDialog({ roles, passwordRules }: Props) {
    const [open, setOpen] = useState(false);

    return (
        <Dialog open={open} onOpenChange={setOpen}>
            <DialogTrigger asChild>
                <Button>
                    <UserPlus />
                    Add user
                </Button>
            </DialogTrigger>
            <DialogContent>
                <DialogHeader>
                    <DialogTitle>Add user</DialogTitle>
                    <DialogDescription>
                        Create an account directly. Share the password with the
                        person; they can change it in their settings.
                    </DialogDescription>
                </DialogHeader>

                <Form
                    {...UserController.store.form()}
                    options={{ preserveScroll: true }}
                    resetOnError={['password', 'password_confirmation']}
                    onSuccess={() => setOpen(false)}
                    className="space-y-6"
                >
                    {({ processing, errors }) => (
                        <>
                            <div className="grid gap-2">
                                <Label htmlFor="add-user-name">Name</Label>
                                <Input
                                    id="add-user-name"
                                    name="name"
                                    required
                                    autoComplete="off"
                                    placeholder="Full name"
                                />
                                <InputError message={errors.name} />
                            </div>

                            <div className="grid gap-2">
                                <Label htmlFor="add-user-email">
                                    Email address
                                </Label>
                                <Input
                                    id="add-user-email"
                                    type="email"
                                    name="email"
                                    required
                                    autoComplete="off"
                                    placeholder="email@example.com"
                                />
                                <InputError message={errors.email} />
                            </div>

                            <div className="grid gap-2">
                                <Label htmlFor="add-user-password">
                                    Password
                                </Label>
                                <PasswordInput
                                    id="add-user-password"
                                    name="password"
                                    required
                                    autoComplete="new-password"
                                    placeholder="Password"
                                    passwordrules={passwordRules}
                                />
                                <InputError message={errors.password} />
                            </div>

                            <div className="grid gap-2">
                                <Label htmlFor="add-user-password-confirmation">
                                    Confirm password
                                </Label>
                                <PasswordInput
                                    id="add-user-password-confirmation"
                                    name="password_confirmation"
                                    required
                                    autoComplete="new-password"
                                    placeholder="Confirm password"
                                    passwordrules={passwordRules}
                                />
                                <InputError
                                    message={errors.password_confirmation}
                                />
                            </div>

                            <div className="grid gap-2">
                                <Label htmlFor="add-user-role">Role</Label>
                                <RoleSelect
                                    id="add-user-role"
                                    name="role"
                                    defaultValue="user"
                                    roles={roles}
                                    className="w-full"
                                />
                                <InputError message={errors.role} />
                            </div>

                            <DialogFooter className="gap-2">
                                <DialogClose asChild>
                                    <Button type="button" variant="secondary">
                                        Cancel
                                    </Button>
                                </DialogClose>
                                <Button type="submit" disabled={processing}>
                                    {processing && <Spinner />}
                                    Add user
                                </Button>
                            </DialogFooter>
                        </>
                    )}
                </Form>
            </DialogContent>
        </Dialog>
    );
}

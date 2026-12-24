import { useForm } from '@inertiajs/react';
import { CircleCheck } from 'lucide-react';
import type { FormEvent } from 'react';
import { useState } from 'react';
import AlertError from '@/components/alert-error';
import InputError from '@/components/input-error';
import PasswordInput from '@/components/password-input';
import { defaultPorts, driverLabel } from '@/components/setup/database-drivers';
import type { DatabaseDriver } from '@/components/setup/database-drivers';
import { Alert, AlertDescription, AlertTitle } from '@/components/ui/alert';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import { Spinner } from '@/components/ui/spinner';
import { test, update } from '@/routes/setup/database';

type Props = {
    drivers: DatabaseDriver[];
    connectionOk: boolean;
};

/**
 * Connection details for another database server, with "Test connection" and "Save and continue".
 */
export default function DatabaseSwitchForm({ drivers, connectionOk }: Props) {
    const initialDriver = drivers[0] ?? 'mariadb';
    const form = useForm({
        driver: initialDriver,
        host: '',
        port: defaultPorts[initialDriver],
        database: '',
        username: '',
        password: '',
    });
    const errors: Partial<Record<string, string>> = form.errors;
    const [portEdited, setPortEdited] = useState(false);
    const [action, setAction] = useState<'test' | 'save'>('test');

    function changeDriver(value: string) {
        const driver = drivers.find((option) => option === value);

        if (driver === undefined) {
            return;
        }

        form.setData((data) => ({
            ...data,
            driver,
            port: portEdited ? data.port : defaultPorts[driver],
        }));
    }

    function submit(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();

        const submitter = (event.nativeEvent as SubmitEvent).submitter;
        const next =
            submitter instanceof HTMLButtonElement && submitter.value === 'save'
                ? 'save'
                : 'test';

        setAction(next);
        form.submit(next === 'save' ? update() : test(), {
            preserveScroll: true,
        });
    }

    return (
        <form onSubmit={submit} className="grid gap-6">
            <p className="text-sm text-muted-foreground">
                The database and its user must already exist on that server.
                Omniscient tests the connection and creates its tables before it
                switches.
            </p>

            <div className="grid gap-2">
                <Label htmlFor="driver">Database server</Label>
                <Select value={form.data.driver} onValueChange={changeDriver}>
                    <SelectTrigger id="driver" className="w-full">
                        <SelectValue />
                    </SelectTrigger>
                    <SelectContent>
                        {drivers.map((driver) => (
                            <SelectItem key={driver} value={driver}>
                                {driverLabel(driver)}
                            </SelectItem>
                        ))}
                    </SelectContent>
                </Select>
                <InputError message={errors.driver} />
            </div>

            <div className="grid grid-cols-[1fr_6rem] gap-4">
                <div className="grid gap-2">
                    <Label htmlFor="host">Host</Label>
                    <Input
                        id="host"
                        value={form.data.host}
                        onChange={(event) =>
                            form.setData('host', event.target.value)
                        }
                        required
                        autoComplete="off"
                        spellCheck={false}
                        placeholder="192.168.1.10"
                    />
                </div>
                <div className="grid gap-2">
                    <Label htmlFor="port">Port</Label>
                    <Input
                        id="port"
                        type="number"
                        min={1}
                        max={65535}
                        value={form.data.port}
                        onChange={(event) => {
                            setPortEdited(true);
                            form.setData('port', event.target.value);
                        }}
                        required
                    />
                </div>
                <InputError message={errors.host} className="col-span-2" />
                <InputError message={errors.port} className="col-span-2" />
            </div>

            <div className="grid gap-2">
                <Label htmlFor="database">Database name</Label>
                <Input
                    id="database"
                    value={form.data.database}
                    onChange={(event) =>
                        form.setData('database', event.target.value)
                    }
                    required
                    autoComplete="off"
                    spellCheck={false}
                    placeholder="omniscient"
                />
                <InputError message={errors.database} />
            </div>

            <div className="grid gap-2">
                <Label htmlFor="username">Username</Label>
                <Input
                    id="username"
                    value={form.data.username}
                    onChange={(event) =>
                        form.setData('username', event.target.value)
                    }
                    required
                    autoComplete="off"
                    spellCheck={false}
                />
                <InputError message={errors.username} />
            </div>

            <div className="grid gap-2">
                <Label htmlFor="password">Password</Label>
                <PasswordInput
                    id="password"
                    value={form.data.password}
                    onChange={(event) =>
                        form.setData('password', event.target.value)
                    }
                    autoComplete="off"
                />
                <InputError message={errors.password} />
            </div>

            {errors.connection && (
                <AlertError
                    title="Connection failed"
                    errors={[errors.connection]}
                />
            )}

            {connectionOk && !form.hasErrors && (
                <Alert className="text-green-700 dark:text-green-400">
                    <CircleCheck />
                    <AlertTitle>Connection works</AlertTitle>
                    <AlertDescription>
                        Save and continue to switch to this database.
                    </AlertDescription>
                </Alert>
            )}

            <div className="flex flex-wrap items-center gap-3">
                <Button
                    type="submit"
                    value="test"
                    variant="outline"
                    disabled={form.processing}
                >
                    {form.processing && action === 'test' && <Spinner />}
                    Test connection
                </Button>
                <Button type="submit" value="save" disabled={form.processing}>
                    {form.processing && action === 'save' && <Spinner />}
                    Save and continue
                </Button>
            </div>
        </form>
    );
}

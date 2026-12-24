import { Head, Link } from '@inertiajs/react';
import { ChevronDown, Info } from 'lucide-react';
import { useState } from 'react';
import { driverLabel } from '@/components/setup/database-drivers';
import type { DatabaseDriver } from '@/components/setup/database-drivers';
import DatabaseSwitchForm from '@/components/setup/database-switch-form';
import { Alert, AlertDescription, AlertTitle } from '@/components/ui/alert';
import { Button } from '@/components/ui/button';
import {
    Collapsible,
    CollapsibleContent,
    CollapsibleTrigger,
} from '@/components/ui/collapsible';
import SetupLayout from '@/layouts/setup-layout';
import type { SetupLayoutOptions } from '@/layouts/setup-layout';
import { admin } from '@/routes/setup';

type CurrentConnection = {
    driver: string;
    host: string | null;
    port: string | null;
    database: string | null;
    username: string | null;
    managedByEnvironment: boolean;
};

type Props = {
    current: CurrentConnection;
    drivers: DatabaseDriver[];
    status?: 'connection-ok' | null;
};

function connectionLocation(current: CurrentConnection): string {
    if (current.driver === 'sqlite') {
        return current.database ?? '';
    }

    const port = current.port ? `:${current.port}` : '';

    return `${current.host ?? ''}${port}/${current.database ?? ''}`;
}

export default function SetupDatabase({ current, drivers, status }: Props) {
    const connectionOk = status === 'connection-ok';
    const [switching, setSwitching] = useState(connectionOk);

    return (
        <>
            <Head title="Database" />

            <div className="grid gap-6">
                <div className="grid gap-1 rounded-lg border p-4">
                    <p className="text-sm text-muted-foreground">
                        Current database
                    </p>
                    <p className="font-medium">{driverLabel(current.driver)}</p>
                    <p className="font-mono text-sm break-all text-muted-foreground">
                        {connectionLocation(current)}
                    </p>
                </div>

                {current.driver === 'sqlite' && (
                    <p className="text-sm text-muted-foreground">
                        SQLite needs nothing else. On Unraid, keep{' '}
                        <code className="font-mono">/config</code> on a cache
                        pool.
                    </p>
                )}

                {current.managedByEnvironment ? (
                    <>
                        <Alert>
                            <Info />
                            <AlertTitle>Set by the container</AlertTitle>
                            <AlertDescription>
                                This connection is set by your container
                                settings. Change it there to use another
                                database.
                            </AlertDescription>
                        </Alert>
                        <div>
                            <Button asChild>
                                <Link href={admin()}>Continue</Link>
                            </Button>
                        </div>
                    </>
                ) : (
                    <>
                        <div>
                            <Button asChild>
                                <Link href={admin()}>
                                    Continue with this database
                                </Link>
                            </Button>
                        </div>

                        <Collapsible
                            open={switching}
                            onOpenChange={setSwitching}
                            className="grid gap-6 border-t pt-6"
                        >
                            <CollapsibleTrigger asChild>
                                <Button
                                    variant="outline"
                                    className="w-fit [&[data-state=open]>svg]:rotate-180"
                                >
                                    Use another database server
                                    <ChevronDown className="transition-transform" />
                                </Button>
                            </CollapsibleTrigger>
                            <CollapsibleContent forceMount>
                                <DatabaseSwitchForm
                                    drivers={drivers}
                                    connectionOk={connectionOk}
                                />
                            </CollapsibleContent>
                        </Collapsible>
                    </>
                )}
            </div>
        </>
    );
}

SetupDatabase.layout = [
    SetupLayout,
    {
        step: 'database',
        title: 'Choose a database',
        description:
            'Omniscient works with the built-in SQLite database, or with your own MariaDB, MySQL or PostgreSQL server.',
    } satisfies SetupLayoutOptions,
];

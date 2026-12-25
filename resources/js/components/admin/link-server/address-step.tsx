import { Deferred, Form, router } from '@inertiajs/react';
import { Check, RefreshCw, X } from 'lucide-react';
import LinkServerController from '@/actions/App/Http/Controllers/Admin/LinkServerController';
import RadioOption from '@/components/admin/link-server/radio-option';
import InputError from '@/components/input-error';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Skeleton } from '@/components/ui/skeleton';
import { Spinner } from '@/components/ui/spinner';
import type { ServerConnection } from '@/types';

const kindLabels: Record<ServerConnection['kind'], string> = {
    local: 'Local',
    remote: 'Remote',
};

/**
 * Pick the address Omniscient uses. The backend tests every address from its own container (deferred prop).
 */
export default function AddressStep({
    connections,
}: {
    connections: ServerConnection[] | undefined;
}) {
    return (
        <div className="flex flex-col gap-6">
            <p className="text-sm text-muted-foreground">
                Omniscient connects from its own container, so a local address
                is usually fastest.
            </p>

            <Deferred data="connections" fallback={<ConnectionsSkeleton />}>
                {({ reloading }) => (
                    <AddressForm
                        // A new test result resets the preselected address.
                        key={(connections ?? [])
                            .map((connection) => [
                                connection.uri,
                                connection.reachable,
                            ])
                            .join('|')}
                        connections={connections ?? []}
                        isTesting={reloading}
                    />
                )}
            </Deferred>
        </div>
    );
}

function ConnectionsSkeleton() {
    return (
        <div className="grid gap-2" aria-live="polite">
            <p className="flex items-center gap-2 text-sm text-muted-foreground">
                <Spinner />
                Testing each address from the Omniscient server…
            </p>
            {[0, 1, 2].map((row) => (
                <Skeleton key={row} className="h-[3.25rem] rounded-lg" />
            ))}
        </div>
    );
}

function AddressForm({
    connections,
    isTesting,
}: {
    connections: ServerConnection[];
    isTesting: boolean;
}) {
    const reachable = connections.filter((connection) => connection.reachable);
    const preselected =
        reachable.find((connection) => connection.recommended) ?? reachable[0];

    const testAgain = () => {
        router.reload({ only: ['connections'] });
    };

    return (
        <Form
            {...LinkServerController.chooseAddress.form()}
            options={{ preserveScroll: true }}
            className="flex flex-col gap-6"
        >
            {({ processing, errors }) => (
                <>
                    <fieldset className="grid gap-2">
                        <legend className="sr-only">Address</legend>
                        {connections.map((connection) => (
                            <RadioOption
                                key={connection.uri}
                                name="uri"
                                value={connection.uri}
                                defaultChecked={
                                    connection.uri === preselected?.uri
                                }
                                disabled={!connection.reachable}
                                required
                            >
                                <span
                                    className="truncate font-mono text-sm"
                                    title={connection.uri}
                                >
                                    {connection.uri}
                                </span>
                                <span className="flex flex-wrap items-center gap-2 text-sm">
                                    <Badge variant="secondary">
                                        {kindLabels[connection.kind]}
                                    </Badge>
                                    <Badge variant="outline">
                                        {connection.protocol.toUpperCase()}
                                    </Badge>
                                    {connection.reachable ? (
                                        <span className="flex items-center gap-1 text-emerald-700 dark:text-emerald-400">
                                            <Check className="size-3.5" />
                                            {connection.latencyMs === null
                                                ? 'Reachable'
                                                : `${connection.latencyMs} ms`}
                                        </span>
                                    ) : (
                                        <span className="flex min-w-0 items-center gap-1 text-destructive">
                                            <X className="size-3.5 shrink-0" />
                                            {connection.error ?? 'No answer'}
                                        </span>
                                    )}
                                    {connection.recommended &&
                                        connection.reachable && (
                                            <span className="text-muted-foreground">
                                                Recommended
                                            </span>
                                        )}
                                </span>
                            </RadioOption>
                        ))}
                    </fieldset>
                    <InputError message={errors.uri} />

                    {reachable.length === 0 && (
                        <p className="text-sm text-muted-foreground">
                            {connections.length === 0
                                ? 'Plex did not report any address for this server.'
                                : 'None of the addresses answered. Check that the server is running and reachable from the Omniscient container.'}
                        </p>
                    )}

                    <div className="flex flex-wrap gap-2">
                        <Button
                            type="submit"
                            disabled={
                                processing ||
                                isTesting ||
                                reachable.length === 0
                            }
                        >
                            {processing && <Spinner />}
                            Continue
                        </Button>
                        <Button
                            type="button"
                            variant="outline"
                            disabled={isTesting}
                            onClick={testAgain}
                        >
                            {isTesting ? <Spinner /> : <RefreshCw />}
                            Test again
                        </Button>
                    </div>
                </>
            )}
        </Form>
    );
}

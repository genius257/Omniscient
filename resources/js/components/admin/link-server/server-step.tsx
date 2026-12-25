import { Form } from '@inertiajs/react';
import LinkServerController from '@/actions/App/Http/Controllers/Admin/LinkServerController';
import RadioOption from '@/components/admin/link-server/radio-option';
import { serverDetails } from '@/components/admin/servers/server-details';
import InputError from '@/components/input-error';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Spinner } from '@/components/ui/spinner';
import type { DiscoveredServer } from '@/types';

export default function ServerStep({
    servers,
}: {
    servers: DiscoveredServer[];
}) {
    if (servers.length === 0) {
        return (
            <p className="rounded-lg border border-dashed px-4 py-6 text-center text-sm text-muted-foreground">
                No Plex servers found on this account.
            </p>
        );
    }

    const preselected = servers.find((server) => server.online) ?? servers[0];

    return (
        <Form
            {...LinkServerController.chooseServer.form()}
            options={{ preserveScroll: true }}
            className="flex flex-col gap-6"
        >
            {({ processing, errors }) => (
                <>
                    <fieldset className="grid gap-2">
                        <legend className="sr-only">Server</legend>
                        {servers.map((server) => (
                            <RadioOption
                                key={server.identifier}
                                name="identifier"
                                value={server.identifier}
                                defaultChecked={
                                    server.identifier === preselected.identifier
                                }
                                required
                            >
                                <span className="flex flex-wrap items-center gap-2">
                                    <span className="font-medium">
                                        {server.name}
                                    </span>
                                    {!server.online && (
                                        <Badge variant="outline">Offline</Badge>
                                    )}
                                    {!server.owned && (
                                        <Badge variant="secondary">
                                            Shared with you
                                        </Badge>
                                    )}
                                    {server.linked && (
                                        <Badge variant="secondary">
                                            Already linked: updates it
                                        </Badge>
                                    )}
                                </span>
                                {serverDetails(server) !== '' && (
                                    <span className="text-sm text-muted-foreground">
                                        {serverDetails(server)}
                                    </span>
                                )}
                            </RadioOption>
                        ))}
                    </fieldset>
                    <InputError message={errors.identifier} />

                    <p className="text-sm text-muted-foreground">
                        For servers you own, Plex gives Omniscient your account
                        token. It is stored encrypted and only used to read the
                        server you pick.
                    </p>

                    <div>
                        <Button type="submit" disabled={processing}>
                            {processing && <Spinner />}
                            Continue
                        </Button>
                    </div>
                </>
            )}
        </Form>
    );
}

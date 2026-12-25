import { Head, usePage } from '@inertiajs/react';
import { CircleAlert } from 'lucide-react';
import AddressStep from '@/components/admin/link-server/address-step';
import LibrariesStep from '@/components/admin/link-server/libraries-step';
import LinkFlowActions from '@/components/admin/link-server/link-flow-actions';
import ServerStep from '@/components/admin/link-server/server-step';
import SignInStep from '@/components/admin/link-server/sign-in-step';
import Heading from '@/components/heading';
import Steps from '@/components/steps';
import type { Step } from '@/components/steps';
import { Alert, AlertDescription } from '@/components/ui/alert';
import AppLayout from '@/layouts/app-layout';
import { index as serversIndex, link } from '@/routes/admin/servers';
import type {
    ChosenServer,
    DiscoveredLibrary,
    DiscoveredServer,
    LinkStep,
    MinimumRole,
    Option,
    PlexSignIn,
    ServerConnection,
    UnsupportedLibrary,
} from '@/types';

type Props = {
    step: LinkStep;
    signIn: PlexSignIn;
    servers?: DiscoveredServer[];
    server?: ChosenServer;
    connections?: ServerConnection[];
    address?: string;
    libraries?: DiscoveredLibrary[];
    unsupportedLibraries?: UnsupportedLibrary[];
    minimumRoles: Option<MinimumRole>[];
};

const steps: Step<LinkStep>[] = [
    { key: 'sign-in', label: 'Sign in' },
    { key: 'server', label: 'Server' },
    { key: 'address', label: 'Address' },
    { key: 'libraries', label: 'Libraries' },
];

function stepHeading(
    step: LinkStep,
    serverName: string | undefined,
): { title: string; description: string } {
    switch (step) {
        case 'sign-in':
            return {
                title: 'Sign in with Plex',
                description:
                    'Omniscient finds the servers your Plex account can reach.',
            };
        case 'server':
            return {
                title: 'Choose a server',
                description: 'Pick the Plex server Omniscient reads from.',
            };
        case 'address':
            return {
                title: 'Choose an address',
                description: `Pick the address Omniscient uses to reach ${serverName ?? 'the server'}.`,
            };
        case 'libraries':
            return {
                title: 'Choose libraries',
                description:
                    'Pick the libraries Omniscient syncs and who can see each one.',
            };
    }
}

export default function LinkServer({
    step,
    signIn,
    servers,
    server,
    connections,
    address,
    libraries,
    unsupportedLibraries,
    minimumRoles,
}: Props) {
    const { errors } = usePage().props;
    const heading = stepHeading(step, server?.name);

    // A manual link (URL + token) goes straight to libraries; Plex reports no ownership for it.
    const skipped: LinkStep[] =
        step === 'libraries' && server?.owned === null
            ? ['server', 'address']
            : [];

    return (
        <>
            <Head title="Link server" />

            <div className="px-4 py-6">
                <Heading
                    title="Link a Plex server"
                    description="Omniscient only reads from the server. It never changes anything on it."
                />

                <div className="grid gap-8 lg:grid-cols-[12rem_minmax(0,1fr)] lg:gap-12">
                    <div className="hidden lg:block">
                        <Steps
                            steps={steps}
                            current={step}
                            skipped={skipped}
                            variant="list"
                        />
                    </div>

                    <div className="flex max-w-2xl min-w-0 flex-col gap-6">
                        <div className="lg:hidden">
                            <Steps
                                steps={steps}
                                current={step}
                                skipped={skipped}
                                variant="compact"
                            />
                        </div>

                        {errors.link && (
                            <Alert variant="destructive">
                                <CircleAlert />
                                <AlertDescription>
                                    {errors.link}
                                </AlertDescription>
                            </Alert>
                        )}

                        <header className="grid gap-1">
                            <h2 className="text-base font-medium">
                                {heading.title}
                            </h2>
                            <p className="text-sm text-muted-foreground">
                                {heading.description}
                            </p>
                        </header>

                        {step === 'sign-in' && <SignInStep signIn={signIn} />}
                        {step === 'server' && (
                            <ServerStep servers={servers ?? []} />
                        )}
                        {step === 'address' && (
                            <AddressStep connections={connections} />
                        )}
                        {step === 'libraries' && (
                            <LibrariesStep
                                server={server}
                                address={address}
                                libraries={libraries ?? []}
                                unsupportedLibraries={
                                    unsupportedLibraries ?? []
                                }
                                minimumRoles={minimumRoles}
                            />
                        )}

                        <LinkFlowActions />
                    </div>
                </div>
            </div>
        </>
    );
}

LinkServer.layout = [
    AppLayout,
    {
        breadcrumbs: [
            { title: 'Admin', href: serversIndex() },
            { title: 'Servers', href: serversIndex() },
            { title: 'Link server', href: link() },
        ],
    },
];

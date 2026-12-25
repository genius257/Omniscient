import { Form, usePage, usePoll } from '@inertiajs/react';
import { ChevronDown, ExternalLink, LogIn } from 'lucide-react';
import { useEffect, useState } from 'react';
import LinkServerController from '@/actions/App/Http/Controllers/Admin/LinkServerController';
import InputError from '@/components/input-error';
import PasswordInput from '@/components/password-input';
import { Button } from '@/components/ui/button';
import {
    Collapsible,
    CollapsibleContent,
    CollapsibleTrigger,
} from '@/components/ui/collapsible';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import type { PlexSignIn } from '@/types';

/** Stop polling for the plex.tv sign-in after this long. */
const waitLimitMs = 30 * 60 * 1000;

/**
 * Sign in on plex.tv in a popup (or enter a URL and token by hand).
 * The popup's own state is never read (plex.tv sets Cross-Origin-Opener-Policy); this page polls instead
 * until the backend moves the flow to the next step.
 */
export default function SignInStep({ signIn }: { signIn: PlexSignIn }) {
    const { errors } = usePage().props;
    const signInUrl = LinkServerController.signIn.url();

    const [isWaiting, setWaiting] = useState(signIn.waiting);
    const [wasPinPending, setWasPinPending] = useState(signIn.waiting);
    const [isPopupBlocked, setPopupBlocked] = useState(false);
    const [hasTimedOut, setTimedOut] = useState(false);
    const [attempt, setAttempt] = useState(0);
    const [isManualOpen, setManualOpen] = useState(
        errors.url !== undefined || errors.token !== undefined,
    );

    // A pending PIN that disappears without the step changing has expired or failed: stop waiting.
    if (signIn.waiting && !wasPinPending) {
        setWasPinPending(true);
    } else if (!signIn.waiting && wasPinPending) {
        setWasPinPending(false);
        setWaiting(false);
    }

    // Each sign-in attempt waits at most 30 minutes.
    useEffect(() => {
        if (!isWaiting) {
            return;
        }

        const timer = window.setTimeout(() => {
            setWaiting(false);
            setTimedOut(true);
        }, waitLimitMs);

        return () => window.clearTimeout(timer);
    }, [isWaiting, attempt]);

    const openPlex = () => {
        const popup = window.open(
            signInUrl,
            'omniscient-plex',
            'width=600,height=700',
        );

        setPopupBlocked(popup === null);
        setTimedOut(false);
        setWaiting(true);
        setAttempt((current) => current + 1);
    };

    return (
        <div className="flex flex-col gap-6">
            <p className="text-sm text-muted-foreground">
                You sign in on plex.tv. Omniscient only uses the sign-in to find
                your servers and never sees your Plex password.
            </p>

            {isWaiting ? (
                <WaitingForPlex
                    key={attempt}
                    signInUrl={signInUrl}
                    isPopupBlocked={isPopupBlocked}
                    onOpenAgain={openPlex}
                />
            ) : (
                <div className="flex flex-col gap-2">
                    <div>
                        <Button type="button" onClick={openPlex}>
                            <LogIn />
                            Sign in with Plex
                        </Button>
                    </div>
                    {hasTimedOut && (
                        <p className="text-sm text-muted-foreground">
                            Stopped waiting for plex.tv after 30 minutes. Sign
                            in again to continue.
                        </p>
                    )}
                </div>
            )}

            <Collapsible
                open={isManualOpen}
                onOpenChange={setManualOpen}
                className="grid gap-6 border-t pt-6"
            >
                <CollapsibleTrigger asChild>
                    <Button
                        variant="outline"
                        className="w-fit [&[data-state=open]>svg]:rotate-180"
                    >
                        Enter a URL and token instead
                        <ChevronDown className="transition-transform" />
                    </Button>
                </CollapsibleTrigger>
                <CollapsibleContent>
                    <ManualLinkForm />
                </CollapsibleContent>
            </Collapsible>
        </div>
    );
}

function WaitingForPlex({
    signInUrl,
    isPopupBlocked,
    onOpenAgain,
}: {
    signInUrl: string;
    isPopupBlocked: boolean;
    onOpenAgain: () => void;
}) {
    // A full reload every 2 seconds while mounted; the popup is another window, so keep polling at full speed.
    usePoll(2000, {}, { keepAlive: true });

    return (
        <div className="grid gap-3 rounded-lg border p-4" aria-live="polite">
            <p className="flex items-center gap-2 font-medium">
                <Spinner />
                Waiting for plex.tv…
            </p>
            <p className="text-sm text-muted-foreground">
                Finish signing in in the plex.tv window. This page moves on by
                itself.
            </p>
            {isPopupBlocked && (
                <p className="text-sm">
                    Your browser blocked the popup.{' '}
                    <a
                        href={signInUrl}
                        target="_blank"
                        rel="noopener"
                        className="font-medium underline underline-offset-4"
                    >
                        Open plex.tv
                    </a>
                </p>
            )}
            <div>
                <Button
                    type="button"
                    variant="outline"
                    size="sm"
                    onClick={onOpenAgain}
                >
                    <ExternalLink />
                    Open plex.tv again
                </Button>
            </div>
        </div>
    );
}

function ManualLinkForm() {
    return (
        <Form
            {...LinkServerController.manual.form()}
            options={{ preserveScroll: true }}
            className="grid gap-6"
        >
            {({ processing, errors }) => (
                <>
                    <div className="grid gap-2">
                        <Label htmlFor="manual-url">Server URL</Label>
                        <Input
                            id="manual-url"
                            name="url"
                            inputMode="url"
                            required
                            autoComplete="off"
                            spellCheck={false}
                            placeholder="http://192.168.1.10:32400"
                        />
                        <InputError message={errors.url} />
                    </div>

                    <div className="grid gap-2">
                        <Label htmlFor="manual-token">Plex token</Label>
                        <PasswordInput
                            id="manual-token"
                            name="token"
                            required
                            autoComplete="off"
                            spellCheck={false}
                            aria-describedby="manual-token-help"
                        />
                        <p
                            id="manual-token-help"
                            className="text-sm text-muted-foreground"
                        >
                            Use a token from your Plex account, not the
                            PlexOnlineToken from the server's Preferences.xml.
                        </p>
                        <InputError message={errors.token} />
                    </div>

                    <div>
                        <Button type="submit" disabled={processing}>
                            {processing && <Spinner />}
                            Connect
                        </Button>
                    </div>
                </>
            )}
        </Form>
    );
}

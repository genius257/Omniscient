import { Head } from '@inertiajs/react';
import { CircleCheck } from 'lucide-react';
import type { ReactNode } from 'react';
import { useEffect } from 'react';

/**
 * Where plex.tv sends the sign-in popup back to. The opener page notices the sign-in by polling,
 * so this page only tries to close its own window.
 */
export default function LinkServerSignedIn() {
    useEffect(() => {
        window.close();
    }, []);

    return (
        <>
            <Head title="Signed in with Plex" />

            <main className="flex min-h-dvh flex-col items-center justify-center gap-3 p-6 text-center">
                <CircleCheck className="size-10 text-emerald-600 dark:text-emerald-400" />
                <h1 className="text-lg font-medium">Signed in with Plex.</h1>
                <p className="text-sm text-muted-foreground">
                    You can close this window and return to Omniscient.
                </p>
            </main>
        </>
    );
}

/**
 * No app shell: the page is shown in the plex.tv popup.
 */
LinkServerSignedIn.layout = (page: ReactNode) => <>{page}</>;

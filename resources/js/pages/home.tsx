import { Head, Link, usePage } from '@inertiajs/react';
import { Library } from 'lucide-react';
import { Button } from '@/components/ui/button';
import { home } from '@/routes';
import { index as adminServers } from '@/routes/admin/servers';

export default function Home() {
    const { auth } = usePage().props;

    return (
        <>
            <Head title="Home" />

            <h1 className="sr-only">Home</h1>

            <div className="flex flex-1 flex-col items-center justify-center gap-4 p-4 text-center">
                <Library className="size-10 text-muted-foreground" />
                <p className="text-muted-foreground">
                    Your libraries will appear here once a server is linked.
                </p>
                {auth.isAdmin && (
                    <Button asChild variant="outline">
                        <Link href={adminServers()}>Link a Plex server</Link>
                    </Button>
                )}
            </div>
        </>
    );
}

Home.layout = {
    breadcrumbs: [
        {
            title: 'Home',
            href: home(),
        },
    ],
};

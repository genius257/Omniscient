import { Link, router } from '@inertiajs/react';
import { Ellipsis, Pencil, RefreshCw, Unlink } from 'lucide-react';
import { useState } from 'react';
import ServerController from '@/actions/App/Http/Controllers/Admin/ServerController';
import UnlinkServerDialog from '@/components/admin/servers/unlink-server-dialog';
import { Button } from '@/components/ui/button';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuItem,
    DropdownMenuSeparator,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import { Spinner } from '@/components/ui/spinner';
import { link } from '@/routes/admin/servers';
import type { LinkedServer } from '@/types';

/**
 * The `⋯` menu on a server card. The unlink dialog lives outside the menu so it stays open after the menu closes.
 */
export default function ServerActions({ server }: { server: LinkedServer }) {
    const [isRefreshing, setRefreshing] = useState(false);
    const [isUnlinkOpen, setUnlinkOpen] = useState(false);

    const refreshLibraries = () => {
        router.post(
            ServerController.refreshLibraries.url(server.id),
            {},
            {
                preserveScroll: true,
                onStart: () => setRefreshing(true),
                onFinish: () => setRefreshing(false),
            },
        );
    };

    return (
        <>
            <DropdownMenu modal={false}>
                <DropdownMenuTrigger asChild>
                    <Button variant="ghost" size="icon" className="shrink-0">
                        {isRefreshing ? <Spinner /> : <Ellipsis />}
                        <span className="sr-only">
                            Actions for {server.name}
                        </span>
                    </Button>
                </DropdownMenuTrigger>
                <DropdownMenuContent align="end">
                    <DropdownMenuItem
                        disabled={isRefreshing}
                        onSelect={refreshLibraries}
                    >
                        <RefreshCw />
                        Refresh libraries
                    </DropdownMenuItem>
                    <DropdownMenuItem asChild>
                        <Link href={link()}>
                            <Pencil />
                            Change address
                        </Link>
                    </DropdownMenuItem>
                    <DropdownMenuSeparator />
                    <DropdownMenuItem
                        variant="destructive"
                        onSelect={() => setUnlinkOpen(true)}
                    >
                        <Unlink />
                        Unlink
                    </DropdownMenuItem>
                </DropdownMenuContent>
            </DropdownMenu>

            <UnlinkServerDialog
                server={server}
                open={isUnlinkOpen}
                onOpenChange={setUnlinkOpen}
            />
        </>
    );
}

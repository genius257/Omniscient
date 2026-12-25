import { Link, usePage } from '@inertiajs/react';
import { Bug, FolderGit2, House, LogIn, ShieldCheck } from 'lucide-react';
import AppLogo from '@/components/app-logo';
import { NavFooter } from '@/components/nav-footer';
import { NavMain } from '@/components/nav-main';
import { NavUser } from '@/components/nav-user';
import {
    Sidebar,
    SidebarContent,
    SidebarFooter,
    SidebarHeader,
    SidebarMenu,
    SidebarMenuButton,
    SidebarMenuItem,
} from '@/components/ui/sidebar';
import { useCurrentUrl } from '@/hooks/use-current-url';
import { home, login } from '@/routes';
import { index as adminIndex } from '@/routes/admin';
import { index as adminServers } from '@/routes/admin/servers';
import type { NavItem } from '@/types';

export function AppSidebar() {
    const { auth, app } = usePage().props;
    const { isCurrentOrParentUrl } = useCurrentUrl();

    const mainNavItems: NavItem[] = [
        {
            title: 'Home',
            href: home(),
            icon: House,
        },
    ];

    if (auth.isAdmin) {
        mainNavItems.push({
            title: 'Admin',
            href: adminServers(),
            icon: ShieldCheck,
            isActive: isCurrentOrParentUrl(adminIndex()),
        });
    }

    const footerNavItems: NavItem[] = [
        {
            title: 'Report a bug',
            href: app.bugReportUrl,
            icon: Bug,
        },
        {
            title: 'Source on GitHub',
            href: app.repositoryUrl,
            icon: FolderGit2,
        },
    ];

    return (
        <Sidebar collapsible="icon" variant="inset">
            <SidebarHeader>
                <SidebarMenu>
                    <SidebarMenuItem>
                        <SidebarMenuButton size="lg" asChild>
                            <Link href={home()} prefetch>
                                <AppLogo />
                            </Link>
                        </SidebarMenuButton>
                    </SidebarMenuItem>
                </SidebarMenu>
            </SidebarHeader>

            <SidebarContent>
                <NavMain items={mainNavItems} />
            </SidebarContent>

            <SidebarFooter>
                {auth.user ? (
                    <>
                        <NavFooter items={footerNavItems} className="mt-auto" />
                        <NavUser />
                    </>
                ) : (
                    <SidebarMenu>
                        <SidebarMenuItem>
                            <SidebarMenuButton
                                asChild
                                tooltip={{ children: 'Log in' }}
                            >
                                <Link href={login()}>
                                    <LogIn />
                                    <span>Log in</span>
                                </Link>
                            </SidebarMenuButton>
                        </SidebarMenuItem>
                    </SidebarMenu>
                )}
            </SidebarFooter>
        </Sidebar>
    );
}

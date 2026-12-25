import { Link, usePage } from '@inertiajs/react';
import {
    Bug,
    Film,
    FolderGit2,
    House,
    LogIn,
    Music,
    ShieldCheck,
    Tv,
} from 'lucide-react';
import type { LucideIcon } from 'lucide-react';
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
import { show as libraryShow } from '@/routes/libraries';
import type { LibraryType, NavItem } from '@/types';

const libraryIcon: Record<LibraryType, LucideIcon> = {
    movie: Film,
    show: Tv,
    music: Music,
};

export function AppSidebar() {
    const { auth, app, navLibraries } = usePage().props;
    const { isCurrentUrl, isCurrentOrParentUrl } = useCurrentUrl();

    const mainNavItems: NavItem[] = [
        {
            title: 'Home',
            href: home(),
            icon: House,
        },
    ];

    // A library entry stays active on every tab of that library (`/libraries/3`, `/libraries/3/episodes`).
    const libraryNavItems: NavItem[] = navLibraries.map((library) => {
        const libraryUrl = libraryShow.url({ library: library.id });

        return {
            title: library.title,
            href: library.href,
            icon: libraryIcon[library.type],
            isActive:
                isCurrentUrl(libraryUrl) ||
                isCurrentOrParentUrl(`${libraryUrl}/`),
        };
    });

    const manageNavItems: NavItem[] = auth.isAdmin
        ? [
              {
                  title: 'Admin',
                  href: adminServers(),
                  icon: ShieldCheck,
                  isActive: isCurrentOrParentUrl(adminIndex()),
              },
          ]
        : [];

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
                {libraryNavItems.length > 0 && (
                    <NavMain label="Libraries" items={libraryNavItems} />
                )}
                {manageNavItems.length > 0 && (
                    <NavMain label="Manage" items={manageNavItems} />
                )}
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

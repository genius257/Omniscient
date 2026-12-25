import type { AppInfo, NavLibrary } from '@/types/app';
import type { SharedAuth } from '@/types/auth';

declare module 'react' {
    interface InputHTMLAttributes<T> {
        passwordrules?: string;
    }
}

declare module '@inertiajs/core' {
    export interface InertiaConfig {
        sharedPageProps: {
            name: string;
            auth: SharedAuth;
            app: AppInfo;
            sidebarOpen: boolean;
            /** The viewer's visible libraries by title, for the sidebar. */
            navLibraries: NavLibrary[];
            [key: string]: unknown;
        };
    }
}

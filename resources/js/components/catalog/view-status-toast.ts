import type { Page } from '@inertiajs/core';
import { toast } from 'sonner';

/**
 * Messages for the `status` values the saved-view endpoints flash.
 */
const statusMessages: Record<string, string> = {
    'view-saved': 'View saved.',
    'view-updated': 'View updated.',
    'view-deleted': 'View deleted.',
};

/**
 * Shows the toast for a saved-view request's flashed `status` (Inertia flash data, or a `status` prop).
 */
export function showViewStatusToast(page: Page): void {
    const status = page.flash?.status ?? page.props.status;

    if (typeof status === 'string' && status in statusMessages) {
        toast.success(statusMessages[status]);
    }
}

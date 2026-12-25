import { useEffect, useRef } from 'react';

/**
 * True on macOS, iOS and iPadOS, where the search shortcut is shown as ⌘ K instead of Ctrl K.
 */
export const isApplePlatform =
    typeof navigator !== 'undefined' &&
    /Mac|iPhone|iPad|iPod/i.test(navigator.userAgent);

/**
 * Another dialog (a confirmation, the phone sidebar sheet, ...) is open; the shortcut must not open the
 * palette on top of it.
 */
function isOtherDialogOpen(): boolean {
    return (
        document.querySelector('[role="dialog"], [role="alertdialog"]') !== null
    );
}

/**
 * Opens the search palette on Ctrl+K / Cmd+K from anywhere on the page, keeping the browser's own shortcut
 * from firing. While the palette is open the shortcut does nothing; while another dialog is open it is left
 * alone.
 */
export function useSearchShortcut(isOpen: boolean, onOpen: () => void): void {
    const latest = useRef({ isOpen, onOpen });

    useEffect(() => {
        latest.current = { isOpen, onOpen };
    });

    useEffect(() => {
        const handleKeyDown = (event: KeyboardEvent) => {
            // Compare without calling a method on `key`: browsers fire key events without one on autofill.
            if (
                (event.key !== 'k' && event.key !== 'K') ||
                !(event.metaKey || event.ctrlKey) ||
                event.altKey ||
                event.shiftKey
            ) {
                return;
            }

            if (latest.current.isOpen) {
                event.preventDefault();

                return;
            }

            if (isOtherDialogOpen()) {
                return;
            }

            event.preventDefault();
            latest.current.onOpen();
        };

        window.addEventListener('keydown', handleKeyDown);

        return () => window.removeEventListener('keydown', handleKeyDown);
    }, []);
}

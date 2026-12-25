import { useLayoutEffect, useRef } from 'react';
import type { RefObject } from 'react';

/**
 * Sizes an element to the viewport height left below whatever sits above it (the top bar) and the space its
 * parent keeps below it, so its own panes scroll instead of the page and nothing hides below the fold.
 */
export function useViewportFill<T extends HTMLElement>(): RefObject<T | null> {
    const ref = useRef<T>(null);

    useLayoutEffect(() => {
        const element = ref.current;

        if (element === null) {
            return;
        }

        const update = () => {
            const top = element.getBoundingClientRect().top + window.scrollY;
            const parent = element.parentElement;
            let below = 0;

            if (parent !== null) {
                const style = window.getComputedStyle(parent);
                below =
                    parseFloat(style.marginBottom) +
                    parseFloat(style.paddingBottom) +
                    parseFloat(style.borderBottomWidth);
            }

            const used = Math.max(0, Math.round(top + (below || 0)));
            element.style.height = `calc(100dvh - ${used}px)`;
        };

        update();

        // The top bar changes height when the sidebar collapses; the window when it resizes.
        const observer = new ResizeObserver(update);

        if (element.previousElementSibling !== null) {
            observer.observe(element.previousElementSibling);
        }

        window.addEventListener('resize', update);

        return () => {
            observer.disconnect();
            window.removeEventListener('resize', update);
        };
    }, []);

    return ref;
}

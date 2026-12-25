import { useEffect, useId, useRef, useState } from 'react';
import { cn } from '@/lib/utils';

type Props = {
    summary: string;
};

/**
 * The summary, clamped to six lines with a "More" / "Less" toggle when it is longer.
 */
export function ItemOverview({ summary }: Props) {
    const textId = useId();
    const textRef = useRef<HTMLParagraphElement>(null);
    const [isExpanded, setIsExpanded] = useState(false);
    const [isOverflowing, setIsOverflowing] = useState(false);

    // Measure only while clamped; the observer also fires once right after `observe()`.
    useEffect(() => {
        const text = textRef.current;

        if (text === null || isExpanded) {
            return;
        }

        const observer = new ResizeObserver(() =>
            setIsOverflowing(text.scrollHeight > text.clientHeight + 1),
        );
        observer.observe(text);

        return () => observer.disconnect();
    }, [summary, isExpanded]);

    return (
        <div className="max-w-[72ch]">
            <p
                id={textId}
                ref={textRef}
                className={cn(
                    'whitespace-pre-line text-foreground/90',
                    !isExpanded && 'line-clamp-6',
                )}
            >
                {summary}
            </p>
            {(isOverflowing || isExpanded) && (
                <button
                    type="button"
                    aria-expanded={isExpanded}
                    aria-controls={textId}
                    onClick={() => setIsExpanded(!isExpanded)}
                    className="mt-1 rounded-sm text-sm font-medium text-muted-foreground hover:text-foreground focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none"
                >
                    {isExpanded ? 'Less' : 'More'}
                </button>
            )}
        </div>
    );
}

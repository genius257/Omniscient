import { useEffect, useState } from 'react';

const relativeFormat = new Intl.RelativeTimeFormat('en', { numeric: 'auto' });

const absoluteFormat = new Intl.DateTimeFormat(undefined, {
    dateStyle: 'medium',
    timeStyle: 'short',
});

const units: [Intl.RelativeTimeFormatUnit, number][] = [
    ['year', 365 * 24 * 60 * 60],
    ['month', 30 * 24 * 60 * 60],
    ['week', 7 * 24 * 60 * 60],
    ['day', 24 * 60 * 60],
    ['hour', 60 * 60],
    ['minute', 60],
];

/**
 * "just now", "5 minutes ago", "yesterday", ... for an ISO 8601 time.
 */
export function formatRelativeTime(value: string, now: number): string {
    const seconds = (new Date(value).getTime() - now) / 1000;

    for (const [unit, unitSeconds] of units) {
        if (Math.abs(seconds) >= unitSeconds) {
            return relativeFormat.format(
                Math.round(seconds / unitSeconds),
                unit,
            );
        }
    }

    return 'just now';
}

/**
 * The current time, refreshed every 30 seconds so relative times stay current while the page is open.
 */
function useNow(): number {
    const [now, setNow] = useState(Date.now);

    useEffect(() => {
        const timer = window.setInterval(() => setNow(Date.now()), 30_000);

        return () => window.clearInterval(timer);
    }, []);

    return now;
}

/**
 * A relative time ("5 minutes ago") with the absolute date and time on hover.
 */
export default function RelativeTime({
    value,
    className,
}: {
    value: string;
    className?: string;
}) {
    const now = useNow();

    return (
        <time
            dateTime={value}
            title={absoluteFormat.format(new Date(value))}
            className={className}
        >
            {formatRelativeTime(value, now)}
        </time>
    );
}

import { Download } from 'lucide-react';
import { Button } from '@/components/ui/button';

export type DiagnosticsPreview = {
    document: Record<string, unknown>;
    /** The pretty-printed document: shown, measured and downloaded as-is. */
    json: string;
};

const sizeFormat = new Intl.NumberFormat(undefined, {
    maximumFractionDigits: 1,
});

/**
 * `omniscient-diagnostics-YYYYMMDD-HHmm.json` in local time.
 */
function exportFileName(date: Date): string {
    const pad = (value: number) => String(value).padStart(2, '0');

    return `omniscient-diagnostics-${date.getFullYear()}${pad(date.getMonth() + 1)}${pad(date.getDate())}-${pad(date.getHours())}${pad(date.getMinutes())}.json`;
}

/**
 * A count from the document's `summary`, which may hold a number or a list.
 */
function summaryCount(
    document: Record<string, unknown>,
    key: string,
): number | null {
    const summary = document.summary;

    if (typeof summary !== 'object' || summary === null) {
        return null;
    }

    const value = (summary as Record<string, unknown>)[key];

    if (typeof value === 'number') {
        return value;
    }

    return Array.isArray(value) ? value.length : null;
}

function plural(count: number, singular: string, pluralForm: string): string {
    return `${count} ${count === 1 ? singular : pluralForm}`;
}

export default function ExportPreview({
    preview,
}: {
    preview: DiagnosticsPreview;
}) {
    const libraryCount = summaryCount(preview.document, 'libraries');
    const itemCount = summaryCount(preview.document, 'items');
    const sizeInKb = new Blob([preview.json]).size / 1024;

    const facts = [
        libraryCount !== null && plural(libraryCount, 'library', 'libraries'),
        itemCount !== null && plural(itemCount, 'item', 'items'),
        `${sizeFormat.format(sizeInKb)} KB`,
    ].filter(Boolean);

    const download = () => {
        const url = URL.createObjectURL(
            new Blob([preview.json], { type: 'application/json' }),
        );
        const anchor = document.createElement('a');

        anchor.href = url;
        anchor.download = exportFileName(new Date());
        document.body.append(anchor);
        anchor.click();
        anchor.remove();
        window.setTimeout(() => URL.revokeObjectURL(url), 1000);
    };

    return (
        <section className="grid gap-3" aria-label="Export preview">
            <div className="flex flex-wrap items-center justify-between gap-2">
                <p className="text-sm text-muted-foreground">
                    {facts.join(' · ')}
                </p>
                <Button type="button" onClick={download}>
                    <Download />
                    Download
                </Button>
            </div>
            <pre className="max-h-[32rem] overflow-auto rounded-lg border bg-muted/50 p-4 font-mono text-xs">
                {preview.json}
            </pre>
        </section>
    );
}

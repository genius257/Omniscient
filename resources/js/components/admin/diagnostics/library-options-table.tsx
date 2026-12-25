import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { cn } from '@/lib/utils';
import type { DiagnosticsItemLimit, DiagnosticsLibrary } from '@/types';

export type LibraryExportOptions = {
    included: boolean;
    /** Kept as typed so the field can be cleared while editing. */
    itemLimit: string;
    anonymize: boolean;
};

type Props = {
    libraries: DiagnosticsLibrary[];
    options: Record<number, LibraryExportOptions>;
    itemLimit: DiagnosticsItemLimit;
    onChange: (
        libraryId: number,
        changes: Partial<LibraryExportOptions>,
    ) => void;
};

export default function LibraryOptionsTable({
    libraries,
    options,
    itemLimit,
    onChange,
}: Props) {
    if (libraries.length === 0) {
        return (
            <p className="rounded-lg border border-dashed px-4 py-6 text-center text-sm text-muted-foreground">
                This server has no synced libraries.
            </p>
        );
    }

    return (
        <div className="overflow-x-auto rounded-lg border">
            <table className="w-full text-sm">
                <thead className="border-b bg-muted/50 text-left text-muted-foreground">
                    <tr>
                        <th className="w-0 px-4 py-2 font-medium">Include</th>
                        <th className="px-4 py-2 font-medium">Library</th>
                        <th className="w-0 px-4 py-2 font-medium">Items</th>
                        <th className="w-0 px-4 py-2 font-medium">Anonymize</th>
                    </tr>
                </thead>
                <tbody className="divide-y">
                    {libraries.map((library) => {
                        const libraryOptions = options[library.id];
                        const includeId = `diagnostics-include-${library.id}`;

                        return (
                            <tr
                                key={library.id}
                                className={cn(
                                    !libraryOptions.included &&
                                        'text-muted-foreground',
                                )}
                            >
                                <td className="px-4 py-2">
                                    <Checkbox
                                        id={includeId}
                                        checked={libraryOptions.included}
                                        onCheckedChange={(checked) =>
                                            onChange(library.id, {
                                                included: checked === true,
                                            })
                                        }
                                    />
                                </td>
                                <td className="px-4 py-2">
                                    <div className="grid gap-1">
                                        <Label htmlFor={includeId}>
                                            {library.title}
                                        </Label>
                                        <span className="text-xs text-muted-foreground">
                                            {library.typeLabel}
                                        </span>
                                    </div>
                                </td>
                                <td className="px-4 py-2">
                                    <Input
                                        type="number"
                                        min={1}
                                        max={itemLimit.max}
                                        value={libraryOptions.itemLimit}
                                        disabled={!libraryOptions.included}
                                        onChange={(event) =>
                                            onChange(library.id, {
                                                itemLimit: event.target.value,
                                            })
                                        }
                                        aria-label={`Items from ${library.title}`}
                                        className="h-8 w-20"
                                    />
                                </td>
                                <td className="px-4 py-2">
                                    <Checkbox
                                        checked={libraryOptions.anonymize}
                                        onCheckedChange={(checked) =>
                                            onChange(library.id, {
                                                anonymize: checked === true,
                                            })
                                        }
                                        aria-label={`Anonymize ${library.title}`}
                                    />
                                </td>
                            </tr>
                        );
                    })}
                </tbody>
            </table>
        </div>
    );
}

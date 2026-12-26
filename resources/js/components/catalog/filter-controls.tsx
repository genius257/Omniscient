import { useState } from 'react';
import type { KeyboardEvent } from 'react';
import { useCatalogNavigation } from '@/components/catalog/catalog-navigation';
import {
    optionParamValues,
    setOptionParamValues,
} from '@/components/catalog/catalog-url';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { cn } from '@/lib/utils';
import type {
    DateRangeFilterDefinition,
    FacetOption,
    OptionsFacet,
    OptionsFilterDefinition,
    RangeFacet,
    RangeFilterDefinition,
    ToggleFacet,
    ToggleFilterDefinition,
} from '@/types/catalog';

const numberFormat = new Intl.NumberFormat();

/** Options shown before "Show all". */
const collapsedOptionCount = 8;

/** Searchable lists longer than this get a "Find…" field. */
const findFieldThreshold = 10;

function applyOnEnter(event: KeyboardEvent<HTMLInputElement>): void {
    if (event.key === 'Enter') {
        event.preventDefault();
        event.currentTarget.blur();
    }
}

function CountLabel({ count }: { count: number }) {
    return (
        <span
            data-facet-count
            className="shrink-0 text-xs text-muted-foreground tabular-nums transition-opacity"
        >
            {numberFormat.format(count)}
        </span>
    );
}

function CheckboxRow({
    label,
    count,
    checked,
    onCheckedChange,
    muted = false,
}: {
    label: string;
    count: number | null;
    checked: boolean;
    onCheckedChange: (checked: boolean) => void;
    /** A dimmer label while unchecked (pinned special options). */
    muted?: boolean;
}) {
    return (
        <label className="flex cursor-pointer items-center gap-2 rounded-sm px-1 py-1 text-sm hover:bg-accent/50">
            <Checkbox
                checked={checked}
                onCheckedChange={(state) => onCheckedChange(state === true)}
            />
            <span
                className={cn(
                    'min-w-0 flex-1 truncate',
                    muted && !checked && 'opacity-[0.72]',
                )}
                title={label}
            >
                {label}
            </span>
            {count !== null && <CountLabel count={count} />}
        </label>
    );
}

/**
 * Checkbox rows "label ... count". Pinned options (see FacetOption) come first in a dimmer label, above a thin
 * line, and never fold away or drop out of a search. Of the rest, values selected when the list first showed stay
 * on top; values checked afterwards keep their place so the list does not jump under the pointer.
 */
export function OptionsFilter({
    filter,
    facet,
}: {
    filter: OptionsFilterDefinition;
    facet: OptionsFacet | undefined;
}) {
    const { navigate } = useCatalogNavigation();
    const [initiallySelected] = useState(() => new Set(filter.selected));
    const [isExpanded, setExpanded] = useState(false);
    const [term, setTerm] = useState('');
    const selected = new Set(filter.selected);
    const options = facet?.options ?? [];

    // A selected value the facet no longer lists still needs a row to clear it.
    const known = new Set(options.map((option) => option.value));
    const missing: FacetOption[] = filter.selected
        .filter((value) => !known.has(value))
        .map((value) => ({ value, label: value, count: 0 }));
    const all = [...missing, ...options];
    const pinned = all.filter((option) => option.pinned);
    const rest = all.filter((option) => !option.pinned);
    const ordered = [
        ...rest.filter((option) => initiallySelected.has(option.value)),
        ...rest.filter((option) => !initiallySelected.has(option.value)),
    ];

    const needle = term.trim().toLocaleLowerCase();
    const matching =
        needle === ''
            ? ordered
            : ordered.filter((option) =>
                  option.label.toLocaleLowerCase().includes(needle),
              );
    const showsAll = isExpanded || needle !== '';
    const visible = showsAll
        ? matching
        : matching.slice(0, collapsedOptionCount);

    const toggle = (value: string, checked: boolean) => {
        navigate((params) => {
            const current = optionParamValues(params, filter.key).filter(
                (currentValue) => currentValue !== value,
            );

            setOptionParamValues(
                params,
                filter.key,
                checked ? [...current, value] : current,
            );
        });
    };

    if (all.length === 0) {
        return (
            <p className="px-1 text-sm text-muted-foreground">
                Nothing to pick from.
            </p>
        );
    }

    return (
        <div className="grid gap-0.5">
            {filter.searchable && options.length > findFieldThreshold && (
                <Input
                    type="search"
                    value={term}
                    onChange={(event) => setTerm(event.target.value)}
                    placeholder="Find…"
                    aria-label={`Find ${filter.label}`}
                    className="mb-1.5 h-8"
                />
            )}

            {pinned.map((option) => (
                <CheckboxRow
                    key={option.value}
                    label={option.label}
                    count={option.count}
                    checked={selected.has(option.value)}
                    onCheckedChange={(checked) => toggle(option.value, checked)}
                    muted
                />
            ))}

            {pinned.length > 0 && ordered.length > 0 && (
                <div className="mx-1 my-1 h-px bg-border" aria-hidden />
            )}

            {visible.map((option) => (
                <CheckboxRow
                    key={option.value}
                    label={option.label}
                    count={option.count}
                    checked={selected.has(option.value)}
                    onCheckedChange={(checked) => toggle(option.value, checked)}
                />
            ))}

            {needle !== '' && matching.length === 0 && (
                <p className="px-1 py-1 text-sm text-muted-foreground">
                    No match.
                </p>
            )}

            {!showsAll && matching.length > collapsedOptionCount && (
                <button
                    type="button"
                    onClick={() => setExpanded(true)}
                    className="w-fit px-1 pt-1 text-xs text-muted-foreground hover:text-foreground"
                >
                    Show all ({numberFormat.format(matching.length)})
                </button>
            )}

            {isExpanded &&
                needle === '' &&
                matching.length > collapsedOptionCount && (
                    <button
                        type="button"
                        onClick={() => setExpanded(false)}
                        className="w-fit px-1 pt-1 text-xs text-muted-foreground hover:text-foreground"
                    >
                        Show fewer
                    </button>
                )}
        </div>
    );
}

function parseNumber(value: string): number | null {
    if (value.trim() === '') {
        return null;
    }

    const number = Number(value);

    return Number.isFinite(number) ? number : null;
}

function numberText(value: number | null): string {
    return value === null ? '' : String(value);
}

/**
 * A range field's placeholder: the facet's lowest or highest value, or "Min"/"Max" without one.
 */
function boundText(value: number | null | undefined, fallback: string): string {
    return value === null || value === undefined ? fallback : String(value);
}

/**
 * Two number fields ("Min"/"Max"), applied on blur or Enter.
 */
export function RangeFilter({
    filter,
    facet,
}: {
    filter: RangeFilterDefinition;
    facet: RangeFacet | undefined;
}) {
    const { navigate } = useCatalogNavigation();
    const [min, setMin] = useState(numberText(filter.selectedMin));
    const [max, setMax] = useState(numberText(filter.selectedMax));
    const [applied, setApplied] = useState({
        min: filter.selectedMin,
        max: filter.selectedMax,
    });

    // Follow outside changes (reset, a saved view) without touching a field the user is still typing in.
    if (
        applied.min !== filter.selectedMin ||
        applied.max !== filter.selectedMax
    ) {
        if (applied.min !== filter.selectedMin) {
            setMin(numberText(filter.selectedMin));
        }

        if (applied.max !== filter.selectedMax) {
            setMax(numberText(filter.selectedMax));
        }

        setApplied({ min: filter.selectedMin, max: filter.selectedMax });
    }

    const apply = () => {
        const nextMin = parseNumber(min);
        const nextMax = parseNumber(max);

        if (nextMin === filter.selectedMin && nextMax === filter.selectedMax) {
            return;
        }

        navigate((params) => {
            for (const [suffix, value] of [
                ['min', nextMin],
                ['max', nextMax],
            ] as const) {
                if (value === null) {
                    params.delete(`${filter.key}_${suffix}`);
                } else {
                    params.set(`${filter.key}_${suffix}`, String(value));
                }
            }
        });
    };

    const inputProps = {
        type: 'number',
        inputMode: 'decimal',
        step: filter.step,
        onBlur: apply,
        onKeyDown: applyOnEnter,
        className: 'h-8 min-w-0 px-2 tabular-nums',
    } as const;

    return (
        <div className="flex items-center gap-1.5 px-1">
            <Input
                {...inputProps}
                value={min}
                onChange={(event) => setMin(event.target.value)}
                placeholder={boundText(facet?.min, 'Min')}
                aria-label={`Minimum ${filter.label}`}
            />
            <span className="text-muted-foreground" aria-hidden>
                –
            </span>
            <Input
                {...inputProps}
                value={max}
                onChange={(event) => setMax(event.target.value)}
                placeholder={boundText(facet?.max, 'Max')}
                aria-label={`Maximum ${filter.label}`}
            />
            {filter.unit !== null && (
                <span className="shrink-0 text-xs text-muted-foreground">
                    {filter.unit}
                </span>
            )}
        </div>
    );
}

/**
 * Two date fields (from, to), applied on blur or Enter.
 */
export function DateRangeFilter({
    filter,
}: {
    filter: DateRangeFilterDefinition;
}) {
    const { navigate } = useCatalogNavigation();
    const [from, setFrom] = useState(filter.selectedFrom ?? '');
    const [to, setTo] = useState(filter.selectedTo ?? '');
    const [applied, setApplied] = useState({
        from: filter.selectedFrom,
        to: filter.selectedTo,
    });

    if (
        applied.from !== filter.selectedFrom ||
        applied.to !== filter.selectedTo
    ) {
        if (applied.from !== filter.selectedFrom) {
            setFrom(filter.selectedFrom ?? '');
        }

        if (applied.to !== filter.selectedTo) {
            setTo(filter.selectedTo ?? '');
        }

        setApplied({ from: filter.selectedFrom, to: filter.selectedTo });
    }

    const apply = () => {
        const nextFrom = from === '' ? null : from;
        const nextTo = to === '' ? null : to;

        if (nextFrom === filter.selectedFrom && nextTo === filter.selectedTo) {
            return;
        }

        navigate((params) => {
            for (const [suffix, value] of [
                ['from', nextFrom],
                ['to', nextTo],
            ] as const) {
                if (value === null) {
                    params.delete(`${filter.key}_${suffix}`);
                } else {
                    params.set(`${filter.key}_${suffix}`, value);
                }
            }
        });
    };

    return (
        <div className="grid grid-cols-[auto_minmax(0,1fr)] items-center gap-x-2 gap-y-1.5 px-1 text-xs text-muted-foreground">
            <span aria-hidden>From</span>
            <Input
                type="date"
                value={from}
                onChange={(event) => setFrom(event.target.value)}
                onBlur={apply}
                onKeyDown={applyOnEnter}
                aria-label={`${filter.label} from`}
                className="h-8 px-2 text-foreground"
            />
            <span aria-hidden>To</span>
            <Input
                type="date"
                value={to}
                onChange={(event) => setTo(event.target.value)}
                onBlur={apply}
                onKeyDown={applyOnEnter}
                aria-label={`${filter.label} to`}
                className="h-8 px-2 text-foreground"
            />
        </div>
    );
}

/**
 * One checkbox row with the number of matching items.
 */
export function ToggleFilter({
    filter,
    facet,
}: {
    filter: ToggleFilterDefinition;
    facet: ToggleFacet | undefined;
}) {
    const { navigate } = useCatalogNavigation();

    return (
        <CheckboxRow
            label={filter.label}
            count={facet?.count ?? null}
            checked={filter.selected}
            onCheckedChange={(checked) =>
                navigate((params) => {
                    if (checked) {
                        params.set(filter.key, '1');
                    } else {
                        params.delete(filter.key);
                    }
                })
            }
        />
    );
}

import { ChevronDown, RefreshCw } from 'lucide-react';
import { Button } from '@/components/ui/button';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuItem,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import { cn } from '@/lib/utils';

type Props = {
    label: string;
    fullLabel: string;
    onSync: (full: boolean) => void;
    disabled?: boolean;
    variant?: 'default' | 'outline';
    size?: 'default' | 'sm';
    /** What the buttons act on, for screen readers (e.g. the library title). */
    target?: string;
};

/**
 * "Sync now" with a small menu for the full sync.
 */
export default function SyncSplitButton({
    label,
    fullLabel,
    onSync,
    disabled = false,
    variant = 'outline',
    size = 'sm',
    target,
}: Props) {
    return (
        <div className="flex">
            <Button
                type="button"
                variant={variant}
                size={size}
                disabled={disabled}
                onClick={() => onSync(false)}
                className="rounded-r-none"
            >
                <RefreshCw />
                {label}
                {target !== undefined && (
                    <span className="sr-only">: {target}</span>
                )}
            </Button>
            <DropdownMenu modal={false}>
                <DropdownMenuTrigger asChild>
                    <Button
                        type="button"
                        variant={variant}
                        size={size}
                        disabled={disabled}
                        className={cn(
                            'rounded-l-none has-[>svg]:px-2',
                            variant === 'outline'
                                ? 'border-l-0'
                                : 'border-l border-primary-foreground/20',
                        )}
                    >
                        <ChevronDown />
                        <span className="sr-only">
                            More sync options
                            {target !== undefined && ` for ${target}`}
                        </span>
                    </Button>
                </DropdownMenuTrigger>
                <DropdownMenuContent align="end">
                    <DropdownMenuItem onSelect={() => onSync(true)}>
                        <RefreshCw />
                        {fullLabel}
                    </DropdownMenuItem>
                </DropdownMenuContent>
            </DropdownMenu>
        </div>
    );
}

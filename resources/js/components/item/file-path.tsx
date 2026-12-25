import { cn } from '@/lib/utils';

type Props = {
    path: string;
    className?: string;
};

/**
 * A file or folder path in the monospace font: the parent folders dimmed, the last segment at full
 * brightness. Long paths wrap anywhere instead of widening their table.
 */
export function FilePath({ path, className }: Props) {
    const { parent, name } = splitPath(path);

    return (
        <span className={cn('font-mono text-[13px] wrap-anywhere', className)}>
            {parent !== '' && <span className="opacity-55">{parent}</span>}
            {name}
        </span>
    );
}

/**
 * Splits a path after its last `/` or `\` (servers on Windows use backslashes), ignoring a trailing
 * separator, so "/tv/Show/" keeps "Show/" as its last segment.
 */
function splitPath(path: string): { parent: string; name: string } {
    const searchFrom = path.length - 2;
    const separatorIndex =
        searchFrom < 0
            ? -1
            : Math.max(
                  path.lastIndexOf('/', searchFrom),
                  path.lastIndexOf('\\', searchFrom),
              );

    return {
        parent: path.slice(0, separatorIndex + 1),
        name: path.slice(separatorIndex + 1),
    };
}

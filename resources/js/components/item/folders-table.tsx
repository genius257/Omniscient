import { FilePath } from '@/components/item/file-path';
import { cn } from '@/lib/utils';
import type { ItemFolder } from '@/types/item';

type Props = {
    folders: ItemFolder[];
};

const numberFormat = new Intl.NumberFormat();

const headerCell = 'px-2.5 py-1.5 font-medium whitespace-nowrap';
const bodyCell = 'px-2.5 py-2 align-top';

/**
 * The folders that hold a show's, season's, artist's or album's files (admins only), in the media table's
 * bordered style: the path, how many files it holds and their total size.
 */
export function FoldersTable({ folders }: Props) {
    return (
        <div className="min-w-0 overflow-x-auto rounded-lg border bg-card">
            <table className="w-full text-sm">
                <thead className="border-b text-left text-muted-foreground">
                    <tr>
                        <th scope="col" className={headerCell}>
                            Folder
                        </th>
                        <th scope="col" className={headerCell}>
                            Files
                        </th>
                        <th
                            scope="col"
                            className={cn(headerCell, 'text-right')}
                        >
                            Size
                        </th>
                    </tr>
                </thead>
                <tbody>
                    {folders.map((folder, index) => {
                        const rowCell = cn(
                            bodyCell,
                            index < folders.length - 1 &&
                                'border-b border-border/50',
                        );

                        return (
                            <tr key={folder.path}>
                                <td className={rowCell}>
                                    <FilePath path={folder.path} />
                                </td>
                                <td
                                    className={cn(
                                        rowCell,
                                        'w-0 whitespace-nowrap text-muted-foreground tabular-nums',
                                    )}
                                >
                                    {folder.fileCount === 1
                                        ? '1 file'
                                        : `${numberFormat.format(folder.fileCount)} files`}
                                </td>
                                <td
                                    className={cn(
                                        rowCell,
                                        'w-0 text-right whitespace-nowrap text-muted-foreground tabular-nums',
                                    )}
                                >
                                    {folder.size ?? '—'}
                                </td>
                            </tr>
                        );
                    })}
                </tbody>
            </table>
        </div>
    );
}

<?php

namespace App\Services\ItemPage;

use App\Enums\MediaItemType;
use App\Models\MediaItem;
use Illuminate\Support\Facades\DB;

/**
 * The folders of a show, season, artist or album for admins, worked out from the files of its episodes or
 * tracks: a season's are the files' folders; a show's are the same with season folders ("Season 1",
 * "Specials", "S01") replaced by their parent; an album's are the same with disc folders ("CD1", "Disc 2")
 * replaced by their parent; an artist's are the parents of its album folders. Each with its file count and
 * total size, ordered by path. Paths keep the server's separator (`/` or `\`).
 *
 * @phpstan-type Folder array{path: string, fileCount: int, size: string|null}
 */
final class FoldersPresenter
{
    private const string SEASON_FOLDER = '/^(?:(?:season|series)[\s._-]*\d+|specials|s\d+)$/i';

    private const string DISC_FOLDER = '/^(?:cd|disc|disk)[\s._-]*\d+$/i';

    /**
     * Null when the viewer may not see files or the item type has no folders section.
     *
     * @return list<Folder>|null
     */
    public function present(MediaItem $item, bool $canSeeFiles): ?array
    {
        [$fileType, $ancestorColumn] = match ($item->type) {
            MediaItemType::Show => [MediaItemType::Episode, 'grandparent_rating_key'],
            MediaItemType::Season => [MediaItemType::Episode, 'parent_rating_key'],
            MediaItemType::Artist => [MediaItemType::Track, 'grandparent_rating_key'],
            MediaItemType::Album => [MediaItemType::Track, 'parent_rating_key'],
            default => [null, null],
        };

        if (! $canSeeFiles || $fileType === null) {
            return null;
        }

        $files = DB::table('media_parts as fp')
            ->join('media_items as fi', 'fi.id', '=', 'fp.media_item_id')
            ->where('fi.library_id', $item->library_id)
            ->where("fi.{$ancestorColumn}", $item->rating_key)
            ->where('fi.type', $fileType->value)
            ->whereNotNull('fp.file')
            ->select(['fp.file', 'fp.size']);

        /** @var array<string, array{fileCount: int, bytes: int|null}> $folders */
        $folders = [];

        foreach ($files->cursor() as $file) {
            /** @var object{file: string, size: int|string|null} $file */
            $folder = $this->folder($item->type, $file->file);

            if ($folder === null) {
                continue;
            }

            $folders[$folder] ??= ['fileCount' => 0, 'bytes' => null];
            $folders[$folder]['fileCount']++;

            if ($file->size !== null) {
                $folders[$folder]['bytes'] = ($folders[$folder]['bytes'] ?? 0) + (int) $file->size;
            }
        }

        uksort($folders, fn (string|int $a, string|int $b): int => strnatcasecmp((string) $a, (string) $b));

        $list = [];

        foreach ($folders as $path => $folder) {
            $list[] = ['path' => (string) $path, 'fileCount' => $folder['fileCount'], 'size' => Formats::size($folder['bytes'])];
        }

        return $list;
    }

    /**
     * The folder a file counts towards on the page of an item of the given type; null for a bare file name.
     */
    private function folder(MediaItemType $type, string $file): ?string
    {
        $folder = self::parent($file);

        if ($folder === null) {
            return null;
        }

        return match ($type) {
            MediaItemType::Show => self::collapse($folder, self::SEASON_FOLDER),
            MediaItemType::Album => self::collapse($folder, self::DISC_FOLDER),
            MediaItemType::Artist => self::parent(self::collapse($folder, self::DISC_FOLDER)) ?? $folder,
            default => $folder,
        };
    }

    /**
     * The folder's parent when the folder's own name matches the pattern, else the folder.
     */
    private static function collapse(string $folder, string $pattern): string
    {
        $separator = self::lastSeparator($folder);
        $name = $separator === null ? $folder : substr($folder, $separator + 1);

        return preg_match($pattern, $name) === 1 ? self::parent($folder) ?? $folder : $folder;
    }

    /**
     * The path up to its last `/` or `\`; null when it has none. A root keeps its separator ("/", "C:\").
     */
    private static function parent(string $path): ?string
    {
        $separator = self::lastSeparator($path);

        if ($separator === null) {
            return null;
        }

        $parent = substr($path, 0, $separator);

        return $parent === '' || str_ends_with($parent, ':') ? substr($path, 0, $separator + 1) : $parent;
    }

    private static function lastSeparator(string $path): ?int
    {
        $positions = array_filter([strrpos($path, '/'), strrpos($path, '\\')], fn (int|false $position): bool => $position !== false);

        return $positions === [] ? null : max($positions);
    }
}

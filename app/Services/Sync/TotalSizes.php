<?php

namespace App\Services\Sync;

use App\Enums\MediaItemType;
use App\Models\Library;
use App\Models\MediaItem;
use App\Models\MediaPart;
use Illuminate\Support\Facades\DB;

/**
 * Keeps `media_items.total_size` up to date: the size of an item's files (movies, episodes, tracks), or of its
 * episodes' or tracks' files (seasons and shows, albums and artists); null when there are none.
 *
 * A library is walked in chunks by rating key, the order of its unique index, so every database reads a chunk
 * with an index seek. Each total is computed from the files, so chunks can come in any order, and only totals
 * that changed are written: a chunk's transaction stays short (SQLite has one writer, and page views wait for
 * it).
 */
class TotalSizes
{
    public const int CHUNK_SIZE = IndexWriter::MAX_WHERE_IN;

    public function __construct(private readonly int $chunkSize = self::CHUNK_SIZE) {}

    /**
     * Recompute the totals of a whole library, one transaction per chunk.
     */
    public function refresh(Library $library): void
    {
        $after = '';

        while (($chunk = DB::transaction(fn (): ?array => $this->refreshChunk($library, $after))) !== null) {
            $after = $chunk['last'];
        }
    }

    /**
     * Recompute the totals of the next chunk of the library's items after a rating key ('' for the first) and
     * store those that changed. The caller wraps it in a transaction.
     *
     * @return array{read: int, last: string}|null the number of items read and the last one's rating key; null
     *                                             when no items follow
     */
    public function refreshChunk(Library $library, string $after): ?array
    {
        $items = MediaItem::query()->toBase()
            ->where('library_id', $library->id)
            ->where('rating_key', '>', $after)
            ->orderBy('rating_key')
            ->limit($this->chunkSize)
            ->get(['id', 'type', 'rating_key', 'title', 'total_size']);

        /** @var list<object{id: int|string, type: string, rating_key: string, title: string, total_size: int|string|null}> $rows */
        $rows = $items->all();

        if ($rows === []) {
            return null;
        }

        /** @var array<string, array<int, string>> $byType type => [id => rating key] */
        $byType = [];

        foreach ($rows as $row) {
            $byType[$row->type][(int) $row->id] = (string) $row->rating_key;
        }

        $totals = [];

        foreach ($byType as $type => $ratingKeys) {
            $totals += match (MediaItemType::tryFrom($type)) {
                MediaItemType::Season => $this->ofParents($library, $ratingKeys, MediaItemType::Episode, 'parent_rating_key'),
                MediaItemType::Show => $this->ofParents($library, $ratingKeys, MediaItemType::Episode, 'grandparent_rating_key'),
                MediaItemType::Album => $this->ofParents($library, $ratingKeys, MediaItemType::Track, 'parent_rating_key'),
                MediaItemType::Artist => $this->ofParents($library, $ratingKeys, MediaItemType::Track, 'grandparent_rating_key'),
                default => $this->ofFiles(array_keys($ratingKeys)),
            };
        }

        $changed = [];

        foreach ($rows as $row) {
            $total = $totals[(int) $row->id] ?? null;

            if ($total !== ($row->total_size === null ? null : (int) $row->total_size)) {
                // An upsert writes every row in one statement on every database; it never inserts, as the
                // items were just read in this transaction.
                $changed[] = ['library_id' => $library->id, 'rating_key' => $row->rating_key, 'type' => $row->type, 'title' => $row->title, 'total_size' => $total];
            }
        }

        if ($changed !== []) {
            MediaItem::query()->toBase()->upsert($changed, ['library_id', 'rating_key'], ['total_size']);
        }

        return ['read' => count($rows), 'last' => (string) end($rows)->rating_key];
    }

    /**
     * The summed size of each item's files, for the items that have any.
     *
     * @param  list<int>  $ids
     * @return array<int, int|null>
     */
    private function ofFiles(array $ids): array
    {
        $totals = [];

        foreach (MediaPart::query()->toBase()
            ->whereIn('media_item_id', $ids)
            ->groupBy('media_item_id')
            ->select('media_item_id')
            ->selectRaw('sum(size) as total')
            ->get() as $row) {
            /** @var object{media_item_id: int|string, total: int|string|null} $row */
            $totals[(int) $row->media_item_id] = $row->total === null ? null : (int) $row->total;
        }

        return $totals;
    }

    /**
     * The summed size of the files of each parent's episodes or tracks, found by the children's parent or
     * grandparent rating key.
     *
     * @param  array<int, string>  $ratingKeys  parent id => its rating key
     * @param  'parent_rating_key'|'grandparent_rating_key'  $link
     * @return array<int, int|null>
     */
    private function ofParents(Library $library, array $ratingKeys, MediaItemType $childType, string $link): array
    {
        $ids = array_flip($ratingKeys);
        $totals = [];

        foreach (DB::table('media_items as child')
            ->join('media_parts as part', 'part.media_item_id', '=', 'child.id')
            ->where('child.library_id', $library->id)
            ->where('child.type', $childType->value)
            ->whereIn("child.{$link}", array_values($ratingKeys))
            ->groupBy("child.{$link}")
            ->select("child.{$link} as parent")
            ->selectRaw('sum(part.size) as total')
            ->get() as $row) {
            /** @var object{parent: string, total: int|string|null} $row */
            $id = $ids[(string) $row->parent] ?? null;

            if ($id !== null) {
                $totals[$id] = $row->total === null ? null : (int) $row->total;
            }
        }

        return $totals;
    }
}

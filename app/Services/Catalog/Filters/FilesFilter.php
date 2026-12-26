<?php

namespace App\Services\Catalog\Filters;

use Illuminate\Database\Query\Builder;

/**
 * How an item's files are laid out: several versions (Plex: Media), or a version split into several parts (for
 * example CD1 and CD2). Like the size filter these are correlated subqueries: they read only the files of the
 * items in scope through the (media_item_id) indexes.
 */
final class FilesFilter extends OptionsFilter
{
    private const array OPTIONS = ['versions' => 'Several versions', 'parts' => 'Split into parts'];

    /**
     * @var array<string, string>
     */
    private const array CONDITIONS = [
        'versions' => '(select count(*) from media_versions as fv where fv.media_item_id = media_items.id) > 1',
        'parts' => 'exists (select 1 from media_parts as fp where fp.media_item_id = media_items.id group by fp.media_version_id having count(*) > 1)',
    ];

    public function __construct()
    {
        parent::__construct('files', 'Files');
    }

    public function apply(Builder $items, mixed $value, array $values): void
    {
        $items->where(function (Builder $query) use ($value): void {
            foreach ($value as $option) {
                $query->orWhereRaw(self::CONDITIONS[$option]);
            }
        });
    }

    protected function options(Builder $items, array $values): array
    {
        $query = clone $items;

        foreach (self::CONDITIONS as $option => $condition) {
            $query->selectRaw("sum(case when {$condition} then 1 else 0 end) as {$option}_count");
        }

        /** @var object{versions_count: int|string|null, parts_count: int|string|null}|null $row */
        $row = $query->first();
        $options = [];

        foreach (self::OPTIONS as $option => $label) {
            $options[$option] = ['label' => $label, 'count' => (int) ($row->{"{$option}_count"} ?? 0)];
        }

        return $options;
    }

    protected function accepts(string $value): bool
    {
        return isset(self::OPTIONS[$value]);
    }

    protected function label(string $value): string
    {
        return self::OPTIONS[$value] ?? $value;
    }

    protected function sort(array $options): array
    {
        return self::inOrder($options, array_keys(self::OPTIONS));
    }
}

<?php

namespace App\Services\Catalog\Filters;

use Illuminate\Database\Query\Builder;

/**
 * The server an item is on (search results page only).
 */
final class ServerFilter extends OptionsFilter
{
    /**
     * @param  array<int, string>  $names  server id => name, for the servers of the libraries in scope
     * @param  array<int, int>  $serverOfLibrary  library id => server id, for the libraries in scope
     */
    public function __construct(private readonly array $names, private readonly array $serverOfLibrary)
    {
        parent::__construct('server', 'Server');
    }

    public function apply(Builder $items, mixed $value, array $values): void
    {
        $servers = array_map(intval(...), $value);

        $items->whereIn('media_items.library_id', array_keys(array_filter($this->serverOfLibrary, fn (int $server): bool => in_array($server, $servers, true))));
    }

    protected function accepts(string $value): bool
    {
        return ctype_digit($value) && isset($this->names[(int) $value]) && (string) (int) $value === $value;
    }

    protected function options(Builder $items, array $values): array
    {
        $options = [];

        foreach ((clone $items)
            ->groupBy('media_items.library_id')
            ->select('media_items.library_id as library_id')
            ->selectRaw('count(*) as aggregate')
            ->get() as $row) {
            /** @var object{library_id: int|string, aggregate: int|string} $row */
            $server = $this->serverOfLibrary[(int) $row->library_id] ?? null;

            if ($server !== null) {
                $options[$server] ??= ['label' => $this->label((string) $server), 'count' => 0];
                $options[$server]['count'] += (int) $row->aggregate;
            }
        }

        return $options;
    }

    protected function label(string $value): string
    {
        return $this->names[(int) $value] ?? $value;
    }
}

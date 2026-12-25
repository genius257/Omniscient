<?php

namespace App\Services\Catalog\Filters;

use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;

/**
 * When the item was added to the server (`added_from` / `added_to`, inclusive days in the install's time
 * zone). Stored times are UTC.
 *
 * @extends Filter<array{from: string|null, to: string|null}>
 */
final class AddedFilter extends Filter
{
    public function __construct(private readonly string $timezone)
    {
        parent::__construct('added', 'Added');
    }

    /**
     * @return array{from: string|null, to: string|null}|null
     */
    public function parse(array $input): ?array
    {
        $from = self::date($input['added_from'] ?? null);
        $to = self::date($input['added_to'] ?? null);

        return $from === null && $to === null ? null : ['from' => $from, 'to' => $to];
    }

    public function apply(Builder $items, mixed $value, array $values): void
    {
        if ($value['from'] !== null) {
            $items->where('media_items.plex_added_at', '>=', $this->startOfDay($value['from']));
        }

        if ($value['to'] !== null) {
            $items->where('media_items.plex_added_at', '<', $this->startOfDay($value['to'], nextDay: true));
        }
    }

    public function facet(Builder $items, mixed $value, array $values): ?array
    {
        return null;
    }

    public function parameters(mixed $value): array
    {
        return array_filter(['added_from' => $value['from'], 'added_to' => $value['to']], fn (?string $date): bool => $date !== null);
    }

    /**
     * @return array{key: string, label: string, kind: 'date-range', selectedFrom: string|null, selectedTo: string|null}
     */
    public function definition(mixed $value): array
    {
        return [
            'key' => $this->key,
            'label' => $this->label,
            'kind' => 'date-range',
            'selectedFrom' => $value['from'] ?? null,
            'selectedTo' => $value['to'] ?? null,
        ];
    }

    private function startOfDay(string $date, bool $nextDay = false): string
    {
        $start = CarbonImmutable::createFromFormat('!Y-m-d', $date, $this->timezone);

        if ($start === null) {
            return $date;
        }

        return ($nextDay ? $start->addDay() : $start)->utc()->format('Y-m-d H:i:s');
    }

    private static function date(mixed $raw): ?string
    {
        if (! is_string($raw) || preg_match('/^\d{4}-\d{2}-\d{2}$/', $raw) !== 1) {
            return null;
        }

        [$year, $month, $day] = array_map(intval(...), explode('-', $raw));

        return $year >= 1800 && checkdate($month, $day, $year) ? $raw : null;
    }
}

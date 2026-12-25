<?php

namespace App\Services\Catalog\Filters;

use Illuminate\Database\Query\Builder;

/**
 * A number range (`key_min` / `key_max`), in the unit the panel shows. Its facet is the smallest and largest
 * value among the items matching the other filters.
 *
 * @extends Filter<array{min: float|null, max: float|null}>
 */
abstract class RangeFilter extends Filter
{
    public function __construct(string $key, string $label, private readonly ?string $unit, private readonly float $step)
    {
        parent::__construct($key, $label);
    }

    /**
     * @return array{min: float|null, max: float|null}|null
     */
    public function parse(array $input): ?array
    {
        $min = self::number($input, "{$this->key}_min");
        $max = self::number($input, "{$this->key}_max");

        return $min === null && $max === null ? null : ['min' => $min, 'max' => $max];
    }

    public function apply(Builder $items, mixed $value, array $values): void
    {
        $this->constrain($items, $value['min'], $value['max']);
    }

    /**
     * @return array{min: float|int|null, max: float|int|null}
     */
    public function facet(Builder $items, mixed $value, array $values): array
    {
        return $this->bounds($items);
    }

    public function parameters(mixed $value): array
    {
        return array_filter([
            "{$this->key}_min" => $value['min'] === null ? null : self::numberParameter($value['min']),
            "{$this->key}_max" => $value['max'] === null ? null : self::numberParameter($value['max']),
        ], fn (?string $parameter): bool => $parameter !== null);
    }

    /**
     * @return array{key: string, label: string, kind: 'range', unit: string|null, step: float|int, selectedMin: float|int|null, selectedMax: float|int|null}
     */
    public function definition(mixed $value): array
    {
        return [
            'key' => $this->key,
            'label' => $this->label,
            'kind' => 'range',
            'unit' => $this->unit,
            'step' => self::tidy($this->step),
            'selectedMin' => $value === null || $value['min'] === null ? null : self::tidy($value['min']),
            'selectedMax' => $value === null || $value['max'] === null ? null : self::tidy($value['max']),
        ];
    }

    abstract protected function constrain(Builder $items, ?float $min, ?float $max): void;

    /**
     * @return array{min: float|int|null, max: float|int|null}
     */
    abstract protected function bounds(Builder $items): array;

    /**
     * Whole numbers as integers, so JSON shows `2019` rather than `2019.0`.
     */
    protected static function tidy(float $number): float|int
    {
        return floor($number) === $number ? (int) $number : $number;
    }

    /**
     * Bounds in the panel's unit, rounded outwards to the step so they include every value.
     *
     * @return array{min: float|int|null, max: float|int|null}
     */
    protected function scaledBounds(mixed $min, mixed $max, float $divisor): array
    {
        $round = fn (mixed $value, bool $up): float|int|null => is_numeric($value)
            ? self::tidy(round(($up ? ceil((float) $value / $divisor / $this->step) : floor((float) $value / $divisor / $this->step)) * $this->step, 3))
            : null;

        return ['min' => $round($min, false), 'max' => $round($max, true)];
    }
}

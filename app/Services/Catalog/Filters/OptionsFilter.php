<?php

namespace App\Services\Catalog\Filters;

use Illuminate\Database\Query\Builder;

/**
 * A filter with a list of values to tick (`key[]=value`). Facet options carry counts under the other active
 * filters; options without matches are left out unless selected, and at most 200 are listed.
 *
 * @extends Filter<list<string>>
 */
abstract class OptionsFilter extends Filter
{
    public const int MAX_SELECTED = 50;

    public const int MAX_OPTIONS = 200;

    public function __construct(string $key, string $label, protected readonly bool $searchable = false)
    {
        parent::__construct($key, $label);
    }

    /**
     * @return list<string>|null
     */
    public function parse(array $input): ?array
    {
        $raw = $input[$this->key] ?? null;

        if (is_string($raw)) {
            $raw = [$raw];
        }

        if (! is_array($raw)) {
            return null;
        }

        $values = [];

        foreach ($raw as $value) {
            if (is_string($value) && $value !== '' && mb_strlen($value) <= 255 && $this->accepts($value)) {
                $values[$value] = true;
            }
        }

        $values = array_map(strval(...), array_keys($values));
        sort($values, SORT_STRING);

        return $values === [] ? null : array_slice($values, 0, self::MAX_SELECTED);
    }

    /**
     * @return array{options: list<array{value: string, label: string, count: int}>}
     */
    public function facet(Builder $items, mixed $value, array $values): array
    {
        $options = array_filter($this->options($items, $values), fn (array $option): bool => $option['count'] > 0);
        $selected = $value ?? [];

        foreach ($selected as $chosen) {
            $options[$chosen] ??= ['label' => $this->label($chosen), 'count' => 0];
        }

        $list = [];

        foreach ($options as $optionValue => $option) {
            $list[] = ['value' => (string) $optionValue, 'label' => $option['label'], 'count' => $option['count']];
        }

        $list = $this->sort($list);
        $shown = array_slice($list, 0, self::MAX_OPTIONS);

        foreach (array_slice($list, self::MAX_OPTIONS) as $option) {
            if (in_array($option['value'], $selected, true)) {
                $shown[] = $option;
            }
        }

        return ['options' => $shown];
    }

    public function parameters(mixed $value): array
    {
        return [$this->key => $value];
    }

    /**
     * @return array{key: string, label: string, kind: 'options', selected: list<string>, searchable: bool}
     */
    public function definition(mixed $value): array
    {
        return [
            'key' => $this->key,
            'label' => $this->label,
            'kind' => 'options',
            'selected' => $value ?? [],
            'searchable' => $this->searchable,
        ];
    }

    /**
     * Option counts among the given items (already narrowed by the other filters), keyed by value.
     *
     * @param  array<string, mixed>  $values  the other active filters' selections
     * @return array<array-key, array{label: string, count: int}>
     */
    abstract protected function options(Builder $items, array $values): array;

    /**
     * Whether a URL value can be a value of this filter at all.
     */
    protected function accepts(string $value): bool
    {
        return true;
    }

    /**
     * The display label of a value.
     */
    protected function label(string $value): string
    {
        return $value;
    }

    /**
     * Most matches first, then by label.
     *
     * @param  list<array{value: string, label: string, count: int}>  $options
     * @return list<array{value: string, label: string, count: int}>
     */
    protected function sort(array $options): array
    {
        usort($options, fn (array $a, array $b): int => [$b['count'], mb_strtolower($a['label'])] <=> [$a['count'], mb_strtolower($b['label'])]);

        return $options;
    }

    /**
     * Options in a fixed order of values (unknown values last).
     *
     * @param  list<array{value: string, label: string, count: int}>  $options
     * @param  list<string>  $order
     * @return list<array{value: string, label: string, count: int}>
     */
    protected static function inOrder(array $options, array $order): array
    {
        $rank = array_flip($order);
        usort($options, fn (array $a, array $b): int => ($rank[$a['value']] ?? PHP_INT_MAX) <=> ($rank[$b['value']] ?? PHP_INT_MAX));

        return $options;
    }

    /**
     * Run a grouped count query selecting `value` and `aggregate` and label each value.
     *
     * @return array<array-key, array{label: string, count: int}>
     */
    protected function counted(Builder $query): array
    {
        $options = [];

        foreach ($query->get() as $row) {
            /** @var object{value: mixed, aggregate: mixed} $row */
            if ($row->value === null || $row->value === '') {
                continue;
            }

            $value = (string) $row->value;
            $options[$value] = ['label' => $this->label($value), 'count' => (int) $row->aggregate];
        }

        return $options;
    }
}

<?php

namespace App\Services\Catalog;

use Illuminate\Database\Eloquent\Builder as EloquentBuilder;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Database\Query\Expression;
use Illuminate\Database\Query\Grammars\PostgresGrammar;

/**
 * Case-insensitive LIKE matching that works on SQLite, MariaDB/MySQL and PostgreSQL (SPEC Q27), with the
 * user's `%`, `_` and the escape character itself matched literally. `whereLike()` cannot add an ESCAPE
 * clause, and SQLite has no default escape character, so the clause is written here with `!` as the
 * escape character (backslash means different things per database).
 */
final class TextMatch
{
    private const string ESCAPE = '!';

    public static function escape(string $text): string
    {
        return str_replace([self::ESCAPE, '%', '_'], [self::ESCAPE.self::ESCAPE, self::ESCAPE.'%', self::ESCAPE.'_'], $text);
    }

    public static function contains(string $text): string
    {
        return '%'.self::escape($text).'%';
    }

    public static function startsWith(string $text): string
    {
        return self::escape($text).'%';
    }

    public static function exactly(string $text): string
    {
        return self::escape($text);
    }

    /**
     * Add "column matches the pattern" to the query's where clauses.
     *
     * @template TQuery of QueryBuilder|EloquentBuilder<*>
     *
     * @param  TQuery  $query
     * @param  literal-string  $column
     * @return TQuery
     */
    public static function where(QueryBuilder|EloquentBuilder $query, string $column, string $pattern, string $boolean = 'and'): QueryBuilder|EloquentBuilder
    {
        $base = $query instanceof QueryBuilder ? $query : $query->getQuery();

        $base->whereRaw(new Expression(self::sql($base, $column)), [$pattern], $boolean);

        return $query;
    }

    /**
     * The SQL condition "column matches the pattern" with one `?` placeholder for the pattern. Columns are
     * written out by the caller and name no reserved words.
     *
     * @param  literal-string  $column
     * @return literal-string
     */
    public static function sql(QueryBuilder $query, string $column): string
    {
        $operator = $query->getGrammar() instanceof PostgresGrammar ? 'ilike' : 'like';

        return "{$column} {$operator} ? escape '".self::ESCAPE."'";
    }
}

<?php

namespace App\Services\Diagnostics;

use Illuminate\Support\Str;

/**
 * Consistent placeholders for one export: the same original always gets the same placeholder, so
 * parent/child relations (a show's title on its episodes, a folder on its files) still line up.
 */
final class Pseudonyms
{
    /**
     * @var array<string, array<string, string>>
     */
    private array $names = [];

    /**
     * @var array<string, string>
     */
    private array $ids = [];

    /**
     * A numbered placeholder such as "Title 3".
     */
    public function name(string $category, string $original): string
    {
        $this->names[$category] ??= [];

        return $this->names[$category][$original] ??= $category.' '.(count($this->names[$category]) + 1);
    }

    /**
     * A title-like placeholder ("Title 3"). Titles, sort and original titles, the name part of folder and
     * file names and Collection tags share this category, keyed on a normalised name, so "Quiet Orchard"
     * as a title, as "Quiet Orchard (2019)" folder and as "Quiet.Orchard" all get the same placeholder.
     */
    public function title(string $original): string
    {
        $normalized = trim((string) preg_replace('/[^\p{L}\p{N}]+/u', ' ', mb_strtolower($original)));

        return $this->name('Title', $normalized === '' ? $original : $normalized);
    }

    public function slug(string $original): string
    {
        return Str::slug($this->name('Slug', $original));
    }

    /**
     * An external ID such as "imdb://tt0133093" or "plex://movie/5d77..." with the ID replaced and the
     * provider (and, for plex://, the item kind) kept.
     */
    public function guid(string $guid): string
    {
        if (preg_match('~^([A-Za-z0-9._+-]+)://([^?#]*)(.*)$~', $guid, $matches) !== 1) {
            return $this->id($guid);
        }

        [, $scheme, $rest, $suffix] = $matches;
        $parts = explode('/', $rest);
        $index = $scheme === 'plex' && count($parts) > 1 ? 1 : 0;

        if ($parts[$index] !== '') {
            $parts[$index] = $this->id($parts[$index]);
        }

        return $scheme.'://'.implode('/', $parts).$suffix;
    }

    /**
     * An ID replaced by a counter in the same shape: letters and digits become digits (a leading letter
     * prefix such as "tt" stays), separators stay. "tt0133093" -> "tt0000001", a UUID stays a UUID.
     */
    public function id(string $original): string
    {
        return $this->ids[$original] ??= $this->shapedId($original, count($this->ids) + 1);
    }

    /**
     * A file or folder path with every segment replaced and the depth kept. Extensions (files only),
     * "(Year)", "S01E02" and "Season 01" survive.
     */
    public function path(string $path, bool $isFile): string
    {
        $separator = str_contains($path, '/') || ! str_contains($path, '\\') ? '/' : '\\';
        $segments = explode($separator, $path);
        $last = count($segments) - 1;

        foreach ($segments as $index => $segment) {
            if ($segment === '' || $segment === Scrubber::REMOVED || preg_match('/^[A-Za-z]:$/', $segment) === 1) {
                continue;
            }

            $segments[$index] = $this->pathSegment($segment, $isFile && $index === $last);
        }

        return implode($separator, $segments);
    }

    public function pathSegment(string $segment, bool $hasExtension): string
    {
        $extension = '';

        if ($hasExtension && preg_match('/\.[A-Za-z0-9]{1,5}$/', $segment, $matches) === 1) {
            $extension = $matches[0];
            $segment = substr($segment, 0, -strlen($extension));
        }

        if (preg_match('/^(season\s*\d+|specials?)$/i', $segment) === 1) {
            return $segment.$extension;
        }

        $year = preg_match('/\((\d{4})\)/', $segment, $matches) === 1 ? "({$matches[1]})" : null;
        $episode = preg_match('/(?<![a-z0-9])(s\d{1,3}(?:-?e\d{1,4})+)(?![a-z0-9])/i', $segment, $matches) === 1 ? strtoupper($matches[1]) : null;

        $name = (string) preg_replace(['/\(\d{4}\)/', '/(?<![a-z0-9])s\d{1,3}(?:-?e\d{1,4})+(?![a-z0-9])/i', '/\{[^}]*\}|\[[^\]]*\]/'], ' ', $segment);
        $name = trim((string) preg_replace('/[\s._-]+/', ' ', $name));

        $placeholder = $name === '' ? null : $this->title($name);

        $result = implode(' ', array_filter([$placeholder, $year], fn (?string $part): bool => $part !== null));

        if ($episode !== null) {
            $result = $result === '' ? $episode : "{$result} - {$episode}";
        }

        return ($result === '' ? $this->title($segment) : $result).$extension;
    }

    private function shapedId(string $original, int $number): string
    {
        $digits = (string) $number;
        $characters = str_split($original);
        $prefixLength = preg_match('/^[A-Za-z]+(?=\d+$)/', $original, $matches) === 1 ? strlen($matches[0]) : 0;

        for ($index = count($characters) - 1; $index >= $prefixLength; $index--) {
            if (! ctype_alnum($characters[$index])) {
                continue;
            }

            $characters[$index] = $digits === '' ? '0' : substr($digits, -1);
            $digits = substr($digits, 0, -1);
        }

        $prefix = substr($original, 0, $prefixLength);
        $body = implode('', array_slice($characters, $prefixLength));

        return $prefix.$digits.$body;
    }
}

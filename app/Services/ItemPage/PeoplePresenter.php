<?php

namespace App\Services\ItemPage;

use App\Models\MediaItem;
use App\Models\MediaItemPerson;

/**
 * Cast (actors with the characters they play, at most 40) and crew (directors, then writers), in the server's
 * order, each with initials for the avatar.
 *
 * @phpstan-type People array{cast: list<array{name: string, role: string|null, initials: string}>, crew: list<array{name: string, job: string, initials: string}>}
 */
final class PeoplePresenter
{
    private const int MAX_CAST = 40;

    private const array JOBS = ['director' => 'Director', 'writer' => 'Writer'];

    /**
     * @return People
     */
    public function present(MediaItem $item): array
    {
        $people = $item->people;

        $cast = $people->where('kind', 'actor')->take(self::MAX_CAST)->map(fn (MediaItemPerson $person): array => [
            'name' => $person->name,
            'role' => $person->role,
            'initials' => Formats::initials($person->name),
        ]);

        $crew = [];

        foreach (self::JOBS as $kind => $job) {
            foreach ($people->where('kind', $kind) as $person) {
                $crew[] = ['name' => $person->name, 'job' => $job, 'initials' => Formats::initials($person->name)];
            }
        }

        return ['cast' => array_values($cast->all()), 'crew' => $crew];
    }
}

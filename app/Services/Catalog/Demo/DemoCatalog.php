<?php

namespace App\Services\Catalog\Demo;

use App\Enums\LibraryType;
use App\Enums\MediaServerType;
use App\Enums\MinimumRole;
use App\Models\Library;
use App\Models\MediaServer;
use App\Services\Sync\TotalSizes;
use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Random\Engine\Mt19937;
use Random\Randomizer;

/**
 * A fictional catalog on two made-up servers ("Demo Server", "Attic Server"), written straight into the
 * index with bulk inserts, so library pages can be built, screenshotted and measured without Plex. Rows get
 * explicit IDs so children can point at their parents without reading them back. The servers' address is
 * never contacted and items have no artwork (the UI shows placeholders).
 */
final class DemoCatalog
{
    public const string BASE_URL = 'http://demo.invalid';

    private const string DATE_TIME = 'Y-m-d H:i:s';

    /**
     * Buffered rows are written once a table holds this many.
     */
    private const int FLUSH_AT = 4000;

    /**
     * Bind parameters per INSERT statement, below SQLite's limit of 32,766.
     */
    private const int PARAMETERS_PER_INSERT = 20000;

    private const array TABLES = ['media_items', 'media_item_external_ids', 'media_item_tags', 'media_item_people', 'media_versions', 'media_parts', 'media_streams'];

    private const array LANGUAGES = [
        'eng' => ['en', 'English'], 'fra' => ['fr', 'French'], 'deu' => ['de', 'German'], 'spa' => ['es', 'Spanish'],
        'ita' => ['it', 'Italian'], 'jpn' => ['ja', 'Japanese'], 'kor' => ['ko', 'Korean'], 'swe' => ['sv', 'Swedish'],
        'dan' => ['da', 'Danish'], 'nld' => ['nl', 'Dutch'], 'nor' => ['no', 'Norwegian'],
    ];

    private DemoWords $words;

    /**
     * @var array<string, int>
     */
    private array $nextId = [];

    /**
     * @var array<string, list<array<string, mixed>>>
     */
    private array $rows = [];

    /**
     * @var array<int, int> library id => last rating key
     */
    private array $ratingKeys = [];

    private CarbonImmutable $now;

    /**
     * @var (Closure(string): void)|null
     */
    private ?Closure $progress = null;

    public function __construct(int $seed = 4242)
    {
        $this->words = new DemoWords(new Randomizer(new Mt19937($seed)));
    }

    /**
     * Whether demo servers exist already.
     */
    public static function exists(): bool
    {
        return MediaServer::query()->where('base_url', self::BASE_URL)->exists();
    }

    /**
     * Delete the demo servers; their libraries and everything indexed from them go with them.
     */
    public static function delete(): void
    {
        foreach (MediaServer::query()->where('base_url', self::BASE_URL)->get() as $server) {
            foreach ($server->libraries()->pluck('id') as $libraryId) {
                DB::table('media_items')->where('library_id', $libraryId)->delete();
            }

            $server->delete();
        }
    }

    /**
     * @param  (Closure(string): void)|null  $progress  told what is being written
     * @return array<string, int> rows written per table
     */
    public function build(int $movies, int $shows, int $artists, ?Closure $progress = null): array
    {
        $this->progress = $progress;
        $this->now = CarbonImmutable::instance(Date::now())->utc()->startOfSecond();

        foreach (self::TABLES as $table) {
            $this->nextId[$table] = (int) DB::table($table)->max('id') + 1;
            $this->rows[$table] = [];
        }

        $counts = array_fill_keys(self::TABLES, 0);
        $before = $this->nextId;

        $servers = [$this->server('Demo Server', 'omniscient-demo-server'), $this->server('Attic Server', 'omniscient-demo-attic')];
        $libraries = [];

        foreach ($servers as $index => $server) {
            $libraries[$index] = [
                'movie' => $this->library($server, '1', 'Movies', LibraryType::Movie),
                'show' => $this->library($server, '2', 'TV Shows', LibraryType::Show),
                'music' => $this->library($server, '3', 'Music', LibraryType::Music),
            ];
        }

        $this->say("Writing {$movies} movies");
        $this->movies($movies, $libraries[0]['movie'], $libraries[1]['movie']);
        $this->say("Writing {$shows} shows");
        $this->spread($shows, fn (Library $library) => $this->show($library), $libraries[0]['show'], $libraries[1]['show']);
        $this->say("Writing {$artists} artists");
        $this->spread($artists, fn (Library $library) => $this->artist($library), $libraries[0]['music'], $libraries[1]['music']);
        $this->compilations($libraries[0]['music']);
        $this->flush(force: true);
        $this->say('Adding up file sizes');

        foreach ($libraries as $byType) {
            foreach ($byType as $library) {
                $this->finish($library);
            }
        }

        $this->fixSequences();

        foreach (self::TABLES as $table) {
            $counts[$table] = $this->nextId[$table] - $before[$table];
        }

        return $counts;
    }

    private function server(string $name, string $identifier): MediaServer
    {
        return MediaServer::query()->create([
            'type' => MediaServerType::Plex,
            'identifier' => $identifier,
            'name' => $name,
            'base_url' => self::BASE_URL,
            'access_token' => 'demo-token-never-used',
            'version' => '1.42.2.10156-demo',
            'platform' => 'Demo',
            'owned' => true,
            'last_seen_at' => $this->now,
        ]);
    }

    private function library(MediaServer $server, string $key, string $title, LibraryType $type): Library
    {
        $library = new Library([
            'key' => $key,
            'uuid' => $this->words->uuid(),
            'title' => $title,
            'type' => $type,
            'sync_enabled' => true,
            'minimum_role' => MinimumRole::Guest,
        ]);
        $library->mediaServer()->associate($server);
        $library->save();
        $this->ratingKeys[$library->id] = 1000;

        return $library;
    }

    /**
     * Add up the file sizes as a sync does and record the library as synced.
     */
    private function finish(Library $library): void
    {
        (new TotalSizes)->refresh($library);
        $counts = [];

        foreach (DB::table('media_items')->where('library_id', $library->id)->groupBy('type')->select('type')->selectRaw('count(*) as aggregate')->get() as $row) {
            /** @var object{type: string, aggregate: int|string} $row */
            $counts[$row->type] = (int) $row->aggregate;
        }

        $library->forceFill([
            'last_synced_at' => $this->now->subMinutes(4),
            'last_full_synced_at' => $this->now->subMinutes(4),
            'item_counts' => $counts,
        ])->save();
    }

    /**
     * About 10% of movies are on both servers with the same merge key; the rest are on one of them.
     */
    private function movies(int $count, Library $demo, Library $attic): void
    {
        for ($i = 0; $i < $count; $i++) {
            $roll = $this->words->int(1, 100);
            $matched = ! $this->words->chance(0.02);
            $tmdb = 100000 + $i;
            $template = $this->movieTemplate($matched ? $tmdb : null);

            if ($roll <= 10) {
                $this->movie($demo, $template);
                $this->movie($attic, $template);
            } elseif ($roll <= 35) {
                $this->movie($attic, $template);
            } else {
                $this->movie($demo, $template);
            }

            $this->flush();
        }
    }

    /**
     * @param  Closure(Library): void  $make
     */
    private function spread(int $count, Closure $make, Library $demo, Library $attic): void
    {
        for ($i = 0; $i < $count; $i++) {
            $make($this->words->chance(0.7) ? $demo : $attic);
            $this->flush();
        }
    }

    /**
     * The parts of a movie both servers share: title, year, IDs and metadata.
     *
     * @return array<string, mixed>
     */
    private function movieTemplate(?int $tmdb): array
    {
        $title = $this->words->title();
        $year = $this->year();

        return [
            'title' => $title,
            'year' => $year,
            'tmdb' => $tmdb,
            'imdb' => $tmdb === null ? null : 'tt'.str_pad((string) ($tmdb * 7 % 9999999), 7, '0', STR_PAD_LEFT),
            'content_rating' => $this->words->chance(0.9) ? $this->words->pick(['G', 'PG', 'PG-13', 'R', 'NC-17', 'Not Rated']) : null,
            'studio' => $this->words->pick(DemoWords::STUDIOS),
            'duration' => $this->words->int(78, 185) * 60000 + $this->words->int(0, 59999),
            'rating' => $this->words->int(30, 95) / 10,
            'released' => sprintf('%04d-%02d-%02d', $year, $this->words->int(1, 12), $this->words->int(1, 28)),
            'genres' => $this->words->some(DemoWords::MOVIE_GENRES, 1, 3),
            'collection' => $this->words->chance(0.15) ? $this->words->pick(DemoWords::NOUNS).' Collection' : null,
            'summary' => $this->words->summary(),
        ];
    }

    /**
     * @param  array<string, mixed>  $template
     */
    private function movie(Library $library, array $template): void
    {
        /** @var int|null $tmdb */
        $tmdb = $template['tmdb'];
        /** @var string $title */
        $title = $template['title'];
        /** @var int $duration */
        $duration = $template['duration'];
        /** @var list<string> $genres */
        $genres = $template['genres'];

        $id = $this->item($library, [
            'type' => 'movie',
            'guid' => $tmdb === null ? null : 'plex://movie/'.$this->words->hex(24),
            'merge_key' => $tmdb === null ? null : "movie:tmdb:{$tmdb}",
            'title' => $title,
            'title_sort' => DemoWords::sortTitle($title),
            'year' => $template['year'],
            'summary' => $template['summary'],
            'content_rating' => $template['content_rating'],
            'studio' => $template['studio'],
            'originally_available_at' => $template['released'],
            'duration' => $duration,
            'audience_rating' => $template['rating'],
        ]);

        if ($tmdb !== null) {
            $this->externalId($id, 'tmdb', (string) $tmdb);
            $this->externalId($id, 'imdb', (string) $template['imdb']);
        }

        $this->tags($id, 'genre', $genres);

        if (is_string($template['collection'])) {
            $this->tags($id, 'collection', [$template['collection']]);
        }

        $this->people($id);

        $versions = $this->words->chance(0.15) ? 2 : 1;

        for ($v = 0; $v < $versions; $v++) {
            $this->videoVersion($id, $title, $duration, movie: true);
        }
    }

    private function show(Library $library): void
    {
        $title = $this->words->title();
        $year = $this->year();
        $matched = ! $this->words->chance(0.03);
        $tmdb = $this->words->int(10000, 999999);
        $mergeKey = $matched ? "show:tmdb:{$tmdb}" : null;
        $genres = $this->words->some(DemoWords::TV_GENRES, 1, 3);
        $contentRating = $this->words->pick(['TV-Y7', 'TV-G', 'TV-PG', 'TV-14', 'TV-MA']);
        $seasons = $this->words->int(1, 6);
        $episodesPerSeason = [];

        for ($s = 1; $s <= $seasons; $s++) {
            $episodesPerSeason[$s] = $this->words->int(6, 12);
        }

        $showKey = $this->nextRatingKey($library);
        $showId = $this->item($library, [
            'rating_key' => $showKey,
            'type' => 'show',
            'guid' => $matched ? 'plex://show/'.$this->words->hex(24) : null,
            'merge_key' => $mergeKey,
            'title' => $title,
            'title_sort' => DemoWords::sortTitle($title),
            'year' => $year,
            'summary' => $this->words->summary(),
            'content_rating' => $contentRating,
            'studio' => $this->words->pick(DemoWords::NETWORKS),
            'originally_available_at' => sprintf('%04d-%02d-%02d', $year, $this->words->int(1, 12), $this->words->int(1, 28)),
            'leaf_count' => array_sum($episodesPerSeason),
            'child_count' => $seasons,
            'audience_rating' => $this->words->int(40, 95) / 10,
        ]);

        if ($matched) {
            $this->externalId($showId, 'tmdb', (string) $tmdb);
            $this->externalId($showId, 'tvdb', (string) ($tmdb + 70000));
        }

        $this->tags($showId, 'genre', $genres);
        $this->people($showId);
        $added = $this->addedAt();
        $directors = array_map(fn (): string => $this->words->person(), range(1, $this->words->int(2, 4)));
        $writers = array_map(fn (): string => $this->words->person(), range(1, $this->words->int(2, 3)));

        foreach ($episodesPerSeason as $season => $episodes) {
            $seasonKey = $this->nextRatingKey($library);
            $seasonYear = min(2026, $year + $season - 1);
            $this->item($library, [
                'rating_key' => $seasonKey,
                'type' => 'season',
                'parent_rating_key' => $showKey,
                'merge_key' => $mergeKey === null ? null : "{$mergeKey}:s{$season}",
                'title' => "Season {$season}",
                'parent_title' => $title,
                'year' => $seasonYear,
                'index' => $season,
                'parent_index' => null,
                'leaf_count' => $episodes,
                'plex_added_at' => $added,
            ]);

            for ($e = 1; $e <= $episodes; $e++) {
                $duration = $this->words->int(20, 62) * 60000;
                $episodeTitle = $this->words->chance(0.5) ? 'The '.$this->words->pick(DemoWords::NOUNS) : $this->words->pick(DemoWords::ADJECTIVES).' '.$this->words->pick(DemoWords::NOUNS);
                $episodeId = $this->item($library, [
                    'type' => 'episode',
                    'parent_rating_key' => $seasonKey,
                    'grandparent_rating_key' => $showKey,
                    'guid' => $matched ? 'plex://episode/'.$this->words->hex(24) : null,
                    'merge_key' => $mergeKey === null ? null : "{$mergeKey}:s{$season}e{$e}",
                    'title' => $episodeTitle,
                    'title_sort' => DemoWords::sortTitle($episodeTitle),
                    'parent_title' => "Season {$season}",
                    'grandparent_title' => $title,
                    'year' => $seasonYear,
                    'index' => $e,
                    'parent_index' => $season,
                    'summary' => $this->words->summary(),
                    'content_rating' => $contentRating,
                    'originally_available_at' => sprintf('%04d-%02d-%02d', $seasonYear, $this->words->int(1, 12), $this->words->int(1, 28)),
                    'duration' => $duration,
                    'audience_rating' => $this->words->int(50, 95) / 10,
                    'plex_added_at' => $added,
                ]);

                $this->episodePeople($episodeId, $directors, $writers);
                $this->videoVersion(
                    $episodeId,
                    sprintf('%s - S%02dE%02d - %s', $title, $season, $e, $episodeTitle),
                    $duration,
                    movie: false,
                    folder: sprintf('/data/tv/%s/Season %02d', $title, $season),
                );
            }
        }
    }

    private function artist(Library $library, ?string $name = null): void
    {
        $name ??= $this->words->band();
        $matched = ! $this->words->chance(0.03);
        $mbid = $this->words->uuid();
        $albums = $this->words->int(1, 5);
        $artistKey = $this->nextRatingKey($library);
        $genres = $this->words->some(DemoWords::MUSIC_GENRES, 1, 2);
        $styles = $this->words->some(DemoWords::MUSIC_STYLES, 1, 4);
        $tracksPerAlbum = [];

        for ($a = 0; $a < $albums; $a++) {
            $tracksPerAlbum[] = $this->words->int(8, 14);
        }

        $artistId = $this->item($library, [
            'rating_key' => $artistKey,
            'type' => 'artist',
            'guid' => $matched ? 'plex://artist/'.$this->words->hex(24) : null,
            'merge_key' => $matched ? "artist:mbid:{$mbid}" : null,
            'title' => $name,
            'title_sort' => DemoWords::sortTitle($name),
            'summary' => $this->words->summary(),
            'leaf_count' => array_sum($tracksPerAlbum),
            'child_count' => $albums,
        ]);

        if ($matched) {
            $this->externalId($artistId, 'mbid', $mbid);
        }

        $this->tags($artistId, 'genre', $genres);
        $this->tags($artistId, 'style', $styles);
        $this->tags($artistId, 'country', $this->words->chance(0.9) ? [$this->words->pick(DemoWords::COUNTRIES)] : []);

        foreach ($tracksPerAlbum as $tracks) {
            $this->album($library, $artistKey, $name, $tracks, $genres, $styles, $matched, featuring: $this->words->chance(0.15));
        }
    }

    /**
     * "Various Artists" with a few compilations whose every track has its own artist.
     */
    private function compilations(Library $library): void
    {
        $artistKey = $this->nextRatingKey($library);
        $albums = 3;
        $this->item($library, [
            'rating_key' => $artistKey,
            'type' => 'artist',
            'title' => 'Various Artists',
            'leaf_count' => $albums * 12,
            'child_count' => $albums,
        ]);

        for ($a = 0; $a < $albums; $a++) {
            $this->album($library, $artistKey, 'Various Artists', 12, ['Pop'], ['Synthpop', 'Dream Pop'], matched: true, featuring: false, compilation: true);
        }
    }

    /**
     * An album with its release type, styles (some of the artist's) and moods, and its tracks: each with one
     * file whose audio stream has the album's format (lossless in 16/44.1 or 24/96, lossy without a bit depth)
     * and, mostly, loudness and gains; some tracks have their own moods and a Last.fm listener count.
     *
     * @param  list<string>  $genres
     * @param  list<string>  $styles
     */
    private function album(Library $library, string $artistKey, string $artist, int $tracks, array $genres, array $styles, bool $matched, bool $featuring, bool $compilation = false): void
    {
        $title = $this->words->pick(DemoWords::ADJECTIVES).' '.$this->words->pick(DemoWords::NOUNS);
        $year = $this->year();
        $mbid = $this->words->uuid();
        $albumKey = $this->nextRatingKey($library);
        $mergeKey = $matched ? "album:mbid:{$mbid}" : null;
        $discs = $tracks >= 12 && $this->words->chance(0.2) ? 2 : 1;
        $codec = $this->words->weighted(['flac' => 45, 'alac' => 8, 'mp3' => 25, 'aac' => 12, 'opus' => 3, 'vorbis' => 2, 'pcm' => 3, 'dsd_lsbf' => 1, 'ape' => 1]);
        $hiRes = $codec === 'flac' && $this->words->chance(0.2);
        $added = $this->addedAt();
        $analysed = $this->words->chance(0.85);
        $albumLoudness = $this->words->int(-160, -55) / 10;
        $albumPeak = $this->words->int(950, 1100) / 1000;

        $albumId = $this->item($library, [
            'rating_key' => $albumKey,
            'type' => 'album',
            'parent_rating_key' => $artistKey,
            'guid' => $matched ? 'plex://album/'.$this->words->hex(24) : null,
            'merge_key' => $mergeKey,
            'title' => $title,
            'parent_title' => $artist,
            'year' => $year,
            'summary' => $this->words->summary(),
            'studio' => $this->words->pick(DemoWords::LABELS),
            'originally_available_at' => sprintf('%04d-%02d-%02d', $year, $this->words->int(1, 12), $this->words->int(1, 28)),
            'leaf_count' => $tracks,
            'plex_added_at' => $added,
        ]);

        if ($matched) {
            $this->externalId($albumId, 'mbid', $mbid);
        }

        $this->tags($albumId, 'genre', $genres);
        $this->tags($albumId, 'style', $this->words->some($styles, 1, count($styles)));
        $this->tags($albumId, 'mood', $this->words->some(DemoWords::MOODS, 2, 5));
        $this->tags($albumId, 'format', [$compilation ? 'Compilation' : $this->words->weighted(['Album' => 75, 'EP' => 15, 'Single' => 10])]);
        $this->tags($albumId, 'subformat', $this->words->chance(0.15) ? [$this->words->pick(['Live', 'Remix', 'Demo', 'Mixtape'])] : []);
        $perDisc = (int) ceil($tracks / $discs);

        for ($t = 0; $t < $tracks; $t++) {
            $disc = intdiv($t, $perDisc) + 1;
            $index = $t % $perDisc + 1;
            $trackTitle = $this->words->chance(0.7) ? $this->words->pick(DemoWords::ADJECTIVES).' '.$this->words->pick(DemoWords::NOUNS) : $this->words->pick(DemoWords::NOUNS).' '.$this->words->pick(['Song', 'Waltz', 'Interlude', 'Reprise', 'Lullaby', 'Overture']);
            $trackArtist = match (true) {
                $compilation => $this->words->band(),
                $featuring && $this->words->chance(0.4) => "{$artist} feat. ".$this->words->person(),
                default => null,
            };
            $duration = $this->words->int(95, 420) * 1000 + $this->words->int(0, 999);
            $bitrate = match ($codec) {
                'flac' => $hiRes ? $this->words->int(2200, 4600) : $this->words->int(700, 1100),
                'alac' => $this->words->int(700, 1100),
                'pcm', 'dsd_lsbf' => $codec === 'pcm' ? 1411 : 5645,
                'ape' => $this->words->int(600, 950),
                'mp3' => (int) $this->words->pick([128, 192, 256, 320]),
                'aac' => 256,
                default => 160,
            };
            $trackId = $this->item($library, [
                'type' => 'track',
                'parent_rating_key' => $albumKey,
                'grandparent_rating_key' => $artistKey,
                'guid' => $matched ? 'plex://track/'.$this->words->hex(24) : null,
                'merge_key' => $mergeKey === null ? null : "{$mergeKey}:d{$disc}t{$index}",
                'title' => $trackTitle,
                'original_title' => $trackArtist,
                'parent_title' => $title,
                'grandparent_title' => $artist,
                'index' => $index,
                'parent_index' => $disc,
                'duration' => $duration,
                'rating_count' => $matched && $this->words->chance(0.6) ? $this->words->int(40, 250_000) : null,
                'plex_added_at' => $added,
            ]);

            if ($this->words->chance(0.3)) {
                $this->tags($trackId, 'mood', $this->words->some(DemoWords::MOODS, 1, 2));
            }

            $container = match ($codec) {
                'alac', 'aac' => 'm4a',
                'opus', 'vorbis' => 'ogg',
                'pcm' => 'wav',
                'dsd_lsbf' => 'dsf',
                default => $codec,
            };
            $versionId = $this->version($trackId, [
                'audio_codec' => $codec,
                'audio_channels' => 2,
                'bitrate' => $bitrate,
                'container' => $container,
                'duration' => $duration,
            ]);
            $this->part($versionId, $trackId, sprintf('/music/%s/%s/%02d - %s.%s', $artist, $title, $index, $trackTitle, $container), (int) ($bitrate * 125 * $duration / 1000), $container, $duration);
            $loudness = $albumLoudness + $this->words->int(-15, 15) / 10;
            $this->stream($versionId, 2, [
                'codec' => $codec,
                'channels' => 2,
                'is_default' => true,
                'bitrate' => $bitrate,
                'sampling_rate' => match ($codec) {
                    'dsd_lsbf' => 2_822_400,
                    'opus' => 48_000,
                    default => $hiRes ? 96_000 : 44_100,
                },
                'bit_depth' => match ($codec) {
                    'flac', 'alac', 'pcm', 'ape' => $hiRes ? 24 : 16,
                    default => null,
                },
                'audio_channel_layout' => 'stereo',
                ...$analysed ? [
                    'loudness' => round($loudness, 2),
                    'loudness_range' => $this->words->int(25, 140) / 10,
                    // ReplayGain-style gains towards a -14 LUFS target.
                    'gain' => round(-14 - $loudness, 2),
                    'album_gain' => round(-14 - $albumLoudness, 2),
                    'peak' => min($albumPeak, $this->words->int(700, 1050) / 1000),
                    'album_peak' => $albumPeak,
                ] : [],
            ]);
        }
    }

    /**
     * One version of a movie or episode with its file and streams. Files are named after `$title`, in `$folder`
     * (default: the movie's own folder).
     */
    private function videoVersion(int $itemId, string $title, int $duration, bool $movie, ?string $folder = null): void
    {
        $resolution = $movie
            ? $this->words->weighted(['4k' => 20, '1080' => 50, '720' => 14, '576' => 3, '480' => 5, 'sd' => 8])
            : $this->words->weighted(['4k' => 5, '1080' => 60, '720' => 25, '480' => 4, 'sd' => 6]);
        [$width, $height] = match ($resolution) {
            '4k' => [3840, $this->words->chance(0.5) ? 1606 : 2160],
            '1080' => [1920, $this->words->chance(0.4) ? 800 : 1080],
            '720' => [1280, 720],
            '576' => [720, 576],
            '480' => [720, 480],
            default => [640, 360],
        };
        $videoCodec = match ($resolution) {
            '4k' => $this->words->weighted(['hevc' => 80, 'av1' => 15, 'h264' => 5]),
            '1080' => $this->words->weighted(['h264' => 55, 'hevc' => 40, 'av1' => 3, 'vc1' => 2]),
            '720' => $this->words->weighted(['h264' => 90, 'hevc' => 10]),
            default => $this->words->weighted(['mpeg4' => 40, 'h264' => 40, 'mpeg2video' => 20]),
        };
        $hdr = match (true) {
            $resolution === '4k' => $this->words->weighted(['dolby_vision' => 30, 'hdr10' => 35, 'hdr10_plus' => 10, 'hlg' => 5, 'sdr' => 20]),
            $resolution === '1080' && $videoCodec !== 'h264' => $this->words->weighted(['hdr10' => 10, 'sdr' => 90]),
            default => 'sdr',
        };
        $hdr = $hdr === 'sdr' ? null : $hdr;
        $audioCodec = $resolution === '4k'
            ? $this->words->weighted(['truehd' => 45, 'eac3' => 25, 'dca' => 20, 'ac3' => 10])
            : $this->words->weighted(['eac3' => 25, 'ac3' => 25, 'dca' => 10, 'aac' => 30, 'flac' => 5, 'opus' => 5]);
        $channels = (int) $this->words->weighted(in_array($audioCodec, ['truehd', 'dca'], true) ? ['8' => 60, '6' => 40] : ['6' => 55, '2' => 40, '8' => 5]);
        $bitrate = match ($resolution) {
            '4k' => $this->words->int(30000, 80000),
            '1080' => $this->words->int(6000, 30000),
            '720' => $this->words->int(2500, 8000),
            default => $this->words->int(800, 2500),
        };
        $container = $resolution === 'sd' && $videoCodec === 'mpeg4' ? 'avi' : $this->words->weighted(['mkv' => 78, 'mp4' => 20, 'm2ts' => 2]);
        $profile = $videoCodec === 'hevc' ? 'main 10' : ($videoCodec === 'h264' ? 'high' : null);

        $versionId = $this->version($itemId, [
            'video_resolution' => $resolution,
            'width' => $width,
            'height' => $height,
            'video_codec' => $videoCodec,
            'video_profile' => $profile,
            'video_frame_rate' => $movie ? '24p' : $this->words->pick(['24p', 'PAL', 'NTSC']),
            'hdr' => $hdr,
            'audio_codec' => $audioCodec,
            'audio_channels' => $channels,
            'audio_profile' => $audioCodec === 'dca' ? 'ma' : null,
            'bitrate' => $bitrate,
            'container' => $container,
            'duration' => $duration,
        ]);

        $size = (int) ($bitrate * 125 * $duration / 1000);
        $folder ??= "/data/movies/{$title}";

        if ($movie && $this->words->chance(0.02)) {
            $this->part($versionId, $itemId, "{$folder}/{$title} - part1.{$container}", intdiv($size, 2), $container, intdiv($duration, 2));
            $this->part($versionId, $itemId, "{$folder}/{$title} - part2.{$container}", $size - intdiv($size, 2), $container, $duration - intdiv($duration, 2));
        } else {
            $this->part($versionId, $itemId, "{$folder}/{$title} ({$resolution}).{$container}", $size, $container, $duration);
        }

        $this->streams($versionId, $resolution, $videoCodec, $hdr, $profile, $bitrate, $audioCodec, $channels, $movie);
    }

    private function streams(int $versionId, string $resolution, string $videoCodec, ?string $hdr, ?string $profile, int $bitrate, string $audioCodec, int $channels, bool $movie): void
    {
        $label = ($resolution === 'sd' ? 'SD' : ($resolution === '4k' ? '4K' : "{$resolution}p"))
            .match ($hdr) {
                'dolby_vision' => ' DoVi/HDR10',
                'hdr10_plus' => ' HDR10+',
                'hdr10' => ' HDR10',
                'hlg' => ' HLG',
                default => '',
            };
        $codecName = strtoupper($videoCodec === 'h264' ? 'h.264' : $videoCodec);
        $this->stream($versionId, 1, [
            'codec' => $videoCodec,
            'display_title' => $label,
            'extended_display_title' => "{$label} ({$codecName}".($profile !== null ? ' '.ucwords($profile) : '').')',
            'profile' => $profile,
            'bitrate' => max($bitrate - 1000, intdiv($bitrate, 2)),
            'is_default' => true,
        ]);

        $channelLabel = match ($channels) {
            8 => '7.1',
            6 => '5.1',
            default => 'Stereo',
        };
        $audioName = match ($audioCodec) {
            'truehd' => 'TrueHD',
            'eac3' => 'EAC3',
            'dca' => 'DTS-HD MA',
            default => strtoupper($audioCodec),
        };
        $atmos = in_array($audioCodec, ['truehd', 'eac3'], true) && $channels === 8 && $this->words->chance(0.5) ? ' Atmos' : '';
        $languages = [$this->words->chance(0.75) ? 'eng' : $this->words->pick(array_keys(self::LANGUAGES))];

        if ($this->words->chance($movie ? 0.5 : 0.2)) {
            $languages = array_values(array_unique([...$languages, ...$this->words->some(array_keys(self::LANGUAGES), 1, 2)]));
        }

        foreach ($languages as $position => $code) {
            $this->stream($versionId, 2, [
                'codec' => $audioCodec,
                'channels' => $channels,
                'language_code' => $code,
                'language_tag' => self::LANGUAGES[$code][0],
                'language' => self::LANGUAGES[$code][1],
                'display_title' => self::LANGUAGES[$code][1]." ({$audioName} {$channelLabel})",
                'extended_display_title' => self::LANGUAGES[$code][1]." ({$audioName}{$atmos} {$channelLabel})",
                'bitrate' => $channels === 8 ? 4000 : 640,
                'is_default' => $position === 0,
            ]);
        }

        if ($movie && $this->words->chance(0.1)) {
            $this->stream($versionId, 2, [
                'codec' => 'ac3',
                'channels' => 2,
                'language_code' => 'eng',
                'language_tag' => 'en',
                'language' => 'English',
                'title' => "Director's Commentary",
                'display_title' => 'English (AC3 Stereo)',
                'extended_display_title' => "Director's Commentary (English AC3 Stereo)",
                'bitrate' => 192,
            ]);
        }

        // A few files carry a track without a language tag (Plex then sends no language at all).
        if ($this->words->chance(0.03)) {
            $this->stream($versionId, 2, [
                'codec' => 'ac3',
                'channels' => 2,
                'display_title' => 'Unknown (AC3 Stereo)',
                'extended_display_title' => 'Unknown (AC3 Stereo)',
                'bitrate' => 192,
            ]);
        }

        if ($this->words->chance(0.05)) {
            $this->stream($versionId, 3, ['codec' => 'srt', 'display_title' => 'Unknown (SRT External)', 'extended_display_title' => 'Unknown', 'is_external' => true]);
        }

        $subtitles = $this->words->int(0, $movie ? 6 : 3);

        for ($s = 0; $s < $subtitles; $s++) {
            $code = $s === 0 ? 'eng' : $this->words->pick(array_keys(self::LANGUAGES));
            $external = $this->words->chance(0.2);
            $forced = $s === 0 && $this->words->chance(0.15);
            $sdh = ! $forced && $code === 'eng' && $this->words->chance(0.3);
            $codec = $external ? $this->words->pick(['srt', 'ass']) : $this->words->pick(['srt', 'pgs', 'ass', 'vobsub']);
            $title = match (true) {
                $forced => 'Forced',
                $sdh => 'SDH',
                default => null,
            };
            $this->stream($versionId, 3, [
                'codec' => $codec,
                'language_code' => $code,
                'language_tag' => self::LANGUAGES[$code][0],
                'language' => self::LANGUAGES[$code][1],
                'title' => $title,
                'display_title' => self::LANGUAGES[$code][1].($forced ? ' Forced' : '').($sdh ? ' SDH' : '').' ('.strtoupper($codec).($external ? ' External' : '').')',
                'extended_display_title' => self::LANGUAGES[$code][1].($title !== null ? " ({$title})" : ''),
                'is_external' => $external,
                'is_forced' => $forced,
                'is_hearing_impaired' => $sdh,
                'is_default' => $forced,
            ]);
        }
    }

    /**
     * @param  array<string, mixed>  $values
     */
    private function item(Library $library, array $values): int
    {
        $id = $this->nextId['media_items']++;
        $ratingKey = $values['rating_key'] ?? $this->nextRatingKey($library);
        $added = $values['plex_added_at'] ?? $this->addedAt();

        $this->rows['media_items'][] = [
            'id' => $id,
            'library_id' => $library->id,
            'rating_key' => $ratingKey,
            'type' => $values['type'],
            'parent_rating_key' => $values['parent_rating_key'] ?? null,
            'grandparent_rating_key' => $values['grandparent_rating_key'] ?? null,
            'guid' => $values['guid'] ?? "local://{$ratingKey}",
            'merge_key' => $values['merge_key'] ?? null,
            'title' => $values['title'],
            'title_sort' => $values['title_sort'] ?? null,
            'original_title' => $values['original_title'] ?? null,
            'parent_title' => $values['parent_title'] ?? null,
            'grandparent_title' => $values['grandparent_title'] ?? null,
            'year' => $values['year'] ?? null,
            'index' => $values['index'] ?? null,
            'parent_index' => $values['parent_index'] ?? null,
            'summary' => $values['summary'] ?? null,
            'content_rating' => $values['content_rating'] ?? null,
            'studio' => $values['studio'] ?? null,
            'originally_available_at' => $values['originally_available_at'] ?? null,
            'duration' => $values['duration'] ?? null,
            'leaf_count' => $values['leaf_count'] ?? null,
            'child_count' => $values['child_count'] ?? null,
            'audience_rating' => $values['audience_rating'] ?? null,
            'rating_count' => $values['rating_count'] ?? null,
            'thumb' => null,
            'art' => null,
            'plex_added_at' => $added,
            'plex_updated_at' => $added,
            'details_synced_at' => $this->now->format(self::DATE_TIME),
            'needs_details' => false,
            'last_seen_run_id' => null,
            'created_at' => $this->now->format(self::DATE_TIME),
            'updated_at' => $this->now->format(self::DATE_TIME),
        ];

        return $id;
    }

    private function externalId(int $itemId, string $provider, string $value): void
    {
        $this->rows['media_item_external_ids'][] = ['id' => $this->nextId['media_item_external_ids']++, 'media_item_id' => $itemId, 'provider' => $provider, 'value' => $value];
    }

    /**
     * @param  list<string>  $values
     */
    private function tags(int $itemId, string $kind, array $values): void
    {
        foreach ($values as $value) {
            $this->rows['media_item_tags'][] = ['id' => $this->nextId['media_item_tags']++, 'media_item_id' => $itemId, 'kind' => $kind, 'value' => $value];
        }
    }

    /**
     * Three to twelve people: a director, one or two writers and the cast.
     */
    private function people(int $itemId): void
    {
        $total = $this->words->int(3, 12);
        $writers = $this->words->int(1, 2);
        $people = [['director', null], ...array_fill(0, $writers, ['writer', null])];

        for ($a = count($people); $a < $total; $a++) {
            $people[] = ['actor', $this->words->pick(DemoWords::FIRST_NAMES).' '.$this->words->pick(['the Elder', 'Voss', 'of '.$this->words->pick(DemoWords::PLACES), 'Quill'])];
        }

        $positions = [];

        foreach ($people as [$kind, $role]) {
            $positions[$kind] = ($positions[$kind] ?? -1) + 1;
            $this->rows['media_item_people'][] = [
                'id' => $this->nextId['media_item_people']++,
                'media_item_id' => $itemId,
                'kind' => $kind,
                'name' => $this->words->person(),
                'role' => $role,
                'thumb' => null,
                'position' => $positions[$kind],
            ];
        }
    }

    /**
     * An episode's own credits, as Plex lists them: a director and a writer from the show's crew, sometimes a
     * second writer and a guest star.
     *
     * @param  non-empty-list<string>  $directors
     * @param  non-empty-list<string>  $writers
     */
    private function episodePeople(int $episodeId, array $directors, array $writers): void
    {
        $people = [['director', $this->words->pick($directors), null], ['writer', $this->words->pick($writers), null]];

        if ($this->words->chance(0.2)) {
            $people[] = ['writer', $this->words->person(), null];
        }

        if ($this->words->chance(0.3)) {
            $people[] = ['actor', $this->words->person(), $this->words->pick(DemoWords::FIRST_NAMES)];
        }

        $positions = [];

        foreach ($people as [$kind, $name, $role]) {
            $positions[$kind] = ($positions[$kind] ?? -1) + 1;
            $this->rows['media_item_people'][] = [
                'id' => $this->nextId['media_item_people']++,
                'media_item_id' => $episodeId,
                'kind' => $kind,
                'name' => $name,
                'role' => $role,
                'thumb' => null,
                'position' => $positions[$kind],
            ];
        }
    }

    /**
     * @param  array<string, mixed>  $values
     */
    private function version(int $itemId, array $values): int
    {
        $id = $this->nextId['media_versions']++;
        $this->rows['media_versions'][] = [
            'id' => $id,
            'media_item_id' => $itemId,
            'plex_media_id' => $id,
            'video_resolution' => $values['video_resolution'] ?? null,
            'width' => $values['width'] ?? null,
            'height' => $values['height'] ?? null,
            'video_codec' => $values['video_codec'] ?? null,
            'video_profile' => $values['video_profile'] ?? null,
            'video_frame_rate' => $values['video_frame_rate'] ?? null,
            'hdr' => $values['hdr'] ?? null,
            'audio_codec' => $values['audio_codec'] ?? null,
            'audio_channels' => $values['audio_channels'] ?? null,
            'audio_profile' => $values['audio_profile'] ?? null,
            'bitrate' => $values['bitrate'] ?? null,
            'container' => $values['container'] ?? null,
            'duration' => $values['duration'] ?? null,
        ];

        return $id;
    }

    private function part(int $versionId, int $itemId, string $file, int $size, string $container, int $duration): void
    {
        $id = $this->nextId['media_parts']++;
        $this->rows['media_parts'][] = [
            'id' => $id,
            'media_version_id' => $versionId,
            'media_item_id' => $itemId,
            'plex_part_id' => $id,
            'file' => $file,
            'size' => $size,
            'container' => $container,
            'duration' => $duration,
        ];
    }

    /**
     * @param  array<string, mixed>  $values
     */
    private function stream(int $versionId, int $type, array $values): void
    {
        $this->rows['media_streams'][] = [
            'id' => $this->nextId['media_streams']++,
            'media_version_id' => $versionId,
            'stream_type' => $type,
            'codec' => $values['codec'] ?? null,
            'language_code' => $values['language_code'] ?? null,
            'language_tag' => $values['language_tag'] ?? null,
            'channels' => $values['channels'] ?? null,
            'is_default' => $values['is_default'] ?? false,
            'is_external' => $values['is_external'] ?? false,
            'display_title' => $values['display_title'] ?? null,
            'title' => $values['title'] ?? null,
            'extended_display_title' => $values['extended_display_title'] ?? null,
            'language' => $values['language'] ?? null,
            'profile' => $values['profile'] ?? null,
            'bitrate' => $values['bitrate'] ?? null,
            'is_forced' => $values['is_forced'] ?? false,
            'is_hearing_impaired' => $values['is_hearing_impaired'] ?? false,
            'sampling_rate' => $values['sampling_rate'] ?? null,
            'bit_depth' => $values['bit_depth'] ?? null,
            'audio_channel_layout' => $values['audio_channel_layout'] ?? null,
            'loudness' => $values['loudness'] ?? null,
            'loudness_range' => $values['loudness_range'] ?? null,
            'gain' => $values['gain'] ?? null,
            'album_gain' => $values['album_gain'] ?? null,
            'peak' => $values['peak'] ?? null,
            'album_peak' => $values['album_peak'] ?? null,
        ];
    }

    private function bufferIsFull(): bool
    {
        foreach ($this->rows as $rows) {
            if (count($rows) >= self::FLUSH_AT) {
                return true;
            }
        }

        return false;
    }

    /**
     * Write buffered rows (parents before children) once any table holds enough, or when forced.
     */
    private function flush(bool $force = false): void
    {
        if (! $force && ! $this->bufferIsFull()) {
            return;
        }

        DB::transaction(function (): void {
            foreach (self::TABLES as $table) {
                $rows = $this->rows[$table];

                if ($rows === []) {
                    continue;
                }

                foreach (array_chunk($rows, max(1, intdiv(self::PARAMETERS_PER_INSERT, count($rows[0])))) as $chunk) {
                    DB::table($table)->insert($chunk);
                }

                $this->rows[$table] = [];
            }
        });
    }

    /**
     * PostgreSQL does not move an ID sequence when rows are inserted with explicit IDs.
     */
    private function fixSequences(): void
    {
        if (DB::connection()->getDriverName() !== 'pgsql') {
            return;
        }

        foreach (self::TABLES as $table) {
            DB::statement("select setval(pg_get_serial_sequence('{$table}', 'id'), coalesce((select max(id) from {$table}), 1))");
        }
    }

    private function nextRatingKey(Library $library): string
    {
        return (string) ++$this->ratingKeys[$library->id];
    }

    /**
     * A release year, more recent ones more likely.
     */
    private function year(): int
    {
        return max(1950, 2026 - (int) floor(($this->words->int(0, 1000) / 1000) ** 2 * 76));
    }

    private function addedAt(): string
    {
        return $this->now->subMinutes($this->words->int(60, 5 * 365 * 24 * 60))->format(self::DATE_TIME);
    }

    private function say(string $message): void
    {
        if ($this->progress !== null) {
            ($this->progress)($message);
        }
    }
}

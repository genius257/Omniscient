<?php

namespace App\Models;

use App\Contracts\ServerLibrary;
use App\Enums\MediaServerType;
use App\Enums\MinimumRole;
use Carbon\CarbonImmutable;
use Database\Factories\MediaServerFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property int $id
 * @property MediaServerType $type
 * @property string $identifier
 * @property string $name
 * @property string $base_url
 * @property string $access_token
 * @property string|null $version
 * @property string|null $platform
 * @property bool|null $owned
 * @property CarbonImmutable|null $last_seen_at
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 * @property-read Collection<int, Library> $libraries
 *
 * A linked media server. `identifier` is the server's own ID (Plex: machineIdentifier); the access token is
 * stored encrypted and, like the address, never sent to non-admin browsers.
 */
#[Fillable(['type', 'identifier', 'name', 'base_url', 'access_token', 'version', 'platform', 'owned', 'last_seen_at'])]
#[Hidden(['access_token'])]
class MediaServer extends Model
{
    /** @use HasFactory<MediaServerFactory> */
    use HasFactory;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'type' => MediaServerType::class,
            'access_token' => 'encrypted',
            'owned' => 'boolean',
            'last_seen_at' => 'datetime',
        ];
    }

    /**
     * @return HasMany<Library, $this>
     */
    public function libraries(): HasMany
    {
        return $this->hasMany(Library::class);
    }

    /**
     * Store the server's supported libraries: update titles, types and UUIDs, apply the given settings,
     * and delete stored libraries the server no longer has. Libraries without a setting keep theirs;
     * new ones start with sync off (an admin opts in) and minimum role guest.
     *
     * @param  list<ServerLibrary>  $libraries
     * @param  array<array-key, array{sync: bool, minimum_role: MinimumRole}>  $settings  keyed by library key
     */
    public function syncLibraries(array $libraries, array $settings = []): void
    {
        $supported = array_filter($libraries, fn (ServerLibrary $library): bool => $library->type !== null);
        $stored = $this->libraries()->get()->keyBy('key');

        foreach ($supported as $serverLibrary) {
            $library = $stored->get($serverLibrary->key) ?? new Library([
                'key' => $serverLibrary->key,
                'sync_enabled' => false,
                'minimum_role' => MinimumRole::Guest,
            ]);

            $library->fill([
                'title' => $serverLibrary->title,
                'type' => $serverLibrary->type,
                'uuid' => $serverLibrary->uuid,
            ]);

            if (isset($settings[$serverLibrary->key])) {
                $library->fill([
                    'sync_enabled' => $settings[$serverLibrary->key]['sync'],
                    'minimum_role' => $settings[$serverLibrary->key]['minimum_role'],
                ]);
            }

            $library->mediaServer()->associate($this);
            $library->save();
        }

        $this->libraries()
            ->whereNotIn('key', array_map(fn (ServerLibrary $library): string => $library->key, $supported))
            ->delete();
    }
}

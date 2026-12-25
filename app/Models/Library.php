<?php

namespace App\Models;

use App\Enums\LibraryType;
use App\Enums\MinimumRole;
use Carbon\CarbonImmutable;
use Database\Factories\LibraryFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property int $media_server_id
 * @property string $key
 * @property string|null $uuid
 * @property string $title
 * @property LibraryType $type
 * @property bool $sync_enabled
 * @property MinimumRole $minimum_role
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 * @property-read MediaServer $mediaServer
 *
 * A library (Plex: section) on a linked server. `key` is the server's own section key.
 */
#[Fillable(['media_server_id', 'key', 'uuid', 'title', 'type', 'sync_enabled', 'minimum_role'])]
class Library extends Model
{
    /** @use HasFactory<LibraryFactory> */
    use HasFactory;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'type' => LibraryType::class,
            'sync_enabled' => 'boolean',
            'minimum_role' => MinimumRole::class,
        ];
    }

    /**
     * @return BelongsTo<MediaServer, $this>
     */
    public function mediaServer(): BelongsTo
    {
        return $this->belongsTo(MediaServer::class);
    }
}

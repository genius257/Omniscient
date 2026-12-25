<?php

namespace App\Models;

use App\Enums\MediaItemType;
use Carbon\CarbonImmutable;
use Database\Factories\SavedViewFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property int $user_id
 * @property int $library_id
 * @property MediaItemType $item_type the library tab the view belongs to
 * @property string $name
 * @property string $query canonical query string of the view's filters, sort and mode (no page)
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 * @property-read User $user
 * @property-read Library $library
 *
 * A signed-in user's named filter set for one library tab (SPEC Q38). Guests share URLs instead.
 */
#[Fillable(['user_id', 'library_id', 'item_type', 'name', 'query'])]
class SavedView extends Model
{
    /** @use HasFactory<SavedViewFactory> */
    use HasFactory;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'item_type' => MediaItemType::class,
        ];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * @return BelongsTo<Library, $this>
     */
    public function library(): BelongsTo
    {
        return $this->belongsTo(Library::class);
    }
}

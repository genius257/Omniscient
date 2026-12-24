<?php

namespace App\Models;

use App\Enums\Role;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Str;

/**
 * @property int $id
 * @property string $token_hash
 * @property Role $role
 * @property int|null $created_by
 * @property int|null $used_by
 * @property CarbonImmutable $expires_at
 * @property CarbonImmutable|null $used_at
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 *
 * A single-use registration link. Only a hash of the token is stored; the link is shown once.
 */
#[Fillable(['token_hash', 'role', 'created_by', 'expires_at'])]
class Invite extends Model
{
    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'role' => Role::class,
            'expires_at' => 'datetime',
            'used_at' => 'datetime',
        ];
    }

    /**
     * Create an invite and return it together with its plain token.
     *
     * @return array{invite: Invite, token: string}
     */
    public static function issue(User $creator, Role $role, int $validForDays): array
    {
        $token = Str::random(40);

        $invite = self::query()->create([
            'token_hash' => self::hashToken($token),
            'role' => $role,
            'created_by' => $creator->id,
            'expires_at' => Date::now()->addDays($validForDays),
        ]);

        return ['invite' => $invite, 'token' => $token];
    }

    public static function findValid(?string $token): ?self
    {
        if ($token === null || $token === '') {
            return null;
        }

        return self::query()->pending()->where('token_hash', self::hashToken($token))->first();
    }

    public function markUsedBy(User $user): void
    {
        $this->forceFill([
            'used_at' => Date::now(),
            'used_by' => $user->id,
        ])->save();
    }

    /**
     * @param  Builder<Invite>  $query
     */
    public function scopePending(Builder $query): void
    {
        $query->whereNull('used_at')->where('expires_at', '>', Date::now());
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    private static function hashToken(string $token): string
    {
        return hash('sha256', $token);
    }
}

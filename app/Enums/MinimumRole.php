<?php

namespace App\Enums;

use App\Models\User;

/**
 * Who may see a library: anyone allowed to browse (guest), signed-in accounts (user) or admins only.
 */
enum MinimumRole: string
{
    case Guest = 'guest';
    case User = 'user';
    case Admin = 'admin';

    public function label(): string
    {
        return match ($this) {
            self::Guest => 'Guest',
            self::User => 'User',
            self::Admin => 'Admin',
        };
    }

    /**
     * Choices for a select, in order.
     *
     * @return list<array{value: string, label: string}>
     */
    public static function options(): array
    {
        return array_map(fn (self $role): array => ['value' => $role->value, 'label' => $role->label()], self::cases());
    }

    /**
     * Whether a visitor (null when not signed in) meets this minimum role.
     */
    public function allows(?User $user): bool
    {
        return match ($this) {
            self::Guest => true,
            self::User => $user !== null,
            self::Admin => $user?->isAdmin() ?? false,
        };
    }
}

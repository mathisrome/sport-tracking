<?php

declare(strict_types=1);

namespace App\Enum;

use Symfony\Component\Translation\TranslatableMessage;
use Symfony\Contracts\Translation\TranslatableInterface;

/**
 * Status of an account in the admin's user list (§6.4): a deactivated account cannot log in.
 */
enum UserStatus: string implements TranslatableInterface
{
    use TranslatableEnum;

    case Active = 'active';
    case Inactive = 'inactive';

    /**
     * Variant of the Badge component showing the status (docs/ux-guidelines.md, "Badges").
     */
    public function badgeVariant(): string
    {
        return match ($this) {
            self::Active => 'success',
            self::Inactive => 'destructive',
        };
    }

    public function label(): TranslatableMessage
    {
        return match ($this) {
            self::Active => new TranslatableMessage('admin.users.status.active'),
            self::Inactive => new TranslatableMessage('admin.users.status.inactive'),
        };
    }
}

<?php

declare(strict_types=1);

namespace App\Enum;

use Symfony\Component\Translation\TranslatableMessage;
use Symfony\Contracts\Translation\TranslatableInterface;

/**
 * Lifecycle of a program (§5.3). Deleting a program archives it: it still counts in the quota.
 */
enum ProgramStatus: string implements TranslatableInterface
{
    use TranslatableEnum;

    case Draft = 'draft';
    case Active = 'active';
    case Archived = 'archived';

    /**
     * Variant of the Badge component showing the status (docs/ux-guidelines.md, "Badges").
     */
    public function badgeVariant(): string
    {
        return match ($this) {
            self::Draft => 'outline',
            self::Active => 'success',
            self::Archived => 'secondary',
        };
    }

    public function label(): TranslatableMessage
    {
        return match ($this) {
            self::Draft => new TranslatableMessage('program.status.draft'),
            self::Active => new TranslatableMessage('program.status.active'),
            self::Archived => new TranslatableMessage('program.status.archived'),
        };
    }
}

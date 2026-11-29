<?php

declare(strict_types=1);

namespace App\Enum;

use App\Entity\User;
use Symfony\Component\Translation\TranslatableMessage;
use Symfony\Contracts\Translation\TranslatableInterface;

/**
 * Role an admin gives to an account (§6.4); its value is the Symfony role stored in User::$roles.
 */
enum Role: string implements TranslatableInterface
{
    use TranslatableEnum;

    case Athlete = User::ROLE_ATHLETE;
    case Coach = User::ROLE_COACH;
    case Admin = User::ROLE_ADMIN;

    public function label(): TranslatableMessage
    {
        return match ($this) {
            self::Athlete => new TranslatableMessage('user.role.athlete'),
            self::Coach => new TranslatableMessage('user.role.coach'),
            self::Admin => new TranslatableMessage('user.role.admin'),
        };
    }
}

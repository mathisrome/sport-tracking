<?php

declare(strict_types=1);

namespace App\Tests\Support;

use App\Entity\User;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorageInterface;
use Symfony\Component\Security\Core\Authentication\Token\UsernamePasswordToken;

/**
 * For KernelTestCase: makes $user (persisted or not) the logged-in user of the "main" firewall.
 */
trait AuthenticatesAs
{
    private static function authenticateAs(User $user): void
    {
        static::getContainer()->get(TokenStorageInterface::class)
            ->setToken(new UsernamePasswordToken($user, 'main', $user->getRoles()));
    }
}

<?php

declare(strict_types=1);

namespace App\Security;

use App\Entity\User;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Exception\CustomUserMessageAccountStatusException;
use Symfony\Component\Security\Core\User\UserCheckerInterface;
use Symfony\Component\Security\Core\User\UserInterface;

/**
 * Refuses the login of an account an admin deactivated (§6.4). Checked once the password is
 * verified, so that the "disabled" message never tells a stranger that an email has an account.
 * A session opened before the deactivation is closed by the firewall (User::isEqualTo()).
 */
final class UserChecker implements UserCheckerInterface
{
    public function checkPreAuth(UserInterface $user): void
    {
    }

    public function checkPostAuth(UserInterface $user, ?TokenInterface $token = null): void
    {
        if ($user instanceof User && !$user->isActive()) {
            // A custom message is shown as is (any other account status error reads "Invalid
            // credentials."); this key is translated by Symfony's "security" domain.
            throw new CustomUserMessageAccountStatusException('Account is disabled.');
        }
    }
}

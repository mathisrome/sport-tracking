<?php

declare(strict_types=1);

namespace App\Security\Voter;

use App\Entity\User;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Authorization\AccessDecisionManagerInterface;
use Symfony\Component\Security\Core\Authorization\Voter\Vote;
use Symfony\Component\Security\Core\Authorization\Voter\Voter;

/**
 * User management rights (§6.4): the admin deactivates or reactivates any account but their own,
 * so that the platform always keeps an admin able to log in.
 *
 * Usage: #[IsGranted(UserVoter::SET_STATUS, 'user')].
 *
 * @extends Voter<string, User>
 */
final class UserVoter extends Voter
{
    public const string SET_STATUS = 'USER_SET_STATUS';

    public function __construct(
        private readonly AccessDecisionManagerInterface $accessDecisionManager,
    ) {
    }

    protected function supports(string $attribute, mixed $subject): bool
    {
        return self::SET_STATUS === $attribute && $subject instanceof User;
    }

    protected function voteOnAttribute(string $attribute, mixed $subject, TokenInterface $token, ?Vote $vote = null): bool
    {
        $user = $token->getUser();
        if (!$user instanceof User || !$this->accessDecisionManager->decide($token, [User::ROLE_ADMIN])) {
            return false;
        }

        if ($subject->getId() === $user->getId()) {
            $vote?->addReason('An admin cannot change the status of their own account.');

            return false;
        }

        return true;
    }
}

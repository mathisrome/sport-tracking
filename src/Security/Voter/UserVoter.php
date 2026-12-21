<?php

declare(strict_types=1);

namespace App\Security\Voter;

use App\Entity\User;
use App\Service\AccountEraser;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Authorization\AccessDecisionManagerInterface;
use Symfony\Component\Security\Core\Authorization\Voter\Vote;
use Symfony\Component\Security\Core\Authorization\Voter\Voter;

/**
 * User management rights (§6.4): the admin deactivates or reactivates any account but their own,
 * so that the platform always keeps an admin able to log in. For the same reason, a user deletes
 * their own account only (DELETE_ACCOUNT), unless they are the last active admin.
 *
 * Usage: #[IsGranted(UserVoter::SET_STATUS, 'user')], is_granted(UserVoter::DELETE_ACCOUNT, app.user).
 *
 * @extends Voter<string, User>
 */
final class UserVoter extends Voter
{
    public const string SET_STATUS = 'USER_SET_STATUS';
    public const string DELETE_ACCOUNT = 'USER_DELETE_ACCOUNT';

    public function __construct(
        private readonly AccessDecisionManagerInterface $accessDecisionManager,
        private readonly AccountEraser $accountEraser,
    ) {
    }

    protected function supports(string $attribute, mixed $subject): bool
    {
        return \in_array($attribute, [self::SET_STATUS, self::DELETE_ACCOUNT], true) && $subject instanceof User;
    }

    protected function voteOnAttribute(string $attribute, mixed $subject, TokenInterface $token, ?Vote $vote = null): bool
    {
        $user = $token->getUser();
        if (self::DELETE_ACCOUNT === $attribute) {
            return $user instanceof User && $subject->getId() === $user->getId() && !$this->isLastAdmin($subject, $vote);
        }

        if (!$user instanceof User || !$this->accessDecisionManager->decide($token, [User::ROLE_ADMIN])) {
            return false;
        }

        if ($subject->getId() === $user->getId()) {
            $vote?->addReason('An admin cannot change the status of their own account.');

            return false;
        }

        return true;
    }

    private function isLastAdmin(User $user, ?Vote $vote): bool
    {
        if (!$this->accountEraser->isLastAdmin($user)) {
            return false;
        }

        $vote?->addReason('The last active admin cannot delete their account.');

        return true;
    }
}

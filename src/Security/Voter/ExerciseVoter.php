<?php

declare(strict_types=1);

namespace App\Security\Voter;

use App\Entity\Exercise;
use App\Entity\User;
use App\Service\ExerciseUsage;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Authorization\AccessDecisionManagerInterface;
use Symfony\Component\Security\Core\Authorization\Voter\Vote;
use Symfony\Component\Security\Core\Authorization\Voter\Voter;

/**
 * Exercise library rights (§3):
 * - admin: a coach who also has CRUD on global exercises (and nothing on others' private ones);
 * - coach: read global exercises, CRUD on their own private ones;
 * - athlete (with or without a coach): read global exercises only. Athletes' private exercises
 *   come in V2, with payment (§3, §10);
 * - deleting also requires the exercise to be unused (ExerciseUsage).
 *
 * CREATE has no subject: it tells whether the user may add exercises to a library
 * (their private one for a coach, the global one too for an admin). Usage: #[IsGranted(ExerciseVoter::EDIT, 'exercise')].
 *
 * @extends Voter<string, ?Exercise>
 */
final class ExerciseVoter extends Voter
{
    public const string CREATE = 'EXERCISE_CREATE';
    public const string VIEW = 'EXERCISE_VIEW';
    public const string EDIT = 'EXERCISE_EDIT';
    public const string DELETE = 'EXERCISE_DELETE';

    public function __construct(
        private readonly AccessDecisionManagerInterface $accessDecisionManager,
        private readonly ExerciseUsage $usage,
    ) {
    }

    protected function supports(string $attribute, mixed $subject): bool
    {
        return self::CREATE === $attribute && null === $subject
            || \in_array($attribute, [self::VIEW, self::EDIT, self::DELETE], true) && $subject instanceof Exercise;
    }

    protected function voteOnAttribute(string $attribute, mixed $subject, TokenInterface $token, ?Vote $vote = null): bool
    {
        $user = $token->getUser();
        if (!$user instanceof User) {
            return false;
        }

        $isAdmin = $this->accessDecisionManager->decide($token, [User::ROLE_ADMIN]);

        if (null === $subject) {
            return $isAdmin || $this->canOwnExercises($token, $vote);
        }

        if (self::VIEW === $attribute) {
            return $subject->isGlobal() ? $isAdmin || $this->accessDecisionManager->decide($token, [User::ROLE_ATHLETE]) : $subject->isOwnedBy($user);
        }

        $manages = $subject->isGlobal() ? $isAdmin : $subject->isOwnedBy($user) && $this->canOwnExercises($token, $vote);
        if (!$manages) {
            $vote?->addReason('The user does not manage this exercise.');

            return false;
        }

        if (self::DELETE === $attribute && $this->usage->isUsed($subject)) {
            $vote?->addReason('The exercise is used.');

            return false;
        }

        return true;
    }

    /**
     * Only coaches keep private exercises in V1.
     */
    private function canOwnExercises(TokenInterface $token, ?Vote $vote): bool
    {
        if ($this->accessDecisionManager->decide($token, [User::ROLE_COACH])) {
            return true;
        }

        $vote?->addReason('Only coaches keep private exercises.');

        return false;
    }
}

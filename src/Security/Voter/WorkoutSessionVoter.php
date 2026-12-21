<?php

declare(strict_types=1);

namespace App\Security\Voter;

use App\Entity\ProgramDay;
use App\Entity\User;
use App\Entity\WorkoutSession;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Authorization\AccessDecisionManagerInterface;
use Symfony\Component\Security\Core\Authorization\Voter\Vote;
use Symfony\Component\Security\Core\Authorization\Voter\Voter;

/**
 * Workout session rights (§3):
 * - START (subject: a program day): the program's athlete only (a coach trains on their own programs),
 *   while the program is active and the day's week is published;
 * - VIEW: its athlete, and their active coach (another coach, or a former one, sees nothing);
 * - LOG (log sets, skip, note, move between blocks, end it): its athlete, while the session is in progress;
 * - FEEDBACK (session RPE, duration, note on the summary, A5): its athlete, once the session is completed.
 *
 * Usage: #[IsGranted(WorkoutSessionVoter::VIEW, 'session')], is_granted(WorkoutSessionVoter::START, day).
 *
 * @extends Voter<string, WorkoutSession|ProgramDay>
 */
final class WorkoutSessionVoter extends Voter
{
    public const string START = 'WORKOUT_SESSION_START';
    public const string VIEW = 'WORKOUT_SESSION_VIEW';
    public const string LOG = 'WORKOUT_SESSION_LOG';
    public const string FEEDBACK = 'WORKOUT_SESSION_FEEDBACK';

    public function __construct(
        private readonly AccessDecisionManagerInterface $accessDecisionManager,
    ) {
    }

    protected function supports(string $attribute, mixed $subject): bool
    {
        return self::START === $attribute && $subject instanceof ProgramDay
            || \in_array($attribute, [self::VIEW, self::LOG, self::FEEDBACK], true) && $subject instanceof WorkoutSession;
    }

    protected function voteOnAttribute(string $attribute, mixed $subject, TokenInterface $token, ?Vote $vote = null): bool
    {
        $user = $token->getUser();
        if (!$user instanceof User) {
            return false;
        }

        if ($subject instanceof ProgramDay) {
            return $this->canStart($user, $subject, $vote);
        }

        if (self::VIEW === $attribute) {
            return $subject->getAthlete() === $user
                || $this->accessDecisionManager->decide($token, [AthleteVoter::VIEW], $subject->getAthlete());
        }

        if ($subject->getAthlete() !== $user) {
            $vote?->addReason('Only its athlete logs a session.');

            return false;
        }

        if (self::FEEDBACK === $attribute) {
            if (!$subject->isCompleted()) {
                $vote?->addReason('The session is not completed.');

                return false;
            }

            return true;
        }

        if (!$subject->isInProgress()) {
            $vote?->addReason('The session is over.');

            return false;
        }

        return true;
    }

    private function canStart(User $user, ProgramDay $day, ?Vote $vote): bool
    {
        $program = $day->getWeek()->getProgram();
        if ($program->getAthlete() !== $user) {
            $vote?->addReason('Only the athlete of a program plays its days.');

            return false;
        }

        if (!$program->isActive()) {
            $vote?->addReason('The program is not active.');

            return false;
        }

        if (!$day->getWeek()->isPublished()) {
            $vote?->addReason('The week is not published.');

            return false;
        }

        return true;
    }
}

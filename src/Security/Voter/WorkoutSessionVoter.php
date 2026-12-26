<?php

declare(strict_types=1);

namespace App\Security\Voter;

use App\Entity\ProgramDay;
use App\Entity\User;
use App\Entity\WorkoutSession;
use App\Repository\CoachAthleteRepository;
use Psr\Clock\ClockInterface;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Authorization\AccessDecisionManagerInterface;
use Symfony\Component\Security\Core\Authorization\Voter\Vote;
use Symfony\Component\Security\Core\Authorization\Voter\Voter;

/**
 * Workout session rights (§3):
 * - START (subject: a program day): the program's athlete only (a coach trains on their own programs),
 *   while the program is active and the day's week is published;
 * - VIEW: its athlete, and their active coach if they wrote its program and it was launched since
 *   they coach the athlete (CoachAthlete::covers()); another coach, or a former one, sees nothing;
 * - COMMENT (the coach's comment on its review, C4): that same coach, once it is completed;
 * - PLAY (move between blocks, check in, time its rests, end it): its athlete, while the session is in progress;
 * - LOG (log or correct sets, skip, note): its athlete, while the session is in progress, then for 24 h after
 *   its end (A6, WorkoutSession::isCorrectable()); it is frozen afterwards;
 * - FEEDBACK (session RPE, duration, note on the summary, A5): its athlete, for the same 24 h after its end.
 *
 * Usage: #[IsGranted(WorkoutSessionVoter::VIEW, 'session')], is_granted(WorkoutSessionVoter::START, day).
 *
 * @extends Voter<string, WorkoutSession|ProgramDay>
 */
final class WorkoutSessionVoter extends Voter
{
    public const string START = 'WORKOUT_SESSION_START';
    public const string VIEW = 'WORKOUT_SESSION_VIEW';
    public const string COMMENT = 'WORKOUT_SESSION_COMMENT';
    public const string PLAY = 'WORKOUT_SESSION_PLAY';
    public const string LOG = 'WORKOUT_SESSION_LOG';
    public const string FEEDBACK = 'WORKOUT_SESSION_FEEDBACK';

    public function __construct(
        private readonly AccessDecisionManagerInterface $accessDecisionManager,
        private readonly CoachAthleteRepository $coachAthleteRepository,
        private readonly ClockInterface $clock,
    ) {
    }

    protected function supports(string $attribute, mixed $subject): bool
    {
        return self::START === $attribute && $subject instanceof ProgramDay
            || \in_array($attribute, [self::VIEW, self::COMMENT, self::PLAY, self::LOG, self::FEEDBACK], true) && $subject instanceof WorkoutSession;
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
            return $subject->getAthlete() === $user || $this->isFollowedBy($token, $subject);
        }

        if (self::COMMENT === $attribute) {
            return $subject->getAthlete() !== $user && $subject->isCompleted() && $this->isFollowedBy($token, $subject);
        }

        if ($subject->getAthlete() !== $user) {
            $vote?->addReason('Only its athlete logs a session.');

            return false;
        }

        $allowed = match ($attribute) {
            self::PLAY => $subject->isInProgress(),
            self::FEEDBACK => $subject->isCorrectable($this->clock->now()),
            default => $subject->isInProgress() || $subject->isCorrectable($this->clock->now()),
        };
        if (!$allowed) {
            $vote?->addReason(match (true) {
                $subject->isInProgress() => 'The session is not completed.',
                self::PLAY === $attribute => 'The session is over.',
                default => 'The session can no longer be corrected.',
            });
        }

        return $allowed;
    }

    /**
     * Whether the user is the active coach the session is open to.
     */
    private function isFollowedBy(TokenInterface $token, WorkoutSession $session): bool
    {
        return $this->accessDecisionManager->decide($token, [AthleteVoter::VIEW], $session->getAthlete())
            && true === $this->coachAthleteRepository->findActiveForAthlete($session->getAthlete())?->covers($session);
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

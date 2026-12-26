<?php

declare(strict_types=1);

namespace App\Security\Voter;

use App\Entity\Program;
use App\Entity\User;
use App\Repository\ProgramRepository;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Authorization\AccessDecisionManagerInterface;
use Symfony\Component\Security\Core\Authorization\Voter\Vote;
use Symfony\Component\Security\Core\Authorization\Voter\Voter;

/**
 * Program rights (§3):
 * - CREATE (subject: the athlete, or null for "any program at all"): a coach, for themself or one of
 *   their active athletes, without limit; an athlete, for themself only, while they have written
 *   fewer than SELF_AUTHORED_LIMIT programs (archived ones count, programs written by their coach
 *   do not);
 * - VIEW: its athlete, and its author while they coach the athlete (a former coach loses access to what they
 *   wrote; the active one sees nothing the athlete or another coach wrote);
 * - EDIT / ARCHIVE: its author only, while it is not archived; a coach writing for an athlete also
 *   has to still be their coach (EDIT covers its weeks: duplicate, publish). A program whose author
 *   deleted their account (no author) may be archived by its athlete, else an active one would block
 *   their next program for good (ProgramEditor::publish());
 * - PUBLISH (Draft → Active): as EDIT, while it is a draft;
 * - DUPLICATE: its author, if they may still create a program for its athlete (an archived program
 *   may be duplicated).
 *
 * Usage: #[IsGranted(ProgramVoter::EDIT, 'program')], is_granted(ProgramVoter::CREATE, athlete).
 *
 * @extends Voter<string, Program|User|null>
 */
final class ProgramVoter extends Voter
{
    public const string CREATE = 'PROGRAM_CREATE';
    public const string VIEW = 'PROGRAM_VIEW';
    public const string EDIT = 'PROGRAM_EDIT';
    public const string ARCHIVE = 'PROGRAM_ARCHIVE';
    public const string DUPLICATE = 'PROGRAM_DUPLICATE';
    public const string PUBLISH = 'PROGRAM_PUBLISH';

    /** Programs an athlete without the coach role may write for themself (V1; payment unlocks more, V2). */
    public const int SELF_AUTHORED_LIMIT = 1;

    public function __construct(
        private readonly AccessDecisionManagerInterface $accessDecisionManager,
        private readonly ProgramRepository $programRepository,
    ) {
    }

    protected function supports(string $attribute, mixed $subject): bool
    {
        return self::CREATE === $attribute && (null === $subject || $subject instanceof User)
            || \in_array($attribute, [self::VIEW, self::EDIT, self::ARCHIVE, self::DUPLICATE, self::PUBLISH], true) && $subject instanceof Program;
    }

    protected function voteOnAttribute(string $attribute, mixed $subject, TokenInterface $token, ?Vote $vote = null): bool
    {
        $user = $token->getUser();
        if (!$user instanceof User) {
            return false;
        }

        if (!$subject instanceof Program) {
            return $this->canCreate($user, $subject, $token, $vote);
        }

        if (self::VIEW === $attribute) {
            return $subject->getAthlete() === $user
                || $subject->isAuthoredBy($user) && $this->accessDecisionManager->decide($token, [AthleteVoter::VIEW], $subject->getAthlete());
        }

        if (self::ARCHIVE === $attribute && !$subject->getAuthor() instanceof User && $subject->getAthlete() === $user) {
            return !$subject->isArchived();
        }

        if (!$subject->isAuthoredBy($user)) {
            $vote?->addReason('Only the author of a program changes it.');

            return false;
        }

        if (self::DUPLICATE === $attribute) {
            return $this->canCreate($user, $subject->getAthlete(), $token, $vote);
        }

        if ($subject->isArchived()) {
            $vote?->addReason('The program is archived.');

            return false;
        }

        if (self::PUBLISH === $attribute && !$subject->isDraft()) {
            $vote?->addReason('The program is already published.');

            return false;
        }

        if ($subject->getAthlete() !== $user && !$this->accessDecisionManager->decide($token, [AthleteVoter::VIEW], $subject->getAthlete())) {
            $vote?->addReason('The author no longer coaches this athlete.');

            return false;
        }

        return true;
    }

    private function canCreate(User $user, ?User $athlete, TokenInterface $token, ?Vote $vote): bool
    {
        if ($this->accessDecisionManager->decide($token, [User::ROLE_COACH])) {
            if (!$athlete instanceof User || $athlete === $user || $this->accessDecisionManager->decide($token, [AthleteVoter::VIEW], $athlete)) {
                return true;
            }

            $vote?->addReason('A coach writes programs for themself and their active athletes only.');

            return false;
        }

        if (!$this->accessDecisionManager->decide($token, [User::ROLE_ATHLETE])) {
            $vote?->addReason('Only athletes and coaches have programs.');

            return false;
        }

        if ($athlete instanceof User && $athlete !== $user) {
            $vote?->addReason('An athlete writes programs for themself only.');

            return false;
        }

        if ($this->hasReachedQuota($user)) {
            $vote?->addReason('The athlete has already written their program.');

            return false;
        }

        return true;
    }

    private function hasReachedQuota(User $athlete): bool
    {
        return $this->programRepository->countAuthoredBy($athlete) >= self::SELF_AUTHORED_LIMIT;
    }
}

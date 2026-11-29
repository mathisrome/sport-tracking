<?php

declare(strict_types=1);

namespace App\Security\Voter;

use App\Entity\CoachAthlete;
use App\Entity\User;
use App\Enum\CoachAthleteStatus;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Authorization\Voter\Vote;
use Symfony\Component\Security\Core\Authorization\Voter\Voter;

/**
 * A coach's rights on their own links (C6): END removes an athlete or cancels an invitation, on a
 * link that has not ended yet.
 *
 * Usage: #[IsGranted(CoachAthleteVoter::END, 'link')].
 *
 * @extends Voter<string, CoachAthlete>
 */
final class CoachAthleteVoter extends Voter
{
    public const string END = 'COACH_ATHLETE_END';

    protected function supports(string $attribute, mixed $subject): bool
    {
        return self::END === $attribute && $subject instanceof CoachAthlete;
    }

    protected function voteOnAttribute(string $attribute, mixed $subject, TokenInterface $token, ?Vote $vote = null): bool
    {
        $user = $token->getUser();
        // Only the link's coach: anyone else, coach or not, is refused.
        if (!$user instanceof User || $subject->getCoach() !== $user) {
            $vote?->addReason('The link belongs to another coach.');

            return false;
        }

        if (CoachAthleteStatus::Ended === $subject->getStatus()) {
            $vote?->addReason('The link has already ended.');

            return false;
        }

        return true;
    }
}

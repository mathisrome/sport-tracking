<?php

declare(strict_types=1);

namespace App\Security\Voter;

use App\Entity\User;
use App\Repository\CoachAthleteRepository;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Authorization\AccessDecisionManagerInterface;
use Symfony\Component\Security\Core\Authorization\Voter\Vote;
use Symfony\Component\Security\Core\Authorization\Voter\Voter;

/**
 * Coach access to an athlete (§3): a coach only sees their active athletes. A pending
 * invitation or an ended link grants nothing.
 *
 * Usage: #[IsGranted(AthleteVoter::VIEW, 'athlete')] or is_granted() in PHP.
 *
 * @extends Voter<string, User>
 */
final class AthleteVoter extends Voter
{
    public const string VIEW = 'ATHLETE_VIEW';

    public function __construct(
        private readonly CoachAthleteRepository $coachAthleteRepository,
        private readonly AccessDecisionManagerInterface $accessDecisionManager,
    ) {
    }

    protected function supports(string $attribute, mixed $subject): bool
    {
        return self::VIEW === $attribute && $subject instanceof User;
    }

    protected function voteOnAttribute(string $attribute, mixed $subject, TokenInterface $token, ?Vote $vote = null): bool
    {
        $coach = $token->getUser();
        if (!$coach instanceof User) {
            return false;
        }

        if (!$this->accessDecisionManager->decide($token, [User::ROLE_COACH])) {
            $vote?->addReason('The user is not a coach.');

            return false;
        }

        if (!$this->coachAthleteRepository->isActiveCoachOf($coach, $subject)) {
            $vote?->addReason('The user is not the active coach of this athlete.');

            return false;
        }

        return true;
    }
}

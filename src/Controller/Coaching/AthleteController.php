<?php

declare(strict_types=1);

namespace App\Controller\Coaching;

use App\Entity\CoachAthlete;
use App\Entity\User;
use App\Enum\FlashType;
use App\Repository\CoachAthleteRepository;
use App\Security\Voter\CoachAthleteVoter;
use App\Service\CoachingInvitations;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\CurrentUser;
use Symfony\Component\Security\Http\Attribute\IsCsrfTokenValid;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/**
 * C6 · My athletes: the coach's athletes and pending invitations, invite by email, remove an
 * athlete or cancel an invitation.
 */
#[Route('/coaching/athletes', name: 'app_coaching_athlete_')]
#[IsGranted(User::ROLE_COACH)]
final class AthleteController extends AbstractController
{
    /** One token for every "end" form: the link comes from the route, CoachAthleteVoter decides. */
    public const string END_TOKEN_ID = 'end-coach-athlete';

    public function __construct(
        private readonly CoachingInvitations $invitations,
        private readonly CoachAthleteRepository $coachAthleteRepository,
    ) {
    }

    /**
     * The invite form is the InvitationForm Live Component, which sends through its own requests; the
     * athletes are the AthleteList Live Component, which searches and sorts through its own.
     */
    #[Route('', name: 'index', methods: ['GET'])]
    public function index(#[CurrentUser] User $coach): Response
    {
        return $this->render('coaching/athlete/index.html.twig', [
            'invitations' => $this->coachAthleteRepository->findPendingForCoach($coach),
            'end_token_id' => self::END_TOKEN_ID,
        ]);
    }

    #[Route('/{id<\d+>}/end', name: 'end', methods: ['POST'])]
    #[IsCsrfTokenValid(self::END_TOKEN_ID)]
    #[IsGranted(CoachAthleteVoter::END, 'link', message: 'The link is not yours or has already ended.')]
    public function end(CoachAthlete $link): RedirectResponse
    {
        $wasActive = $link->isActive();
        $this->invitations->end($link);
        $this->addFlash(FlashType::Info->value, $wasActive ? 'coaching.athletes.flash.removed' : 'coaching.athletes.flash.invitation_cancelled');

        return $this->redirectToRoute('app_coaching_athlete_index', status: Response::HTTP_SEE_OTHER);
    }
}

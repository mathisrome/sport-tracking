<?php

declare(strict_types=1);

namespace App\Controller;

use App\Entity\ProgramDay;
use App\Entity\User;
use App\Entity\WorkoutSession;
use App\Enum\FlashType;
use App\Security\Voter\WorkoutSessionVoter;
use App\Service\WorkoutSessionRecorder;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsCsrfTokenValid;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/**
 * A4 · Playing a program day (§4 journey 2, §5.5). The session page renders the WorkoutPlayer Live
 * Component, which stores each set, skip, note and move through its own requests. Rights are decided by
 * WorkoutSessionVoter.
 */
#[Route('/sessions', name: 'app_workout_session_')]
#[IsGranted(User::ROLE_ATHLETE)]
final class WorkoutSessionController extends AbstractController
{
    public const string START_TOKEN_ID = 'start-workout-session';

    public function __construct(
        private readonly WorkoutSessionRecorder $recorder,
    ) {
    }

    /**
     * Launches the day, or resumes the session already in progress (one at a time).
     */
    #[Route('/start/{id<\d+>}', name: 'start', methods: ['POST'])]
    #[IsCsrfTokenValid(self::START_TOKEN_ID)]
    #[IsGranted(WorkoutSessionVoter::START, 'day', message: 'This day is not yours to play, or not published.')]
    public function start(ProgramDay $day): RedirectResponse
    {
        $session = $this->recorder->start($day);
        if ($session->getProgramDay() !== $day) {
            $this->addFlash(FlashType::Info->value, 'workout.flash.other_in_progress');
        }

        return $this->redirectToRoute('app_workout_session_show', ['id' => $session->getId()], Response::HTTP_SEE_OTHER);
    }

    /**
     * The session, played by its athlete; read-only for their coach, or once it is over.
     */
    #[Route('/{id<\d+>}', name: 'show', methods: ['GET'])]
    #[IsGranted(WorkoutSessionVoter::VIEW, 'session')]
    public function show(WorkoutSession $session): Response
    {
        return $this->render('workout_session/show.html.twig', [
            'session' => $session,
            // Played by its athlete: full screen, the page's heading and ✕ stand in for the app bar.
            'focus_mode' => $this->isGranted(WorkoutSessionVoter::LOG, $session),
        ]);
    }
}

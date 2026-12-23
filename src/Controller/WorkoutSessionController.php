<?php

declare(strict_types=1);

namespace App\Controller;

use App\Entity\ProgramDay;
use App\Entity\User;
use App\Entity\WorkoutSession;
use App\Enum\FlashType;
use App\Security\Voter\AthleteVoter;
use App\Security\Voter\ProgramVoter;
use App\Security\Voter\WorkoutSessionVoter;
use App\Service\SessionRecapProvider;
use App\Service\SessionReviewProvider;
use App\Service\WellnessCheckInRecorder;
use App\Service\WorkoutSessionRecorder;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\MapQueryParameter;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsCsrfTokenValid;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Symfony\Component\Translation\TranslatableMessage;
use Symfony\Contracts\Translation\TranslatableInterface;

/**
 * A3 · Before a session just launched, how its athlete feels (WellnessCheckInForm), which they may skip.
 * A4 · Playing a program day (§4 journey 2, §5.5). The session page renders the WorkoutPlayer Live
 * Component, which stores each set, skip, note and move through its own requests. "Fin de séance", on the
 * last block, ends it and leads to its summary (A5), where the SessionFeedbackForm Live Component stores
 * what the athlete felt; their coach finds the session's review there instead (C4).
 * Rights are decided by WorkoutSessionVoter.
 */
#[Route('/sessions', name: 'app_workout_session_')]
#[IsGranted(User::ROLE_ATHLETE)]
final class WorkoutSessionController extends AbstractController
{
    public const string START_TOKEN_ID = 'start-workout-session';
    public const string FINISH_TOKEN_ID = 'finish-workout-session';

    public function __construct(
        private readonly WorkoutSessionRecorder $recorder,
        private readonly SessionRecapProvider $recapProvider,
        private readonly SessionReviewProvider $reviewProvider,
        private readonly WellnessCheckInRecorder $checkInRecorder,
    ) {
    }

    /**
     * Launches the day, or resumes the session already in progress (one at a time). The check-in comes first
     * while it is still "before the session" (WellnessCheckInRecorder::isOffered()).
     */
    #[Route('/start/{id<\d+>}', name: 'start', methods: ['POST'])]
    #[IsCsrfTokenValid(self::START_TOKEN_ID)]
    #[IsGranted(WorkoutSessionVoter::START, 'day', message: 'This day is not yours to play, or not published.')]
    public function start(ProgramDay $day): RedirectResponse
    {
        $session = $this->recorder->start($day);
        if ($session->getProgramDay() !== $day) {
            $this->addFlash(FlashType::Info->value, 'workout.flash.other_in_progress');
        } elseif ($this->checkInRecorder->isOffered($session)) {
            return $this->redirectToRoute('app_workout_session_check_in', ['id' => $session->getId()], Response::HTTP_SEE_OTHER);
        }

        return $this->redirectToRoute('app_workout_session_show', ['id' => $session->getId()], Response::HTTP_SEE_OTHER);
    }

    /**
     * A3 · How the athlete feels, before their session. Not theirs to fill (their coach), or over: the session.
     */
    #[Route('/{id<\d+>}/check-in', name: 'check_in', methods: ['GET'])]
    #[IsGranted(WorkoutSessionVoter::VIEW, 'session')]
    public function checkIn(WorkoutSession $session): Response
    {
        if (!$this->isGranted(WorkoutSessionVoter::LOG, $session)) {
            return $this->redirectToRoute('app_workout_session_show', ['id' => $session->getId()]);
        }

        return $this->render('workout_session/check_in.html.twig', ['session' => $session]);
    }

    /**
     * The session, played by its athlete; read-only for their coach, or once it is over.
     */
    #[Route('/{id<\d+>}', name: 'show', methods: ['GET'])]
    #[IsGranted(WorkoutSessionVoter::VIEW, 'session')]
    public function show(WorkoutSession $session): Response
    {
        $canLog = $this->isGranted(WorkoutSessionVoter::LOG, $session);

        return $this->render('workout_session/show.html.twig', [
            'session' => $session,
            // Played by its athlete: full screen (data-focus-mode hides the app bar, app.css).
            'focus_mode' => $canLog,
            // Skipped or mistaken: given or corrected as long as the session is in progress.
            'check_in_given' => $canLog && $this->checkInRecorder->isGiven($session),
            'reviewed' => $this->isReviewedByCoach($session),
            'back' => $this->backLink($session),
        ]);
    }

    /**
     * "Fin de séance" (§4 journey 2): the session is completed, its summary follows.
     */
    #[Route('/{id<\d+>}/finish', name: 'finish', methods: ['POST'])]
    #[IsCsrfTokenValid(self::FINISH_TOKEN_ID)]
    #[IsGranted(WorkoutSessionVoter::VIEW, 'session')]
    public function finish(WorkoutSession $session): RedirectResponse
    {
        // A second tap once it is completed: its athlete lands on the summary, not on a 403.
        if (!$session->isCompleted() || !$this->isGranted(WorkoutSessionVoter::FEEDBACK, $session)) {
            $this->denyAccessUnlessGranted(WorkoutSessionVoter::LOG, $session, 'Only its athlete ends a session in progress.');
            $this->recorder->finish($session);
            $this->addFlash(FlashType::Success->value, 'workout.flash.finished');
        }

        return $this->redirectToRoute('app_workout_session_recap', ['id' => $session->getId()], Response::HTTP_SEE_OTHER);
    }

    /**
     * A5 · The summary of a completed session, for its athlete: sets, duration, records, and what they felt.
     * C4 · For their coach, at the same address, its review: each exercise against its prescription and the
     * previous session. A session not completed has neither: back to the session. Opened from the
     * progression on an exercise (?exercise=), it leads back there.
     */
    #[Route('/{id<\d+>}/recap', name: 'recap', methods: ['GET'])]
    #[IsGranted(WorkoutSessionVoter::VIEW, 'session')]
    public function recap(
        WorkoutSession $session,
        #[MapQueryParameter(filter: \FILTER_VALIDATE_INT, flags: \FILTER_NULL_ON_FAILURE)] ?int $exercise = null,
    ): Response {
        if (!$session->isCompleted()) {
            return $this->redirectToRoute('app_workout_session_show', ['id' => $session->getId()]);
        }

        if ($this->isReviewedByCoach($session)) {
            return $this->render('workout_session/review.html.twig', [
                'session' => $session,
                'review' => $this->reviewProvider->build($session),
                'adjust_url' => $this->adjustUrl($session),
                'back' => $this->backLink($session, $exercise),
            ]);
        }

        return $this->render('workout_session/recap.html.twig', [
            'session' => $session,
            'recap' => $this->recapProvider->build($session),
            'back' => $this->backLink($session, $exercise),
        ]);
    }

    /**
     * Whoever may see a session (WorkoutSessionVoter::VIEW) without being its athlete is their coach.
     */
    private function isReviewedByCoach(WorkoutSession $session): bool
    {
        return $session->getAthlete() !== $this->getUser();
    }

    /**
     * The program's editor, open on the day that was played; null when the coach may not edit it (archived,
     * or written by someone else).
     */
    private function adjustUrl(WorkoutSession $session): ?string
    {
        $program = $session->getProgram();
        if (!$this->isGranted(ProgramVoter::EDIT, $program)) {
            return null;
        }
        $day = $session->getProgramDay();

        // The played week, not getProgramWeekNumber(): the calendar week goes past it when a week is replayed.
        return $this->generateUrl('app_program_edit', ['id' => $program->getId(), 'week' => $day->getWeek()->getNumber(), 'day' => $day->getId()]);
    }

    /**
     * Where a session's page leads back to (Apple HIG: a pushed page goes back, a close button only closes a modal view):
     * its coach to the athlete's page, its athlete to the home page; both to the progression on
     * $progressExercise when they come from it.
     *
     * @return array{url: string, label: TranslatableInterface}
     */
    private function backLink(WorkoutSession $session, ?int $progressExercise = null): array
    {
        $athlete = $session->getAthlete();
        if ($athlete !== $this->getUser() && $this->isGranted(AthleteVoter::VIEW, $athlete)) {
            return null === $progressExercise
                ? ['url' => $this->generateUrl('app_coaching_athlete_show', ['id' => $athlete->getId(), 'tab' => 'sessions']), 'label' => new TranslatableMessage('workout.back.athlete', ['%name%' => $athlete->getDisplayName()])]
                : ['url' => $this->generateUrl('app_coaching_athlete_show', ['id' => $athlete->getId(), 'tab' => 'progress', 'exercise' => $progressExercise]), 'label' => new TranslatableMessage('workout.back.athlete_progress', ['%name%' => $athlete->getDisplayName()])];
        }

        if (null !== $progressExercise) {
            return ['url' => $this->generateUrl('app_progress', ['exercise' => $progressExercise]), 'label' => new TranslatableMessage('progress.title')];
        }

        return ['url' => $this->generateUrl('app_home'), 'label' => new TranslatableMessage('home.title')];
    }
}

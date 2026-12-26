<?php

declare(strict_types=1);

namespace App\Controller;

use App\Dto\OfflineNoteData;
use App\Dto\OfflineSetData;
use App\Dto\SessionHistoryFilter;
use App\Dto\SetLogData;
use App\Entity\ProgramDay;
use App\Entity\SessionExercise;
use App\Entity\User;
use App\Entity\WorkoutSession;
use App\Enum\FlashType;
use App\Form\SetLogType;
use App\Security\Voter\AthleteVoter;
use App\Security\Voter\ProgramVoter;
use App\Security\Voter\WorkoutSessionVoter;
use App\Service\SessionRecapProvider;
use App\Service\SessionReviewProvider;
use App\Service\WellnessCheckInRecorder;
use App\Service\WorkoutSessionRecorder;
use App\Util\RemainingTime;
use App\ValueResolver\ListQueryValueResolver;
use Psr\Clock\ClockInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\Cache;
use Symfony\Component\HttpKernel\Attribute\MapQueryParameter;
use Symfony\Component\HttpKernel\Attribute\MapRequestPayload;
use Symfony\Component\HttpKernel\Attribute\ValueResolver;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\CurrentUser;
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
 * A6 · The athlete's history (SessionHistory), whose sessions open on that summary; for 24 h after its end, a
 * session is corrected from there, on its own page and with the same components as while it was played.
 * Rights are decided by WorkoutSessionVoter.
 */
#[Route('/sessions', name: 'app_workout_session_')]
#[IsGranted(User::ROLE_ATHLETE)]
final class WorkoutSessionController extends AbstractController
{
    public const string START_TOKEN_ID = 'start-workout-session';
    public const string FINISH_TOKEN_ID = 'finish-workout-session';

    public const string OFFLINE_TOKEN_ID = 'offline-set';
    public const string OFFLINE_TOKEN_HEADER = 'X-CSRF-Token';

    public function __construct(
        private readonly WorkoutSessionRecorder $recorder,
        private readonly SessionRecapProvider $recapProvider,
        private readonly SessionReviewProvider $reviewProvider,
        private readonly WellnessCheckInRecorder $checkInRecorder,
        private readonly ClockInterface $clock,
    ) {
    }

    /**
     * A6 · The logged-in athlete's own sessions, by week.
     */
    #[Route('', name: 'index', methods: ['GET'])]
    public function index(): Response
    {
        return $this->render('workout_session/index.html.twig');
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
     * A3 · How the athlete feels, before their session. Not theirs to fill (their coach), over, or without their
     * consent (HealthDataConsent): the session.
     */
    #[Route('/{id<\d+>}/check-in', name: 'check_in', methods: ['GET'])]
    #[IsGranted(WorkoutSessionVoter::VIEW, 'session')]
    public function checkIn(WorkoutSession $session): Response
    {
        if (!$this->isGranted(WorkoutSessionVoter::PLAY, $session) || !$session->getAthlete()->hasHealthDataConsent()) {
            return $this->redirectToRoute('app_workout_session_show', ['id' => $session->getId()]);
        }

        return $this->render('workout_session/check_in.html.twig', ['session' => $session]);
    }

    /**
     * The session, played by its athlete, or corrected by them for 24 h after its end (A6); read-only for their
     * coach, or afterwards.
     * Over, it opens on $block: the summary leads to the first one with an RPE left out.
     * Never shown again from the browser's cache: an old copy would count a rest from the time it was loaded.
     * For the same reason, the links to it turn off Turbo's prefetch (`data-turbo-prefetch="false"`).
     */
    #[Route('/{id<\d+>}', name: 'show', methods: ['GET'])]
    #[Cache(noStore: true)]
    #[IsGranted(WorkoutSessionVoter::VIEW, 'session')]
    public function show(
        WorkoutSession $session,
        #[ValueResolver(ListQueryValueResolver::class)] SessionHistoryFilter $history,
        #[MapQueryParameter(filter: \FILTER_VALIDATE_INT, flags: \FILTER_NULL_ON_FAILURE)] ?int $exercise = null,
        #[MapQueryParameter(filter: \FILTER_VALIDATE_BOOL)] bool $wellness = false,
        #[MapQueryParameter(filter: \FILTER_VALIDATE_INT, flags: \FILTER_NULL_ON_FAILURE)] ?int $block = null,
    ): Response {
        $canPlay = $this->isGranted(WorkoutSessionVoter::PLAY, $session);

        return $this->render('workout_session/show.html.twig', [
            'session' => $session,
            // Played by its athlete: full screen (data-focus-mode hides the app bar, app.css).
            'focus_mode' => $canPlay,
            'correction_left' => $this->correctionLeft($session),
            'can_check_in' => $canPlay && $session->getAthlete()->hasHealthDataConsent(),
            // Skipped or mistaken: given or corrected as long as the session is in progress.
            'check_in_given' => $canPlay && $this->checkInRecorder->isGiven($session),
            'reviewed' => $this->isReviewedByCoach($session),
            'opened_block' => $block,
            'list_query' => $this->originQuery($history, $exercise, $wellness),
            'back' => $this->backLink($session, $history, $exercise, $wellness),
        ]);
    }

    /**
     * The sets of a session being played, all its blocks at once, to be entered without a network: the browser
     * keeps a copy (assets/offline_sets.js) that public/sw.js shows when the server can't be reached. No note nor
     * check-in on it: health data stays off the phone.
     */
    #[Route('/{id<\d+>}/offline', name: 'offline', methods: ['GET'])]
    #[Cache(noStore: true)]
    #[IsGranted(WorkoutSessionVoter::VIEW, 'session')]
    public function offline(WorkoutSession $session): Response
    {
        // Ended or abandoned meanwhile, on another device: the session.
        if (!$this->isGranted(WorkoutSessionVoter::PLAY, $session)) {
            return $this->redirectToRoute('app_workout_session_show', ['id' => $session->getId()]);
        }

        return $this->render('workout_session/offline.html.twig', ['session' => $session]);
    }

    /**
     * One set typed without a network, sent by assets/offline_sets.js until it gets an answer. The answers that
     * make it give up: 404 and 422 (no such exercise, values refused), 409 (the session can no longer be corrected).
     */
    #[Route('/{id<\d+>}/sets', name: 'log_offline_set', methods: ['POST'])]
    #[IsCsrfTokenValid(self::OFFLINE_TOKEN_ID, tokenKey: self::OFFLINE_TOKEN_HEADER, tokenSource: IsCsrfTokenValid::SOURCE_HEADER)]
    #[IsGranted(WorkoutSessionVoter::VIEW, 'session')]
    public function logOfflineSet(WorkoutSession $session, #[MapRequestPayload(acceptFormat: 'json')] OfflineSetData $data): Response
    {
        if (!$this->isGranted(WorkoutSessionVoter::LOG, $session)) {
            return new Response(status: $this->isReviewedByCoach($session) ? Response::HTTP_FORBIDDEN : Response::HTTP_CONFLICT);
        }
        $exercise = $this->exerciseOf($session, $data->exercise);

        // The same form as with a network (SetLogForm). Its page asks for a required RPE; one left out, required since
        // on another device, doesn't lose a set that was done.
        $form = $this->createForm(SetLogType::class, $set = new SetLogData($data->type), ['csrf_protection' => false, 'timed' => $exercise->isTimed($data->type)]);
        $form->submit($data->values);
        if (!$form->isValid()) {
            return new Response(status: Response::HTTP_UNPROCESSABLE_ENTITY);
        }
        $this->recorder->logOfflineSet($exercise, $data->type, $data->number, $set, $data->unit, $this->clock->now()->modify("-$data->secondsAgo seconds"));

        return new Response(status: Response::HTTP_NO_CONTENT);
    }

    /**
     * A note typed when the network went, sent the same way. Without the athlete's consent, it isn't kept (409).
     */
    #[Route('/{id<\d+>}/note', name: 'save_offline_note', methods: ['POST'])]
    #[IsCsrfTokenValid(self::OFFLINE_TOKEN_ID, tokenKey: self::OFFLINE_TOKEN_HEADER, tokenSource: IsCsrfTokenValid::SOURCE_HEADER)]
    #[IsGranted(WorkoutSessionVoter::VIEW, 'session')]
    public function saveOfflineNote(WorkoutSession $session, #[MapRequestPayload(acceptFormat: 'json')] OfflineNoteData $data): Response
    {
        if (!$this->isGranted(WorkoutSessionVoter::LOG, $session)) {
            return new Response(status: $this->isReviewedByCoach($session) ? Response::HTTP_FORBIDDEN : Response::HTTP_CONFLICT);
        }
        if (!$session->getAthlete()->hasHealthDataConsent()) {
            return new Response(status: Response::HTTP_CONFLICT);
        }
        $this->recorder->saveNote($this->exerciseOf($session, $data->exercise), $data->note);

        return new Response(status: Response::HTTP_NO_CONTENT);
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
        if (!$session->isCompleted() || $this->isReviewedByCoach($session)) {
            $this->denyAccessUnlessGranted(WorkoutSessionVoter::PLAY, $session, 'Only its athlete ends a session in progress.');
            $this->recorder->finish($session);
            $this->addFlash(FlashType::Success->value, 'workout.flash.finished');
        }

        return $this->redirectToRoute('app_workout_session_recap', ['id' => $session->getId()], Response::HTTP_SEE_OTHER);
    }

    /**
     * A5, A6 · The summary of a completed session, for its athlete: each exercise's sets against its prescription,
     * duration, records, and what they felt.
     * C4 · For their coach, at the same address, its review: each exercise against its prescription and the
     * previous session they may read, then their comment (SessionCommentForm). A session not completed has neither: back to the session. Opened from the
     * progression on an exercise (?exercise=), it leads back there.
     */
    #[Route('/{id<\d+>}/recap', name: 'recap', methods: ['GET'])]
    #[IsGranted(WorkoutSessionVoter::VIEW, 'session')]
    public function recap(
        WorkoutSession $session,
        #[CurrentUser] User $user,
        #[ValueResolver(ListQueryValueResolver::class)] SessionHistoryFilter $history,
        #[MapQueryParameter(filter: \FILTER_VALIDATE_INT, flags: \FILTER_NULL_ON_FAILURE)] ?int $exercise = null,
        #[MapQueryParameter(filter: \FILTER_VALIDATE_BOOL)] bool $wellness = false,
    ): Response {
        if (!$session->isCompleted()) {
            return $this->redirectToRoute('app_workout_session_show', ['id' => $session->getId()] + $this->originQuery($history, $exercise, $wellness));
        }

        if ($this->isReviewedByCoach($session)) {
            return $this->render('workout_session/review.html.twig', [
                'session' => $session,
                'review' => $this->reviewProvider->build($session, $user),
                'adjust_url' => $this->adjustUrl($session),
                'list_query' => $this->originQuery($history, $exercise, $wellness),
                'back' => $this->backLink($session, $history, $exercise, $wellness),
            ]);
        }

        return $this->render('workout_session/recap.html.twig', [
            'session' => $session,
            'recap' => $this->recapProvider->build($session),
            'correction_left' => $this->correctionLeft($session),
            'list_query' => $this->originQuery($history, $exercise, $wellness),
            'back' => $this->backLink($session, $history, $exercise, $wellness),
        ]);
    }

    private function exerciseOf(WorkoutSession $session, int $id): SessionExercise
    {
        return array_find($session->getExercises(), static fn (SessionExercise $exercise): bool => $exercise->getId() === $id)
            ?? throw $this->createNotFoundException('No such exercise in this session.');
    }

    /**
     * How long the viewer may still correct the session (A6): null when they may not, or no longer.
     */
    private function correctionLeft(WorkoutSession $session): ?TranslatableInterface
    {
        $until = $session->getCorrectableUntil();
        if (!$until instanceof \DateTimeImmutable || !$this->isGranted(WorkoutSessionVoter::FEEDBACK, $session)) {
            return null;
        }

        return RemainingTime::label($until->getTimestamp() - $this->clock->now()->getTimestamp());
    }

    /**
     * Whoever may see a session (WorkoutSessionVoter::VIEW) without being its athlete is their coach.
     */
    private function isReviewedByCoach(WorkoutSession $session): bool
    {
        return $session->getAthlete() !== $this->getUser();
    }

    /**
     * The program's editor, open on the day that was played; null when the coach may not edit it (archived).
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
     * Where the session was opened from, kept in the links between its pages: the history's filters, the
     * exercise of the progression, or the check-ins of the athlete's page.
     *
     * @return array<string, string>
     */
    private function originQuery(SessionHistoryFilter $history, ?int $progressExercise, bool $wellness): array
    {
        return match (true) {
            null !== $progressExercise => ['exercise' => (string) $progressExercise],
            $wellness => ['wellness' => '1'],
            default => $history->toQuery(),
        };
    }

    /**
     * Where a session's page leads back to (Apple HIG: a pushed page goes back, a close button only closes a modal view):
     * its coach to the athlete's page, its athlete to their history, as they left it; both to the progression
     * on $progressExercise when they come from it, and the coach to the check-ins with $wellness.
     *
     * @return array{url: string, label: TranslatableInterface}
     */
    private function backLink(WorkoutSession $session, SessionHistoryFilter $history, ?int $progressExercise, bool $wellness): array
    {
        $athlete = $session->getAthlete();
        if ($athlete !== $this->getUser() && $this->isGranted(AthleteVoter::VIEW, $athlete)) {
            if ($wellness && null === $progressExercise) {
                return ['url' => $this->generateUrl('app_coaching_athlete_show', ['id' => $athlete->getId(), 'tab' => 'wellness']), 'label' => new TranslatableMessage('workout.back.athlete_wellness', ['%name%' => $athlete->getDisplayName()])];
            }

            return null === $progressExercise
                ? ['url' => $this->generateUrl('app_coaching_athlete_show', ['id' => $athlete->getId(), 'tab' => 'sessions']), 'label' => new TranslatableMessage('workout.back.athlete', ['%name%' => $athlete->getDisplayName()])]
                : ['url' => $this->generateUrl('app_coaching_athlete_show', ['id' => $athlete->getId(), 'tab' => 'progress', 'exercise' => $progressExercise]), 'label' => new TranslatableMessage('workout.back.athlete_progress', ['%name%' => $athlete->getDisplayName()])];
        }

        if (null !== $progressExercise) {
            return ['url' => $this->generateUrl('app_progress', ['exercise' => $progressExercise]), 'label' => new TranslatableMessage('progress.title')];
        }

        return ['url' => $this->generateUrl('app_workout_session_index', $history->toQuery()), 'label' => new TranslatableMessage('workout.history.title')];
    }
}

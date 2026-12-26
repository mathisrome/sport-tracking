<?php

declare(strict_types=1);

namespace App\Service;

use App\Dto\SessionFeedbackData;
use App\Dto\SetDropData;
use App\Dto\SetLogData;
use App\Entity\ProgramDay;
use App\Entity\SessionExercise;
use App\Entity\SetLog;
use App\Entity\User;
use App\Entity\WorkoutSession;
use App\Enum\SetType;
use App\Enum\WeightUnit;
use App\Repository\WorkoutSessionRepository;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Clock\ClockInterface;
use Symfony\Component\Lock\LockFactory;

/**
 * Plays a program day (§4 journey 2, §5.5): launches the session with a copy of the prescription, then
 * stores everything the athlete does as soon as they do it (§8 "séance résiliente"): each set, a skipped
 * exercise, a note, the block on screen. Once the session is completed, the same changes correct it (A6): it is
 * then marked as corrected, unless nothing changed. Rights are checked by the caller (WorkoutSessionVoter).
 */
final readonly class WorkoutSessionRecorder
{
    public function __construct(
        private EntityManagerInterface $entityManager,
        private WorkoutSessionRepository $workoutSessionRepository,
        private ProgramSchedule $schedule,
        private ClockInterface $clock,
        private LockFactory $lockFactory,
        private RestTimerManager $restTimerManager,
        private HealthDataConsent $consent,
    ) {
    }

    /**
     * Name of the lock held while an athlete's sessions are started or ended, one of their days removed, their
     * check-in, notes or feedback saved, or their consent refused (HealthDataConsent::locked()). Never taken twice
     * in one request: the second one would wait for the first.
     */
    public static function lockName(User $athlete): string
    {
        return 'workout-sessions-'.$athlete->getId();
    }

    /**
     * The session to resume: the athlete's session in progress, if it was launched today. One left in
     * progress on an earlier day (never ended with "Fin de séance") is not offered any more.
     */
    public function resumable(User $athlete): ?WorkoutSession
    {
        $session = $this->workoutSessionRepository->findInProgressFor($athlete);

        return $session instanceof WorkoutSession && $session->isStartedOn($this->clock->now()) ? $session : null;
    }

    /**
     * Launches $day, frozen in the current calendar week of its program. An athlete has one session in
     * progress at a time: while today's one is (paused, or launched twice by a double tap), it is returned
     * instead; one left in progress on an earlier day is abandoned.
     */
    public function start(ProgramDay $day): WorkoutSession
    {
        $program = $day->getWeek()->getProgram();
        $lock = $this->lockFactory->createLock(self::lockName($program->getAthlete()));
        $lock->acquire(true);

        try {
            $session = $this->workoutSessionRepository->findInProgressFor($program->getAthlete());
            if ($session instanceof WorkoutSession && $session->isStartedOn($this->clock->now())) {
                return $session;
            }
            $session?->abandon($this->clock->now());

            $session = WorkoutSession::start($day, $this->schedule->currentWeekNumber($program), $this->clock->now());
            $this->entityManager->persist($session);
            $this->entityManager->flush();

            return $session;
        } finally {
            $lock->release();
        }
    }

    /**
     * Logs set $number of $type (or corrects it), the load in $unit (the athlete's profile unit).
     * A new work set ends the rest before it, and may start its own (RestTimerManager); a correction does neither.
     */
    public function logSet(SessionExercise $exercise, SetType $type, int $number, SetLogData $data, WeightUnit $unit): SetLog
    {
        // Together: a set stored without its rest would pass for a correction at the next try.
        return $this->entityManager->wrapInTransaction(function () use ($exercise, $type, $number, $data, $unit): SetLog {
            $logged = $exercise->getSetLog($type, $number);
            $isNew = !$logged instanceof SetLog;
            $dropsBefore = \count($logged?->getDrops() ?? []);
            $set = $this->store($exercise, $type, $number, $data, $unit, $this->clock->now());
            // A set added once the session is over corrects it: nobody rests after it.
            if ($isNew && SetType::Work === $type && $exercise->getSession()->isInProgress()) {
                $this->restTimerManager->onSetLogged($set);
            } elseif (\count($set->getDrops()) > $dropsBefore) {
                $this->restTimerManager->onDropAdded($set);
            }

            return $set;
        });
    }

    /**
     * Logs a set typed without a network (assets/offline_sets.js), performed at $loggedAt. The phone sends it until
     * it gets an answer: logged since (a correction, or the same set already received), it stays as it is. No rest
     * starts after it. When it is the last thing logged, the rest running before it is over and the session resumes on its
     * block, or further; one that comes late, after sets logged with a network, changes neither.
     */
    public function logOfflineSet(SessionExercise $exercise, SetType $type, int $number, SetLogData $data, WeightUnit $unit, \DateTimeImmutable $loggedAt): void
    {
        $session = $exercise->getSession();
        $loggedAt = max($loggedAt, $session->getStartedAt());
        $logged = $exercise->getSetLog($type, $number);
        if ($logged instanceof SetLog && $logged->getLoggedAt() >= $loggedAt) {
            return;
        }

        $isLatest = !array_any(
            $session->getExercises(),
            static fn (SessionExercise $other): bool => array_any(
                [...$other->getSetLogs(SetType::Warmup), ...$other->getSetLogs(SetType::Work)],
                static fn (SetLog $set): bool => $set->getLoggedAt() > $loggedAt,
            ),
        );
        $this->entityManager->wrapInTransaction(function () use ($exercise, $type, $number, $data, $unit, $loggedAt, $logged, $session, $isLatest): void {
            $this->store($exercise, $type, $number, $data, $unit, $loggedAt);
            if (!$isLatest || !$session->isInProgress()) {
                return;
            }
            if (!$logged instanceof SetLog && SetType::Work === $type) {
                $this->restTimerManager->skip($session);
            }
            // The blocks moved through without a network.
            $block = array_find_key($session->getBlocks(), static fn (array $exercises): bool => \in_array($exercise, $exercises, true));
            if (null !== $block) {
                $this->goToBlock($session, max($session->getCurrentBlock(), $block + 1));
            }
        });
    }

    public function removeSet(SessionExercise $exercise, SetType $type, int $number): void
    {
        $logged = $exercise->getSetLog($type, $number) instanceof SetLog;
        $exercise->removeSet($type, $number);
        $this->flushChange($exercise->getSession(), $logged);
    }

    public function setSkipped(SessionExercise $exercise, bool $skipped): void
    {
        $changed = $exercise->isSkipped() !== $skipped;
        $exercise->setSkipped($skipped);
        $this->flushChange($exercise->getSession(), $changed);
    }

    /**
     * Only with the athlete's consent (HealthDataConsent): a note may tell about a pain.
     */
    public function saveNote(SessionExercise $exercise, ?string $note): void
    {
        $this->consent->locked($exercise->getSession()->getAthlete(), function (bool $consented) use ($exercise, $note): void {
            if (!$consented) {
                throw new \LogicException('The athlete has not consented to their health data being kept.');
            }

            $before = $exercise->getAthleteNote();
            $exercise->setAthleteNote($note);
            $this->flushChange($exercise->getSession(), $exercise->getAthleteNote() !== $before);
        });
    }

    /**
     * Shows block $number (1-based): kept, so that the session resumes there after a pause.
     */
    public function goToBlock(WorkoutSession $session, int $number): void
    {
        $session->goToBlock($number);
        $this->entityManager->flush();
    }

    /**
     * "Fin de séance" on the last block: the session is completed, now. Ending it twice keeps the first end.
     * The running rest ends with it. Under the athlete's lock, read again: a session start() abandoned meanwhile stays abandoned.
     */
    public function finish(WorkoutSession $session): void
    {
        $lock = $this->lockFactory->createLock(self::lockName($session->getAthlete()));
        $lock->acquire(true);

        try {
            $this->entityManager->refresh($session);
            $this->entityManager->wrapInTransaction(function () use ($session): void {
                $session->finish($this->clock->now());
                $this->restTimerManager->skip($session);
            });
        } finally {
            $lock->release();
        }
    }

    /**
     * What the athlete felt, given on the summary (A5): session RPE, corrected duration, note. Giving it is
     * the normal end of a session; changing an answer already given corrects the session. Without the athlete's
     * consent (HealthDataConsent), the note stays as it was.
     */
    public function saveFeedback(WorkoutSession $session, SessionFeedbackData $data): void
    {
        $this->consent->locked($session->getAthlete(), function (bool $consented) use ($session, $data): void {
            $before = [$session->getSessionRpe(), $session->getDurationMinutes(), $session->getAthleteNote()];
            $session->recordFeedback($data->sessionRpe, $data->durationMinutes, $consented ? $data->note : $session->getAthleteNote());
            $after = [$session->getSessionRpe(), $session->getDurationMinutes(), $session->getAthleteNote()];

            $changed = array_any($before, static fn (int|string|null $answer, int $index): bool => null !== $answer && $answer !== $after[$index]);
            $this->flushChange($session, $changed);
        });
    }

    private function store(SessionExercise $exercise, SetType $type, int $number, SetLogData $data, WeightUnit $unit, \DateTimeImmutable $loggedAt): SetLog
    {
        $before = $exercise->getSetLog($type, $number)?->getPerformance($unit);
        // Logging a set un-skips its exercise: a change by itself.
        $wasSkipped = $exercise->isSkipped();
        $set = $exercise->logSet(
            $type,
            $number,
            (int) $data->reps,
            $data->toLoad($unit),
            $data->loadLabel(),
            $data->rpeValue(),
            $loggedAt,
            $data->durationSeconds(),
        );
        $set->recordDrops(array_map(
            static fn (SetDropData $drop): array => ['reps' => (int) $drop->reps, 'load' => $drop->toLoad($unit), 'loadLabel' => $drop->loadLabel(), 'rpe' => $drop->rpeValue()],
            $data->filledDrops(),
        ));
        $this->flushChange($exercise->getSession(), $wasSkipped || $set->getPerformance($unit) !== $before);

        return $set;
    }

    /**
     * Stores a change made to $session; one made after its end marks it as corrected (A6).
     */
    private function flushChange(WorkoutSession $session, bool $changed): void
    {
        if ($changed) {
            $session->markCorrected($this->clock->now());
        }
        $this->entityManager->flush();
    }
}

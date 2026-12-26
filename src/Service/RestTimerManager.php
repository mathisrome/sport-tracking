<?php

declare(strict_types=1);

namespace App\Service;

use App\Dto\SessionRest;
use App\Entity\RestTimer;
use App\Entity\SetLog;
use App\Entity\WorkoutSession;
use App\Enum\RestTimerStatus;
use App\Enum\SetType;
use App\Message\RestTimerElapsed;
use App\Message\RestTimerReminder;
use App\Repository\RestTimerRepository;
use App\Repository\SetLogRepository;
use Doctrine\DBAL\LockMode;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Clock\ClockInterface;
use Symfony\Component\Messenger\MessageBusInterface;
use Symfony\Component\Messenger\Stamp\DelayStamp;

/**
 * The rests of a session (§5.7), kept by the server: started after a work set for the time prescribed with its
 * exercise, extended, skipped, and finished by the worker at their end (RestTimerElapsed), announced a little
 * before (RestTimerReminder). A warm-up set has no prescribed rest. Rights are checked by the caller (WorkoutSessionVoter::PLAY).
 *
 * Each change holds the session's row (SELECT … FOR UPDATE) rather than a symfony/lock: the worker runs in
 * another container, out of reach of the file locks of LOCK_DSN.
 */
final readonly class RestTimerManager
{
    public const int EXTENSION_SECONDS = 15;

    public function __construct(
        private EntityManagerInterface $entityManager,
        private RestTimerRepository $restTimerRepository,
        private SetLogRepository $setLogRepository,
        private MessageBusInterface $messageBus,
        private ClockInterface $clock,
    ) {
    }

    /**
     * What the session screen shows, right after a reload too: read from what is stored.
     */
    public function current(WorkoutSession $session): SessionRest
    {
        $now = $this->clock->now();
        $running = $this->restTimerRepository->findRunning($session);
        if ($running instanceof RestTimer) {
            return $running->isDue($now) ? new SessionRest(over: true) : new SessionRest(running: $running);
        }

        $set = $this->setLogRepository->findLastWorkSet($session);
        if (!$set instanceof SetLog) {
            return new SessionRest();
        }
        $timer = $this->restTimerRepository->findLast($session);
        if ($timer instanceof RestTimer && $timer->follows($set)) {
            return new SessionRest(over: RestTimerStatus::Finished === $timer->getStatus());
        }

        return new SessionRest(offered: $this->prescribedRest($set) > 0 ? $set : null);
    }

    /**
     * Starts the rest offered after the last set; nothing when none is (a second tap, another tab).
     */
    public function start(WorkoutSession $session): void
    {
        $this->exclusively($session, function () use ($session): void {
            $set = $this->current($session)->offered;
            if ($set instanceof SetLog) {
                $this->launch($set);
            }
        });
    }

    /**
     * A new work set was logged: the rest before it is over, and its own starts by itself when the athlete
     * chose so in their profile.
     */
    public function onSetLogged(SetLog $set): void
    {
        $session = $set->getSessionExercise()->getSession();
        $this->exclusively($session, function () use ($session, $set): void {
            $this->stopRunning($session);
            if ($session->getAthlete()->isAutoStartRest() && $this->prescribedRest($set) > 0) {
                $this->launch($set);
            }
        });
    }

    /**
     * A drop was added to a set already validated: the rest follows the complete set, so the one running after it
     * starts again. Nothing when none runs, or when it follows another set.
     */
    public function onDropAdded(SetLog $set): void
    {
        $session = $set->getSessionExercise()->getSession();
        $this->exclusively($session, function () use ($session, $set): void {
            $timer = $this->restTimerRepository->findRunning($session);
            if ($timer instanceof RestTimer && $timer->getTriggerSetLog() === $set && !$timer->isDue($this->clock->now())) {
                $this->stopRunning($session);
                $this->launch($set);
            }
        });
    }

    /**
     * "+15 s": the messages already sent come too early and are ignored, others are sent.
     */
    public function extend(WorkoutSession $session): void
    {
        $this->exclusively($session, function () use ($session): void {
            $timer = $this->restTimerRepository->findRunning($session);
            if ($timer instanceof RestTimer && !$timer->isDue($this->clock->now())) {
                $timer->extend(self::EXTENSION_SECONDS, $this->clock->now());
                $this->schedule($timer);
            }
        });
    }

    /**
     * Ends the running rest, if any.
     */
    public function skip(WorkoutSession $session): void
    {
        $this->exclusively($session, fn () => $this->stopRunning($session));
    }

    /**
     * The end announced for a rest has come: ignored when it was skipped, extended, or deleted with its session.
     *
     * @return ?RestTimer the rest that ends here, once
     */
    public function elapse(int $restTimerId): ?RestTimer
    {
        $timer = $this->restTimerRepository->find($restTimerId);
        if (!$timer instanceof RestTimer) {
            return null;
        }

        $elapsed = false;
        $this->exclusively($timer->getSession(), function () use ($timer, &$elapsed): void {
            $this->entityManager->refresh($timer);
            $elapsed = $timer->elapse($this->clock->now());
        });

        return $elapsed ? $timer : null;
    }

    /**
     * The reminder announced for a rest has come: the rest, unless it was skipped, extended, or deleted since.
     */
    public function findNearlyOver(int $restTimerId): ?RestTimer
    {
        $timer = $this->restTimerRepository->find($restTimerId);
        if (!$timer instanceof RestTimer) {
            return null;
        }
        $this->entityManager->refresh($timer);

        return $timer->isNearlyOver($this->clock->now()) ? $timer : null;
    }

    private function launch(SetLog $set): void
    {
        $timer = new RestTimer($set, $this->prescribedRest($set), $this->clock->now());
        $this->entityManager->persist($timer);
        $this->entityManager->flush();
        $this->schedule($timer);
    }

    private function stopRunning(WorkoutSession $session): void
    {
        $this->restTimerRepository->findRunning($session)?->stop($this->clock->now());
        // Now: Doctrine inserts before it updates, and the next rest would break the unique index.
        $this->entityManager->flush();
    }

    private function schedule(RestTimer $timer): void
    {
        $id = (int) $timer->getId();
        $reminderAt = $timer->getReminderAt();
        if ($reminderAt instanceof \DateTimeImmutable) {
            $this->dispatchAt(new RestTimerReminder($id), $reminderAt);
        }
        $this->dispatchAt(new RestTimerElapsed($id), $timer->getEndsAt());
    }

    private function dispatchAt(RestTimerReminder|RestTimerElapsed $message, \DateTimeImmutable $at): void
    {
        $milliseconds = (int) ceil(((float) $at->format('U.u') - (float) $this->clock->now()->format('U.u')) * 1000);
        $this->messageBus->dispatch($message, [new DelayStamp(max(0, $milliseconds))]);
    }

    private function prescribedRest(SetLog $set): int
    {
        return SetType::Work === $set->getType() ? $set->getSessionExercise()->getPrescription()->getRestSeconds() : 0;
    }

    /**
     * @param callable(): mixed $change
     */
    private function exclusively(WorkoutSession $session, callable $change): void
    {
        $this->entityManager->wrapInTransaction(function () use ($session, $change): void {
            $this->entityManager->lock($session, LockMode::PESSIMISTIC_WRITE);
            $change();
        });
    }
}

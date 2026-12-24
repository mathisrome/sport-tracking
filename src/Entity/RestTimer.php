<?php

declare(strict_types=1);

namespace App\Entity;

use App\Enum\RestTimerStatus;
use App\Repository\RestTimerRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

/**
 * A rest taken after a set (§5.5, §5.7), timed by the server: a phone freezes or kills a page's own timer.
 * Its duration is endsAt − startedAt (MCD §4.9), "+15 s" moves endsAt.
 *
 * One running rest by session: MariaDB has no partial index, so the unique index is on runningSession, the
 * session while the rest runs, else NULL (as CoachAthlete::$activeAthlete).
 *
 * The session doesn't know its rests: read them with RestTimerRepository. Written by RestTimerManager only.
 */
#[ORM\Entity(repositoryClass: RestTimerRepository::class)]
#[ORM\UniqueConstraint(name: 'UNIQ_REST_TIMER_RUNNING_SESSION', fields: ['runningSession'])]
class RestTimer
{
    /** The athlete is told this long before the end, unless the whole rest is REMINDER_MIN_REST or shorter. */
    public const int REMINDER_SECONDS = 10;
    private const int REMINDER_MIN_REST = 20;
    /** A worker later than this says nothing: "10 s left" would be wrong, and the end follows. */
    private const int REMINDER_MAX_DELAY = 5;

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private WorkoutSession $session;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(onDelete: 'CASCADE')]
    private ?WorkoutSession $runningSession;

    /** The set it follows; null once that set was deleted, which doesn't stop the rest. */
    #[ORM\ManyToOne]
    #[ORM\JoinColumn(onDelete: 'SET NULL')]
    private ?SetLog $triggerSetLog;

    #[ORM\Column(type: Types::DATETIME_IMMUTABLE)]
    private \DateTimeImmutable $startedAt;

    #[ORM\Column(type: Types::DATETIME_IMMUTABLE)]
    private \DateTimeImmutable $endsAt;

    #[ORM\Column(length: 10, enumType: RestTimerStatus::class)]
    private RestTimerStatus $status = RestTimerStatus::Running;

    public function __construct(SetLog $triggerSetLog, int $seconds, \DateTimeImmutable $now)
    {
        $this->session = $triggerSetLog->getSessionExercise()->getSession();
        $this->runningSession = $this->session;
        $this->triggerSetLog = $triggerSetLog;
        // The columns hold whole seconds: the same instant in memory and once read back.
        $this->startedAt = $now->setMicrosecond(0);
        $this->endsAt = $this->startedAt->modify(\sprintf('+%d seconds', $seconds));
    }

    /**
     * "+15 s"; nothing once the rest is over.
     */
    public function extend(int $seconds, \DateTimeImmutable $now): void
    {
        if ($this->isRunning() && !$this->isDue($now)) {
            $this->endsAt = $this->endsAt->modify(\sprintf('+%d seconds', $seconds));
        }
    }

    /**
     * Ends the rest now, before its end (skipped) or after it (finished, when the worker is late).
     */
    public function stop(\DateTimeImmutable $now): void
    {
        if ($this->isRunning()) {
            $this->close($this->isDue($now) ? RestTimerStatus::Finished : RestTimerStatus::Skipped);
        }
    }

    /**
     * Its end was announced for now: finished, unless it was skipped or extended meanwhile. True when it ends here.
     */
    public function elapse(\DateTimeImmutable $now): bool
    {
        if (!$this->isRunning() || !$this->isDue($now)) {
            return false;
        }
        $this->close(RestTimerStatus::Finished);

        return true;
    }

    /**
     * When the athlete is told that the rest is nearly over; null for a short rest.
     */
    public function getReminderAt(): ?\DateTimeImmutable
    {
        return $this->endsAt->getTimestamp() - $this->startedAt->getTimestamp() > self::REMINDER_MIN_REST
            ? $this->endsAt->modify(\sprintf('-%d seconds', self::REMINDER_SECONDS))
            : null;
    }

    /**
     * Whether a reminder announced for now still holds: not once the rest was skipped or extended.
     */
    public function isNearlyOver(\DateTimeImmutable $now): bool
    {
        $reminderAt = $this->getReminderAt();

        return $this->isRunning() && $reminderAt instanceof \DateTimeImmutable
            && $reminderAt <= $now && $now <= $reminderAt->modify(\sprintf('+%d seconds', self::REMINDER_MAX_DELAY));
    }

    public function isRunning(): bool
    {
        return RestTimerStatus::Running === $this->status;
    }

    public function isDue(\DateTimeImmutable $now): bool
    {
        return $this->endsAt <= $now;
    }

    /**
     * Whether it was taken after $set, the session's last one: its own rest, or the rest of a later set deleted since.
     * Correcting $set after that deletion makes it the later one: its rest is offered again, harmless.
     */
    public function follows(SetLog $set): bool
    {
        return $this->triggerSetLog === $set
            || !$this->triggerSetLog instanceof SetLog && $set->getLoggedAt() <= $this->startedAt;
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getSession(): WorkoutSession
    {
        return $this->session;
    }

    public function getTriggerSetLog(): ?SetLog
    {
        return $this->triggerSetLog;
    }

    public function getStartedAt(): \DateTimeImmutable
    {
        return $this->startedAt;
    }

    public function getEndsAt(): \DateTimeImmutable
    {
        return $this->endsAt;
    }

    public function getStatus(): RestTimerStatus
    {
        return $this->status;
    }

    private function close(RestTimerStatus $status): void
    {
        $this->status = $status;
        $this->runningSession = null;
    }
}

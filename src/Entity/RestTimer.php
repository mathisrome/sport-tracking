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
     * Its end was announced for now: finished, unless it was skipped or extended meanwhile.
     */
    public function elapse(\DateTimeImmutable $now): void
    {
        if ($this->isRunning() && $this->isDue($now)) {
            $this->close(RestTimerStatus::Finished);
        }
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

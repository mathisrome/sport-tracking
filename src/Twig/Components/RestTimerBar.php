<?php

declare(strict_types=1);

namespace App\Twig\Components;

use App\Dto\SessionRest;
use App\Entity\RestTimer;
use App\Entity\SetLog;
use App\Entity\User;
use App\Entity\WorkoutSession;
use App\Security\Voter\WorkoutSessionVoter;
use App\Service\RestTimerManager;
use App\Util\RestDuration;
use Psr\Clock\ClockInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Symfony\Component\Translation\TranslatableMessage;
use Symfony\UX\LiveComponent\Attribute\AsLiveComponent;
use Symfony\UX\LiveComponent\Attribute\LiveAction;
use Symfony\UX\LiveComponent\Attribute\LiveArg;
use Symfony\UX\LiveComponent\Attribute\LiveListener;
use Symfony\UX\LiveComponent\Attribute\LiveProp;
use Symfony\UX\LiveComponent\Attribute\PostHydrate;
use Symfony\UX\LiveComponent\DefaultActionTrait;

/**
 * A4 · The rest between two sets (§5.7), above the block navigation: "Start the rest" with the prescribed
 * time once a work set is logged, then the countdown to the end kept by the server (rest_countdown_controller.js),
 * with "+15 s" and "Skip". Empty the rest of the time.
 *
 * Its requests go to /_components: each one needs WorkoutSessionVoter::VIEW, each action PLAY (no rest while
 * correcting a session that is over).
 */
#[AsLiveComponent]
#[IsGranted(User::ROLE_ATHLETE)]
final class RestTimerBar extends AbstractController
{
    use DefaultActionTrait;

    /** Sent by a set row (SetLogForm) once a work set is logged or deleted. */
    public const string CHANGED = 'rest:changed';

    #[LiveProp]
    public WorkoutSession $session;

    /** What this request did, read out by a screen reader. */
    private ?string $announcement = null;

    /** What takes the focus of the button this request removed: "extend", or "bar" once nothing is left. */
    private ?string $focusTarget = null;

    /** Read once by render; forgotten by each action, since Live may run several on the same instance (_batch). */
    private ?SessionRest $rest = null;

    public function __construct(
        private readonly RestTimerManager $restTimerManager,
        private readonly ClockInterface $clock,
    ) {
    }

    #[PostHydrate]
    public function denyUnlessViewer(): void
    {
        $this->denyAccessUnlessGranted(WorkoutSessionVoter::VIEW, $this->session);
    }

    #[LiveAction]
    public function start(): void
    {
        $this->denyUnlessPlaying();
        $this->restTimerManager->start($this->session);
        $this->rest = null;
        $this->focusTarget = 'extend';
        $this->announceRunning();
    }

    #[LiveAction]
    public function extend(): void
    {
        $this->denyUnlessPlaying();
        $this->restTimerManager->extend($this->session);
        $this->rest = null;
        if ($this->getRest()->running instanceof RestTimer) {
            $this->announcement = 'workout.rest.extended';
        }
    }

    #[LiveAction]
    public function skip(): void
    {
        $this->denyUnlessPlaying();
        $this->restTimerManager->skip($this->session);
        $this->rest = null;
        $this->focusTarget = 'bar';
        $this->announcement = 'workout.rest.skipped';
    }

    /**
     * A set was logged (its rest may have started by itself) or deleted: re-render.
     */
    #[LiveListener(self::CHANGED)]
    public function refresh(#[LiveArg] bool $logged = false): void
    {
        if ($logged) {
            $this->announceRunning();
        }
    }

    public function getRest(): SessionRest
    {
        return $this->rest ??= $this->isGranted(WorkoutSessionVoter::PLAY, $this->session) ? $this->restTimerManager->current($this->session) : new SessionRest();
    }

    /**
     * The prescribed rest on the button: "2 min", "1 min 30", "45 s".
     */
    public function getOfferedDuration(): ?TranslatableMessage
    {
        $set = $this->getRest()->offered;

        return $set instanceof SetLog ? RestDuration::label($set->getSessionExercise()->getPrescription()->getRestSeconds()) : null;
    }

    /**
     * The server's time in milliseconds: the browser counts from it, not from its own clock.
     */
    public function getNow(): int
    {
        return (int) $this->clock->now()->format('Uv');
    }

    /**
     * How long before the end the athlete is told, in milliseconds; 0 for a short rest.
     */
    public function getRemindBefore(): int
    {
        $running = $this->getRest()->running;
        $reminderAt = $running?->getReminderAt();

        return $running instanceof RestTimer && $reminderAt instanceof \DateTimeImmutable ? ($running->getEndsAt()->getTimestamp() - $reminderAt->getTimestamp()) * 1000 : 0;
    }

    /**
     * The time left as first shown ("1:59"), before the browser takes over.
     */
    public function getCountdown(): string
    {
        $endsAt = $this->getRest()->running?->getEndsAt();
        $seconds = $endsAt instanceof \DateTimeImmutable ? max(0, (int) ceil(($endsAt->getTimestamp() * 1000 - $this->getNow()) / 1000)) : 0;

        return \sprintf('%d:%02d', intdiv($seconds, 60), $seconds % 60);
    }

    public function getAnnouncement(): ?string
    {
        return $this->announcement;
    }

    public function getFocusTarget(): ?string
    {
        return $this->focusTarget;
    }

    private function announceRunning(): void
    {
        if ($this->getRest()->running instanceof RestTimer) {
            $this->announcement = 'workout.rest.running';
        }
    }

    private function denyUnlessPlaying(): void
    {
        $this->denyAccessUnlessGranted(WorkoutSessionVoter::PLAY, $this->session);
    }
}

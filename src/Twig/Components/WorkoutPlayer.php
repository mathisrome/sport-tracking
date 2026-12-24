<?php

declare(strict_types=1);

namespace App\Twig\Components;

use App\Entity\SessionExercise;
use App\Entity\User;
use App\Entity\WorkoutSession;
use App\Security\Voter\WorkoutSessionVoter;
use App\Service\WorkoutSessionRecorder;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Symfony\UX\LiveComponent\Attribute\AsLiveComponent;
use Symfony\UX\LiveComponent\Attribute\LiveAction;
use Symfony\UX\LiveComponent\Attribute\LiveProp;
use Symfony\UX\LiveComponent\Attribute\PostHydrate;
use Symfony\UX\LiveComponent\DefaultActionTrait;

/**
 * A4 · A session, one block at a time (§5.6): progression ("3/11"), the block's exercises (children
 * SessionExerciseCard, keyed by exercise, then SessionBlockRounds when they are several), previous / next block, and "Fin de séance" on the last block
 * (a classic POST form, WorkoutSessionController::finish()). The block on screen is stored on each
 * move, so that a paused session resumes there. A session that is over opens on its first block, or on
 * the one its page asks for ($block), to be read or corrected (A6).
 *
 * Its requests go to /_components: each one needs WorkoutSessionVoter::VIEW; a move is stored for
 * whoever may PLAY, and only browsed (not stored) for the coach, or once the session is over.
 */
#[AsLiveComponent]
#[IsGranted(User::ROLE_ATHLETE)]
final class WorkoutPlayer extends AbstractController
{
    use DefaultActionTrait;

    #[LiveProp]
    public WorkoutSession $session;

    /** The block shown to a viewer who doesn't play (the coach, or a session that is over): not stored, they only browse. */
    #[LiveProp]
    public ?int $browsed = null;

    public function __construct(
        private readonly WorkoutSessionRecorder $recorder,
    ) {
    }

    public function mount(WorkoutSession $session, ?int $block = null): void
    {
        $this->session = $session;
        $this->browsed = $session->isInProgress() ? null : $block ?? 1;
    }

    #[LiveAction]
    public function previous(): void
    {
        $this->move(-1);
    }

    #[LiveAction]
    public function next(): void
    {
        $this->move(1);
    }

    /**
     * Every request of the component, actions or re-renders, is for a viewer of the session.
     */
    #[PostHydrate]
    public function denyUnlessViewer(): void
    {
        $this->denyAccessUnlessGranted(WorkoutSessionVoter::VIEW, $this->session);
    }

    public function getBlockNumber(): int
    {
        return null === $this->browsed ? $this->session->getCurrentBlock() : max(1, min($this->browsed, $this->getBlockCount()));
    }

    public function getBlockCount(): int
    {
        return \count($this->session->getBlocks());
    }

    /**
     * @return list<SessionExercise>
     */
    public function getExercises(): array
    {
        return $this->session->getBlocks()[$this->getBlockNumber() - 1] ?? [];
    }

    /**
     * Several exercises performed in alternation (Bi Set, Superset…): their sets are entered round by round.
     */
    public function isGrouped(): bool
    {
        return \count($this->getExercises()) > 1;
    }

    public function isFirst(): bool
    {
        return 1 === $this->getBlockNumber();
    }

    public function isLast(): bool
    {
        return $this->getBlockNumber() >= $this->getBlockCount();
    }

    public function canPlay(): bool
    {
        return $this->isGranted(WorkoutSessionVoter::PLAY, $this->session);
    }

    /**
     * "Fin de séance" is offered on the last block only, to whoever plays (§4 journey 2).
     */
    public function canFinish(): bool
    {
        return $this->isLast() && $this->canPlay();
    }

    private function move(int $offset): void
    {
        $number = $this->getBlockNumber() + $offset;

        if ($this->canPlay()) {
            $this->recorder->goToBlock($this->session, $number);
        } else {
            $this->browsed = max(1, min($number, $this->getBlockCount()));
        }
    }
}

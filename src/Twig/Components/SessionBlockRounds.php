<?php

declare(strict_types=1);

namespace App\Twig\Components;

use App\Dto\SessionRound;
use App\Entity\SessionExercise;
use App\Entity\User;
use App\Entity\WorkoutSession;
use App\Enum\Locale;
use App\Enum\SetType;
use App\Security\Voter\WorkoutSessionVoter;
use App\Service\BlockRoundPlanner;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Symfony\Component\Translation\LocaleSwitcher;
use Symfony\UX\LiveComponent\Attribute\AsLiveComponent;
use Symfony\UX\LiveComponent\Attribute\LiveAction;
use Symfony\UX\LiveComponent\Attribute\LiveArg;
use Symfony\UX\LiveComponent\Attribute\LiveListener;
use Symfony\UX\LiveComponent\Attribute\LiveProp;
use Symfony\UX\LiveComponent\Attribute\PostHydrate;
use Symfony\UX\LiveComponent\DefaultActionTrait;

/**
 * A4 · The work sets of a grouped block (Bi Set, Superset…, §5.6), in the order they are performed: round
 * by round (BlockRoundPlanner), one row per set (children SetLogForm), with the rest prescribed after each.
 * Below the block's compact cards (SessionExerciseCard), which keep the warm-up, the note and "Skip".
 *
 * A set added to an exercise makes it one round longer; as on the card, the added row is stored only once
 * its set is logged, and removed with "Delete" until then.
 *
 * Its requests go to /_components: each one needs WorkoutSessionVoter::VIEW, each action LOG.
 */
#[AsLiveComponent]
#[IsGranted(User::ROLE_ATHLETE)]
final class SessionBlockRounds extends AbstractController
{
    use DefaultActionTrait;

    #[LiveProp]
    public WorkoutSession $session;

    /** The block shown, 1-based. */
    #[LiveProp]
    public int $blockNumber = 1;

    /** @var array<int, int> work rows shown at least, by exercise position, raised by addSet() */
    #[LiveProp]
    public array $workRows = [];

    /** Position of the exercise whose row just went away with the focused "Delete": this render moves the focus. */
    private ?int $removedPosition = null;

    /** Position of the exercise a row was just added to: its button, disabled during the request, takes the focus back. */
    private ?int $addedPosition = null;

    public function __construct(
        private readonly BlockRoundPlanner $blockRoundPlanner,
        private readonly LocaleSwitcher $localeSwitcher,
    ) {
    }

    #[PostHydrate]
    public function denyUnlessViewer(): void
    {
        $this->denyAccessUnlessGranted(WorkoutSessionVoter::VIEW, $this->session);
    }

    #[LiveAction]
    public function addSet(#[LiveArg] int $position): void
    {
        $this->denyUnlessLogging();
        $exercise = $this->exerciseAt($position);
        if ($exercise instanceof SessionExercise) {
            $this->workRows[$position] = $exercise->countSetRows(SetType::Work, $this->shownRows($position)) + 1;
            $this->addedPosition = $position;
        }
    }

    /**
     * "Delete" under the last empty added row of an exercise. Ignored unless the row is still the removable
     * one (a set logged meanwhile stays).
     */
    #[LiveAction]
    public function removeRow(#[LiveArg] int $position, #[LiveArg] int $number): void
    {
        $this->denyUnlessLogging();
        $exercise = $this->exerciseAt($position);
        if ($exercise instanceof SessionExercise && $number === $this->getRemovableRow($exercise)) {
            $this->onSetRemoved($position, $number);
        }
    }

    /**
     * An added row was logged, or an exercise skipped or resumed: re-render.
     */
    #[LiveListener('set:logged')]
    #[LiveListener('exercise:skip-changed')]
    public function refresh(): void
    {
    }

    /**
     * A row deleted its logged set: the last added row goes away, the others stay.
     */
    #[LiveListener('set:removed')]
    public function onSetRemoved(#[LiveArg] int $position, #[LiveArg] int $number): void
    {
        if ($number === $this->shownRows($position)) {
            $this->workRows[$position] = $number - 1;
            $this->removedPosition = $position;
        }
    }

    /**
     * @return list<SessionRound>
     */
    public function getRounds(): array
    {
        return $this->blockRoundPlanner->rounds($this->getExercises(), $this->workRows);
    }

    /**
     * @return list<SessionExercise>
     */
    public function getExercises(): array
    {
        return $this->session->getBlocks()[$this->blockNumber - 1] ?? [];
    }

    public function getName(SessionExercise $exercise): string
    {
        return $exercise->getExercise()->getDisplayName(Locale::resolve($this->localeSwitcher->getLocale()));
    }

    public function getRemovableRow(SessionExercise $exercise): ?int
    {
        return $exercise->getRemovableRow(SetType::Work, $this->shownRows($exercise->getPosition()));
    }

    /**
     * After a removal, what takes the focus that went with the "Delete" pressed: the exercise's row now
     * removable ("remove-2-4"), else its add button ("add-2"). After an addition, the add button pressed.
     * Null on any other render.
     */
    public function getFocusTarget(): ?string
    {
        if (null !== $this->addedPosition) {
            return 'add-'.$this->addedPosition;
        }
        $exercise = null === $this->removedPosition ? null : $this->exerciseAt($this->removedPosition);
        if (!$exercise instanceof SessionExercise || !$this->canLog()) {
            return null;
        }
        $removable = $this->getRemovableRow($exercise);

        return null === $removable ? 'add-'.$this->removedPosition : \sprintf('remove-%d-%d', $this->removedPosition, $removable);
    }

    public function canLog(): bool
    {
        return $this->isGranted(WorkoutSessionVoter::LOG, $this->session);
    }

    private function shownRows(int $position): int
    {
        return $this->workRows[$position] ?? 0;
    }

    private function exerciseAt(int $position): ?SessionExercise
    {
        return array_find($this->getExercises(), static fn (SessionExercise $exercise): bool => $exercise->getPosition() === $position);
    }

    private function denyUnlessLogging(): void
    {
        $this->denyAccessUnlessGranted(WorkoutSessionVoter::LOG, $this->session);
    }
}

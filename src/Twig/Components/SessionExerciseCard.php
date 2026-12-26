<?php

declare(strict_types=1);

namespace App\Twig\Components;

use App\Dto\PrescribedExerciseRow;
use App\Dto\PreviousPerformance;
use App\Dto\SessionSetRow;
use App\Entity\SessionExercise;
use App\Entity\User;
use App\Enum\Locale;
use App\Enum\SetType;
use App\Security\Voter\WorkoutSessionVoter;
use App\Service\PreviousSetsProvider;
use App\Service\WorkoutSessionRecorder;
use App\ValueObject\YouTubeVideo;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Symfony\Component\Translation\LocaleSwitcher;
use Symfony\UX\LiveComponent\Attribute\AsLiveComponent;
use Symfony\UX\LiveComponent\Attribute\LiveAction;
use Symfony\UX\LiveComponent\Attribute\LiveArg;
use Symfony\UX\LiveComponent\Attribute\LiveListener;
use Symfony\UX\LiveComponent\Attribute\LiveProp;
use Symfony\UX\LiveComponent\Attribute\PostHydrate;
use Symfony\UX\LiveComponent\ComponentToolsTrait;
use Symfony\UX\LiveComponent\DefaultActionTrait;

/**
 * A4 · One exercise of the block on screen: its prescription (muscle, letter, technique, warm-up,
 * sets × reps, tempo, rest, target RPE, coach notes), the exercise's video and instructions (a
 * drawer, its player loaded only once opened), its sets (children SetLogForm, one per row:
 * warm-up rows first, then the work rows), what the athlete did last time (§5.8, a drawer opened from
 * the card's menu, like the video) and what the athlete may do besides logging: add a warm-up
 * set or a set, skip the exercise, leave a note (saved when the field is left).
 *
 * The rows shown are the prescribed sets (the minimum of a warm-up range), or as many as were logged, plus those added on this screen;
 * an added row is stored only once its set is logged. Until then, the last one is removed by the card
 * ("Delete" under it, removeRow()); a logged set is deleted by its own row.
 *
 * In a grouped block (§5.6), the card is compact: its work rows are in SessionBlockRounds, round by round.
 *
 * Its requests go to /_components: each one needs WorkoutSessionVoter::VIEW, each action LOG.
 */
#[AsLiveComponent]
#[IsGranted(User::ROLE_ATHLETE)]
final class SessionExerciseCard extends AbstractController
{
    use ComponentToolsTrait;
    use DefaultActionTrait;

    #[LiveProp]
    public SessionExercise $exercise;

    /** One of several exercises performed in alternation: a compact card, without its work rows. */
    #[LiveProp]
    public bool $grouped = false;

    /** Work rows shown at least, raised by addSet(); an added row is counted once, logged or not. */
    #[LiveProp]
    public int $workRows = 0;

    /** Warm-up rows shown at least, raised by addWarmup(). */
    #[LiveProp]
    public int $warmupRows = 0;

    /** The note being typed, stored by saveNote() when the field is left. */
    #[LiveProp(writable: true)]
    public string $note = '';

    /** The type of the row that just went away with the focused "Delete": this render moves the focus. A row that stays (a prescribed set emptied) moves nothing. */
    private ?SetType $removedType = null;

    /** The button that takes the focus lost by the one pressed: itself, disabled during the request ("add-work"), or the one in its place ("unskip"). */
    private ?string $pressedTarget = null;

    /** Last time on this exercise, read once per render: false when it was never done. */
    private PreviousPerformance|false|null $previous = null;

    public function __construct(
        private readonly WorkoutSessionRecorder $recorder,
        private readonly LocaleSwitcher $localeSwitcher,
        private readonly PreviousSetsProvider $previousSetsProvider,
    ) {
    }

    public function mount(SessionExercise $exercise): void
    {
        $this->exercise = $exercise;
        $this->note = $exercise->getAthleteNote() ?? '';
    }

    #[PostHydrate]
    public function denyUnlessViewer(): void
    {
        $this->denyAccessUnlessGranted(WorkoutSessionVoter::VIEW, $this->exercise->getSession());
    }

    #[LiveAction]
    public function addSet(): void
    {
        $this->denyUnlessLogging();
        $this->workRows = \count($this->getWorkNumbers()) + 1;
        $this->pressedTarget = 'add-work';
    }

    #[LiveAction]
    public function addWarmup(): void
    {
        $this->denyUnlessLogging();
        $this->warmupRows = \count($this->getWarmupNumbers()) + 1;
        $this->pressedTarget = 'add-warmup';
    }

    /**
     * An added row logged a set, or a set logged on a skipped exercise un-skipped it: re-render, the row is no
     * longer removed, the exercise no longer skipped.
     */
    #[LiveListener('set:logged')]
    #[LiveListener('exercise:skip-changed')]
    public function refresh(): void
    {
    }

    /**
     * "Delete" under the last empty added row: the row goes away. Here rather than in the row, so that
     * the row before it, now the last one, shows "Delete" in this same re-render, without its own request.
     * Ignored unless the row is still the removable one (a set logged meanwhile stays).
     */
    #[LiveAction]
    public function removeRow(#[LiveArg] string $type, #[LiveArg] int $number): void
    {
        $this->denyUnlessLogging();
        $removable = match (SetType::tryFrom($type)) {
            SetType::Warmup => $this->getRemovableWarmup(),
            SetType::Work => $this->getRemovableWork(),
            null => null,
        };
        if ($number === $removable) {
            $this->onSetRemoved($type, $number);
        }
    }

    /**
     * A row deleted its logged set: the last added row goes away, the others stay.
     */
    #[LiveListener('set:removed')]
    public function onSetRemoved(#[LiveArg] string $type, #[LiveArg] int $number): void
    {
        if (SetType::Warmup->value === $type && $number === $this->warmupRows) {
            $this->warmupRows = $number - 1;
            $this->removedType = $this->exercise->isAddedRow(SetType::Warmup, $number) ? SetType::Warmup : null;
        } elseif (SetType::Work->value === $type && $number === $this->workRows) {
            $this->workRows = $number - 1;
            $this->removedType = $this->exercise->isAddedRow(SetType::Work, $number) ? SetType::Work : null;
        }
    }

    #[LiveAction]
    public function skip(): void
    {
        $this->denyUnlessLogging();
        $this->changeSkipped(true);
        $this->pressedTarget = 'unskip';
    }

    #[LiveAction]
    public function unskip(): void
    {
        $this->denyUnlessLogging();
        $this->changeSkipped(false);
        $this->pressedTarget = 'skip';
    }

    #[LiveAction]
    public function saveNote(): void
    {
        $this->denyUnlessLogging();
        if (!$this->canWriteNote()) {
            throw $this->createAccessDeniedException('The athlete has not consented to their health data being kept.');
        }
        $this->recorder->saveNote($this->exercise, mb_substr($this->note, 0, SessionExercise::NOTE_MAX_LENGTH));
        $this->note = $this->exercise->getAthleteNote() ?? '';
    }

    /**
     * The prescription summed up, as on the program (sets × reps, rest, technique).
     */
    public function getRow(): PrescribedExerciseRow
    {
        return PrescribedExerciseRow::ofSession($this->exercise, Locale::resolve($this->localeSwitcher->getLocale()));
    }

    /**
     * The exercise's video, shown in the drawer opened by "Video" (§6.2 A4).
     */
    public function getVideo(): ?YouTubeVideo
    {
        return $this->exercise->getExercise()->getVideo();
    }

    /**
     * The exercise's instructions in the user's language, else in the other one.
     */
    public function getInstructions(): ?string
    {
        return $this->exercise->getExercise()->getInstructions(Locale::resolve($this->localeSwitcher->getLocale()));
    }

    /**
     * The warm-up rows to fill; for whoever only reads, those done: an empty one would say nothing more.
     *
     * @return list<int> numbers of the warm-up rows
     */
    public function getWarmupNumbers(): array
    {
        return $this->numbers($this->canLog() ? $this->exercise->countSetRows(SetType::Warmup, $this->warmupRows) : $this->exercise->getLastSetNumber(SetType::Warmup));
    }

    /**
     * @return list<int> numbers of the work rows
     */
    public function getWorkNumbers(): array
    {
        return $this->numbers($this->exercise->countSetRows(SetType::Work, $this->workRows));
    }

    /**
     * The rows in order, warm-up first, each with whether the card offers "Delete" under it and focuses it.
     * The warm-up alone in a grouped block.
     *
     * @return list<SessionSetRow>
     */
    public function getSetRows(): array
    {
        $rows = [];
        $focus = $this->getFocusTarget();
        foreach ([
            [SetType::Warmup, $this->getWarmupNumbers(), $this->getRemovableWarmup()],
            [SetType::Work, $this->grouped ? [] : $this->getWorkNumbers(), $this->getRemovableWork()],
        ] as [$type, $numbers, $removable]) {
            foreach ($numbers as $number) {
                $rows[] = new SessionSetRow($type, $number, $number === $removable, $focus === \sprintf('remove-%s-%d', $type->value, $number));
            }
        }

        return $rows;
    }

    /**
     * After a removal, what takes the focus that went with the "Delete" pressed: the "Delete" of the row
     * of the same type now removable ("remove-work-4"), else that type's add button ("add-work"). After an
     * addition, the add button pressed; after "Skip", "Resume" in its place, and back. Null on any other render.
     */
    public function getFocusTarget(): ?string
    {
        if (null !== $this->pressedTarget) {
            return $this->pressedTarget;
        }
        if (!$this->removedType instanceof SetType || !$this->canLog()) {
            return null;
        }
        $removable = SetType::Warmup === $this->removedType ? $this->getRemovableWarmup() : $this->getRemovableWork();

        return null !== $removable ? \sprintf('remove-%s-%d', $this->removedType->value, $removable) : 'add-'.$this->removedType->value;
    }

    /**
     * The warm-up row that may be removed: the last one, empty and past the minimum prescribed.
     */
    public function getRemovableWarmup(): ?int
    {
        return $this->exercise->getRemovableRow(SetType::Warmup, $this->warmupRows);
    }

    /**
     * The work row that may be removed: the last one, empty and past the prescribed sets.
     */
    public function getRemovableWork(): ?int
    {
        return $this->exercise->getRemovableRow(SetType::Work, $this->workRows);
    }

    public function canLog(): bool
    {
        return $this->isGranted(WorkoutSessionVoter::LOG, $this->exercise->getSession());
    }

    /**
     * A note may tell about a pain: only with the athlete's consent (HealthDataConsent).
     */
    public function canWriteNote(): bool
    {
        return $this->canLog() && $this->exercise->getSession()->getAthlete()->hasHealthDataConsent();
    }

    /**
     * What the athlete did last time on this exercise (§5.8), for their "Last session" drawer; null
     * the first time. Only for whoever logs: the coach's read-only view has no such drawer.
     */
    public function getPrevious(): ?PreviousPerformance
    {
        $this->previous ??= ($this->canLog() ? $this->previousSetsProvider->getPreviousPerformance($this->exercise, $this->exercise->getSession()->getAthlete()) : null) ?? false;

        return $this->previous ?: null;
    }

    private function denyUnlessLogging(): void
    {
        $this->denyAccessUnlessGranted(WorkoutSessionVoter::LOG, $this->exercise->getSession());
    }

    /**
     * The rounds of a grouped block leave a skipped exercise out: they are told.
     */
    private function changeSkipped(bool $skipped): void
    {
        $this->recorder->setSkipped($this->exercise, $skipped);
        if ($this->grouped) {
            $this->emit('exercise:skip-changed', componentName: 'SessionBlockRounds');
        }
    }

    /**
     * @return list<int>
     */
    private function numbers(int $count): array
    {
        return $count > 0 ? range(1, $count) : [];
    }
}

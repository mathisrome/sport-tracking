<?php

declare(strict_types=1);

namespace App\Twig\Components;

use App\Dto\PrescribedExerciseRow;
use App\Dto\PreviousPerformance;
use App\Dto\SessionSetRow;
use App\Entity\SessionExercise;
use App\Entity\SetLog;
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
use Symfony\UX\LiveComponent\DefaultActionTrait;

/**
 * A4 · One exercise of the block on screen: its prescription (muscle, letter, technique, warm-up,
 * sets × reps, tempo, rest, target RPE, coach notes), the exercise's video and instructions (a
 * drawer, its player loaded only once opened), its sets (children SetLogForm, one per row:
 * warm-up rows first, then the work rows), what the athlete did last time (§5.8, a drawer opened from
 * the card's menu, like the video) and what the athlete may do besides logging: add a warm-up
 * set or a set, skip the exercise, leave a note (saved when the field is left).
 *
 * The rows shown are the prescribed sets, or as many as were logged, plus those added on this screen;
 * an added row is stored only once its set is logged. Until then, the last one is removed by the card
 * ("Delete" under it, removeRow()); a logged set is deleted by its own row.
 *
 * Its requests go to /_components: each one needs WorkoutSessionVoter::VIEW, each action LOG.
 */
#[AsLiveComponent]
#[IsGranted(User::ROLE_ATHLETE)]
final class SessionExerciseCard extends AbstractController
{
    use DefaultActionTrait;

    #[LiveProp]
    public SessionExercise $exercise;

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
    }

    #[LiveAction]
    public function addWarmup(): void
    {
        $this->denyUnlessLogging();
        $this->warmupRows = \count($this->getWarmupNumbers()) + 1;
    }

    /**
     * A row logged a set: re-render, the exercise may no longer be skipped, an added row no longer removed.
     */
    #[LiveListener('set:logged')]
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
            $this->removedType = SetType::Warmup;
        } elseif (SetType::Work->value === $type && $number === $this->workRows) {
            $this->workRows = $number - 1;
            $this->removedType = SetType::Work;
        }
    }

    #[LiveAction]
    public function skip(): void
    {
        $this->denyUnlessLogging();
        $this->recorder->setSkipped($this->exercise, true);
    }

    #[LiveAction]
    public function unskip(): void
    {
        $this->denyUnlessLogging();
        $this->recorder->setSkipped($this->exercise, false);
    }

    #[LiveAction]
    public function saveNote(): void
    {
        $this->denyUnlessLogging();
        $this->recorder->saveNote($this->exercise, mb_substr($this->note, 0, SessionExercise::NOTE_MAX_LENGTH));
        $this->note = $this->exercise->getAthleteNote() ?? '';
    }

    /**
     * The prescription summed up, as on the program (sets × reps, rest, technique).
     */
    public function getRow(): PrescribedExerciseRow
    {
        return new PrescribedExerciseRow(
            (int) $this->exercise->getId(),
            $this->exercise->getLetter(),
            $this->exercise->getExercise()->getDisplayName(Locale::resolve($this->localeSwitcher->getLocale())),
            $this->exercise->getPrescription(),
        );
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
     * @return list<int> numbers of the warm-up rows
     */
    public function getWarmupNumbers(): array
    {
        return $this->numbers(max($this->exercise->getLastSetNumber(SetType::Warmup), $this->warmupRows));
    }

    /**
     * @return list<int> numbers of the work rows
     */
    public function getWorkNumbers(): array
    {
        return $this->numbers(max($this->exercise->getPrescription()->getSets(), $this->exercise->getLastSetNumber(SetType::Work), $this->workRows));
    }

    /**
     * The rows in order, warm-up first, each with whether the card offers "Delete" under it and focuses it.
     *
     * @return list<SessionSetRow>
     */
    public function getSetRows(): array
    {
        $rows = [];
        $focus = $this->getFocusTarget();
        foreach ([
            [SetType::Warmup, $this->getWarmupNumbers(), $this->getRemovableWarmup()],
            [SetType::Work, $this->getWorkNumbers(), $this->getRemovableWork()],
        ] as [$type, $numbers, $removable]) {
            foreach ($numbers as $number) {
                $rows[] = new SessionSetRow($type, $number, $number === $removable, $focus === \sprintf('remove-%s-%d', $type->value, $number));
            }
        }

        return $rows;
    }

    /**
     * After a removal, what takes the focus that went with the "Delete" pressed: the "Delete" of the row
     * of the same type now removable ("remove-work-4"), else that type's add button ("add-work"); null
     * on any other render.
     */
    public function getFocusTarget(): ?string
    {
        if (!$this->removedType instanceof SetType || !$this->canLog()) {
            return null;
        }
        $removable = SetType::Warmup === $this->removedType ? $this->getRemovableWarmup() : $this->getRemovableWork();

        return null !== $removable ? \sprintf('remove-%s-%d', $this->removedType->value, $removable) : 'add-'.$this->removedType->value;
    }

    /**
     * The warm-up row that may be removed: the last one, when it is empty (none prescribed in rows).
     */
    public function getRemovableWarmup(): ?int
    {
        return $this->removableRow(SetType::Warmup, $this->getWarmupNumbers(), 0);
    }

    /**
     * The work row that may be removed: the last one, empty and past the prescribed sets.
     */
    public function getRemovableWork(): ?int
    {
        return $this->removableRow(SetType::Work, $this->getWorkNumbers(), $this->exercise->getPrescription()->getSets());
    }

    public function canLog(): bool
    {
        return $this->isGranted(WorkoutSessionVoter::LOG, $this->exercise->getSession());
    }

    /**
     * What the athlete did last time on this exercise (§5.8), for their "Last session" drawer; null
     * the first time. Only for whoever logs: the coach's read-only view has no such drawer.
     */
    public function getPrevious(): ?PreviousPerformance
    {
        $this->previous ??= ($this->canLog() ? $this->previousSetsProvider->getPreviousPerformance($this->exercise) : null) ?? false;

        return $this->previous ?: null;
    }

    private function denyUnlessLogging(): void
    {
        $this->denyAccessUnlessGranted(WorkoutSessionVoter::LOG, $this->exercise->getSession());
    }

    /**
     * @param list<int> $numbers
     */
    private function removableRow(SetType $type, array $numbers, int $prescribed): ?int
    {
        $last = [] === $numbers ? null : array_last($numbers);

        return null !== $last && $last > $prescribed && !$this->exercise->getSetLog($type, $last) instanceof SetLog ? $last : null;
    }

    /**
     * @return list<int>
     */
    private function numbers(int $count): array
    {
        return $count > 0 ? range(1, $count) : [];
    }
}

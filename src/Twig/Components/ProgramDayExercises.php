<?php

declare(strict_types=1);

namespace App\Twig\Components;

use App\Dto\DayVolume;
use App\Dto\ExerciseOption;
use App\Dto\PrescribedExerciseRow;
use App\Dto\RemovedExercise;
use App\Entity\Exercise;
use App\Entity\ProgramDay;
use App\Entity\ProgramExercise;
use App\Entity\User;
use App\Enum\Locale;
use App\Enum\SetTechnique;
use App\Repository\ExerciseRepository;
use App\Security\Voter\ExerciseVoter;
use App\Security\Voter\ProgramVoter;
use App\Service\ExerciseLibrary;
use App\Service\MuscleVolumeCalculator;
use App\Service\ProgramEditor;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpKernel\Exception\UnprocessableEntityHttpException;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Symfony\Component\Translation\LocaleSwitcher;
use Symfony\UX\LiveComponent\Attribute\AsLiveComponent;
use Symfony\UX\LiveComponent\Attribute\LiveAction;
use Symfony\UX\LiveComponent\Attribute\LiveArg;
use Symfony\UX\LiveComponent\Attribute\LiveListener;
use Symfony\UX\LiveComponent\Attribute\LiveProp;
use Symfony\UX\LiveComponent\ComponentToolsTrait;
use Symfony\UX\LiveComponent\DefaultActionTrait;

/**
 * C3 · The exercises of a program day (§5.4) as compact rows (letter, name, sets × reps, rest…), the
 * prescription of one exercise being edited in a side panel (child ProgramExerciseForm, keyed by
 * exercise). Adding (Combobox of the library, under the last row) opens the new exercise's panel;
 * reordering (drag and drop, or the row menu), grouping consecutive exercises into a block (§5.6, from the
 * row menu: "Group with C", "Remove from the block") and removing (undoable) are actions, in the editor
 * ($editMode). Read-only rows on A2 and for whoever may not edit the program. On top of the day, the day's
 * sets per muscle (MuscleVolumeCalculator), folded to one line, recomputed on every re-render: each action,
 * and each prescription saved in the panel (`exercise:saved`), updates it.
 *
 * Rendered by ProgramDays for its selected day. Its requests go to /_components: every action that changes
 * the day checks ProgramVoter::EDIT on the day's program, looks the row up among the day's own exercises,
 * and only prescribes a library exercise the user may see (toggleVolume only folds the recap, for the
 * author and the athlete alike).
 */
#[AsLiveComponent]
#[IsGranted(User::ROLE_ATHLETE)]
final class ProgramDayExercises extends AbstractController
{
    use ComponentToolsTrait;
    use DefaultActionTrait;

    /** Told to the parent (ProgramDays) when the day has one exercise more or less. */
    public const string COUNT_CHANGED = 'day:exercise-count-changed';

    #[LiveProp]
    public ProgramDay $day;

    /** In the editor (C3) rather than the read view (A2), given by ProgramDays. */
    #[LiveProp]
    public bool $editMode = false;

    /** Id of the exercise whose panel is open. */
    #[LiveProp]
    public ?int $editing = null;

    /** The exercise just removed, until the next action: "Removed · Undo". */
    #[LiveProp(useSerializerForHydration: true)]
    public ?RemovedExercise $removed = null;

    /** The volume per muscle unfolded, kept across re-renders. */
    #[LiveProp]
    public bool $volumeOpen = false;

    /** What takes the focus of the button this request removed: "undo" once an exercise is removed, "menu-12" (its id) once it is restored or its block undone. */
    private ?string $focusTarget = null;

    private ?bool $editable = null;

    public function __construct(
        private readonly ProgramEditor $editor,
        private readonly ExerciseLibrary $exerciseLibrary,
        private readonly ExerciseRepository $exerciseRepository,
        private readonly LocaleSwitcher $localeSwitcher,
        private readonly MuscleVolumeCalculator $muscleVolumeCalculator,
    ) {
    }

    /**
     * Appends a library exercise and opens its panel.
     */
    #[LiveAction]
    public function add(#[LiveArg] int $exercise): void
    {
        $this->denyUnlessEditable();
        $libraryExercise = $this->exerciseRepository->find($exercise);
        if (!$libraryExercise instanceof Exercise) {
            throw $this->createNotFoundException('No such exercise.');
        }
        $this->denyAccessUnlessGranted(ExerciseVoter::VIEW, $libraryExercise);

        $this->removed = null;
        $this->editing = $this->editor->addExercise($this->day, $libraryExercise)->getId();
        $this->emitUp(self::COUNT_CHANGED);
    }

    /**
     * Opens the panel of an exercise (a row, or the panel's previous / next).
     */
    #[LiveAction]
    #[LiveListener('exercise:edit')]
    public function edit(#[LiveArg] int $id): void
    {
        $this->denyUnlessEditable();
        $this->removed = null;
        $this->editing = $this->exercise($id)->getId();
    }

    #[LiveListener('exercise:closed')]
    public function close(): void
    {
        $this->editing = null;
    }

    /**
     * A prescription was saved in the panel: re-render the rows from it (nothing else to do).
     */
    #[LiveListener('exercise:saved')]
    public function refresh(): void
    {
        $this->denyUnlessEditable();
    }

    #[LiveAction]
    public function move(#[LiveArg] int $id, #[LiveArg] int $offset): void
    {
        $this->denyUnlessEditable();
        $this->removed = null;
        $this->editor->moveExercise($this->exercise($id), $offset);
    }

    /**
     * After a drag and drop: the ids of the day's exercises in their new order.
     *
     * @param array<mixed> $order sent by the browser: anything but an id of this day is a 404
     */
    #[LiveAction]
    public function reorder(#[LiveArg] array $order): void
    {
        $this->denyUnlessEditable();
        $this->removed = null;
        $this->editor->reorderExercises($this->day, array_map(
            fn (mixed $id): ProgramExercise => $this->exercise(is_numeric($id) ? (int) $id : 0),
            array_values($order),
        ));
    }

    /**
     * Groups the exercise with another one into a block (§5.6): the row menu offers the next one. Refused
     * (422) unless they are consecutive.
     */
    #[LiveAction]
    public function group(#[LiveArg] int $id, #[LiveArg] int $with, #[LiveArg] string $technique = ''): void
    {
        $this->denyUnlessEditable();
        $this->removed = null;
        try {
            $this->editor->groupExercises($this->day, [$this->exercise($id), $this->exercise($with)], $this->technique($technique));
        } catch (\DomainException $exception) {
            throw new UnprocessableEntityHttpException($exception->getMessage(), $exception);
        }
    }

    /**
     * Takes the exercise out of its block.
     */
    #[LiveAction]
    public function ungroup(#[LiveArg] int $id): void
    {
        $this->denyUnlessEditable();
        $this->removed = null;
        $this->editor->ungroupExercise($this->exercise($id));
    }

    /**
     * Undoes the whole block of the exercise ("Ungroup" in the block's header).
     */
    #[LiveAction]
    public function ungroupBlock(#[LiveArg] int $id): void
    {
        $this->denyUnlessEditable();
        $this->removed = null;
        $this->editor->ungroupBlock($this->exercise($id));
        $this->focusTarget = 'menu-'.$id;
    }

    /**
     * Gives the exercise's whole block one block technique (Superset, Bi Set, Giant Set, APS), from the block's
     * header. Refused (422) for any other technique, or an exercise in no block.
     */
    #[LiveAction]
    public function blockTechnique(#[LiveArg] int $id, #[LiveArg] string $technique): void
    {
        $this->denyUnlessEditable();
        $this->removed = null;
        $exercise = $this->exercise($id);
        try {
            $this->editor->setBlockTechnique($exercise, $this->technique($technique) ?? throw new \DomainException('No technique given.'));
        } catch (\DomainException $exception) {
            throw new UnprocessableEntityHttpException($exception->getMessage(), $exception);
        }
    }

    #[LiveAction]
    public function remove(#[LiveArg] int $id): void
    {
        $this->denyUnlessEditable();
        $this->editing = null;
        $this->removed = $this->editor->removeExercise($this->exercise($id));
        $this->focusTarget = 'undo';
        $this->emitUp(self::COUNT_CHANGED);
    }

    #[LiveAction]
    public function undoRemove(): void
    {
        $this->denyUnlessEditable();
        if ($this->removed instanceof RemovedExercise) {
            $restored = $this->editor->restoreExercise($this->day, $this->removed);
            $this->focusTarget = $restored instanceof ProgramExercise ? 'menu-'.$restored->getId() : null;
            $this->emitUp(self::COUNT_CHANGED);
        }
        $this->removed = null;
    }

    /**
     * @return list<PrescribedExerciseRow>
     */
    public function getRows(): array
    {
        $locale = Locale::resolve($this->localeSwitcher->getLocale());
        $blocks = $this->day->getBlocks();

        $rows = [];
        foreach ($blocks as $index => $block) {
            $letters = \count($block) > 1 ? array_map(static fn (ProgramExercise $e): string => $e->getLetter(), $block) : [];
            $technique = [] === $letters ? null : $this->sharedBlockTechnique($block);
            $next = $blocks[$index + 1][0] ?? null;
            foreach ($block as $exercise) {
                // Only the last exercise of a block (or one alone) is offered to group with the next one.
                $last = $exercise === end($block);
                $rows[] = new PrescribedExerciseRow(
                    (int) $exercise->getId(),
                    $exercise->getLetter(),
                    $exercise->getExercise()->getDisplayName($locale),
                    $exercise->getPrescription(),
                    $letters,
                    $last ? $next?->getId() : null,
                    $last ? $next?->getLetter() : null,
                    $technique,
                );
            }
        }

        return $rows;
    }

    /**
     * Folds or unfolds the volume per muscle: no data changes, the author and the athlete alike.
     */
    #[LiveAction]
    public function toggleVolume(): void
    {
        $this->volumeOpen = !$this->volumeOpen;
    }

    /**
     * The day's sets per muscle and their share of the total (C3, A2), on top of the day.
     */
    public function getVolume(): DayVolume
    {
        return $this->muscleVolumeCalculator->forDay($this->day);
    }

    public function getFocusTarget(): ?string
    {
        return $this->focusTarget;
    }

    /**
     * The exercise whose panel is open.
     */
    public function getEdited(): ?ProgramExercise
    {
        return null === $this->editing ? null : $this->day->getExercises()->findFirst(
            fn (int $key, ProgramExercise $exercise): bool => $exercise->getId() === $this->editing,
        );
    }

    /**
     * Name of the exercise just removed, for "B · Squat removed · Undo".
     */
    public function getRemovedName(): ?string
    {
        if (!$this->removed instanceof RemovedExercise) {
            return null;
        }
        $exercise = $this->exerciseRepository->find($this->removed->exerciseId);

        return $exercise?->getDisplayName(Locale::resolve($this->localeSwitcher->getLocale()));
    }

    /**
     * The exercises the author may add, for the Combobox (rendered for an editable day only).
     *
     * @return list<ExerciseOption>
     */
    public function getExerciseOptions(): array
    {
        $user = $this->getUser();

        return $user instanceof User ? $this->exerciseLibrary->options($user) : [];
    }

    public function isEditable(): bool
    {
        // Read by the template and its actions: one voter decision (possibly a query) per request.
        return $this->editable ??= $this->editMode && $this->isGranted(ProgramVoter::EDIT, $this->day->getWeek()->getProgram());
    }

    private function denyUnlessEditable(): void
    {
        if (!$this->isEditable()) {
            throw $this->createAccessDeniedException();
        }
    }

    private function exercise(int $id): ProgramExercise
    {
        foreach ($this->day->getExercises() as $exercise) {
            if ($exercise->getId() === $id) {
                return $exercise;
            }
        }

        throw $this->createNotFoundException('No such exercise in this day.');
    }

    /**
     * Whether the day has a block: the help on grouping is shown until it has one.
     */
    public function hasBlock(): bool
    {
        return array_any($this->day->getBlocks(), fn (array $block): bool => \count($block) > 1);
    }

    /**
     * The techniques offered for a block, in its header.
     *
     * @return list<SetTechnique>
     */
    public function getBlockTechniques(): array
    {
        return SetTechnique::blockTechniques();
    }

    /**
     * The technique the exercises of a block share, when it is a block technique; null otherwise ("Block").
     *
     * @param list<ProgramExercise> $block
     */
    private function sharedBlockTechnique(array $block): ?SetTechnique
    {
        $techniques = array_unique(array_map(static fn (ProgramExercise $e): SetTechnique => $e->getPrescription()->getTechnique(), $block), \SORT_REGULAR);
        $technique = 1 === \count($techniques) ? reset($techniques) : null;

        return $technique?->isBlockTechnique() ? $technique : null;
    }

    /**
     * The technique a block action names; null when none is given ("No type").
     *
     * @throws \DomainException when it names no technique
     */
    private function technique(string $value): ?SetTechnique
    {
        return '' === $value ? null : (SetTechnique::tryFrom($value) ?? throw new \DomainException(\sprintf('Unknown technique "%s".', $value)));
    }
}

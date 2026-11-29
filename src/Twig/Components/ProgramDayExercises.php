<?php

declare(strict_types=1);

namespace App\Twig\Components;

use App\Dto\ExerciseOption;
use App\Dto\PrescribedExerciseRow;
use App\Dto\RemovedExercise;
use App\Entity\Exercise;
use App\Entity\ProgramDay;
use App\Entity\ProgramExercise;
use App\Entity\User;
use App\Enum\Locale;
use App\Repository\ExerciseRepository;
use App\Security\Voter\ExerciseVoter;
use App\Security\Voter\ProgramVoter;
use App\Service\ExerciseLibrary;
use App\Service\ProgramEditor;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Symfony\Component\Translation\LocaleSwitcher;
use Symfony\UX\LiveComponent\Attribute\AsLiveComponent;
use Symfony\UX\LiveComponent\Attribute\LiveAction;
use Symfony\UX\LiveComponent\Attribute\LiveArg;
use Symfony\UX\LiveComponent\Attribute\LiveListener;
use Symfony\UX\LiveComponent\Attribute\LiveProp;
use Symfony\UX\LiveComponent\DefaultActionTrait;

/**
 * C3 · The exercises of a program day (§5.4) as compact rows (letter, name, sets × reps, rest…), the
 * prescription of one exercise being edited in a side panel (child ProgramExerciseForm, keyed by
 * exercise). Adding (Combobox of the library, under the last row) opens the new exercise's panel;
 * reordering (drag and drop, or the row menu) and removing (undoable) are actions. Read-only rows for
 * whoever may not edit the program.
 *
 * Rendered by ProgramDays for its selected day. Its requests go to /_components: every action checks
 * ProgramVoter::EDIT on the day's program, looks the row up among the day's own exercises, and only
 * prescribes a library exercise the user may see.
 */
#[AsLiveComponent]
#[IsGranted(User::ROLE_ATHLETE)]
final class ProgramDayExercises extends AbstractController
{
    use DefaultActionTrait;

    #[LiveProp]
    public ProgramDay $day;

    /** Id of the exercise whose panel is open. */
    #[LiveProp]
    public ?int $editing = null;

    /** The exercise just removed, until the next action: "Removed · Undo". */
    #[LiveProp(useSerializerForHydration: true)]
    public ?RemovedExercise $removed = null;

    private ?bool $editable = null;

    public function __construct(
        private readonly ProgramEditor $editor,
        private readonly ExerciseLibrary $exerciseLibrary,
        private readonly ExerciseRepository $exerciseRepository,
        private readonly LocaleSwitcher $localeSwitcher,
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

    #[LiveAction]
    public function remove(#[LiveArg] int $id): void
    {
        $this->denyUnlessEditable();
        $this->editing = null;
        $this->removed = $this->editor->removeExercise($this->exercise($id));
    }

    #[LiveAction]
    public function undoRemove(): void
    {
        $this->denyUnlessEditable();
        if (null !== $this->removed) {
            $this->editor->restoreExercise($this->day, $this->removed);
        }
        $this->removed = null;
    }

    /**
     * @return list<PrescribedExerciseRow>
     */
    public function getRows(): array
    {
        $locale = Locale::resolve($this->localeSwitcher->getLocale());

        return array_map(
            static fn (ProgramExercise $exercise): PrescribedExerciseRow => new PrescribedExerciseRow(
                (int) $exercise->getId(),
                $exercise->getLetter(),
                $exercise->getExercise()->getDisplayName($locale),
                $exercise->getPrescription(),
            ),
            $this->day->getOrderedExercises(),
        );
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
        if (null === $this->removed) {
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
        return $this->editable ??= $this->isGranted(ProgramVoter::EDIT, $this->day->getWeek()->getProgram());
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
}

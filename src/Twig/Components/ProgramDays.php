<?php

declare(strict_types=1);

namespace App\Twig\Components;

use App\Controller\WorkoutSessionController;
use App\Entity\ProgramDay;
use App\Entity\ProgramWeek;
use App\Entity\User;
use App\Entity\WorkoutSession;
use App\Form\ProgramDayType;
use App\Security\Voter\ProgramVoter;
use App\Security\Voter\WorkoutSessionVoter;
use App\Service\ProgramEditor;
use App\Service\WorkoutSessionRecorder;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Symfony\UX\LiveComponent\Attribute\AsLiveComponent;
use Symfony\UX\LiveComponent\Attribute\LiveAction;
use Symfony\UX\LiveComponent\Attribute\LiveArg;
use Symfony\UX\LiveComponent\Attribute\LiveListener;
use Symfony\UX\LiveComponent\Attribute\LiveProp;
use Symfony\UX\LiveComponent\ComponentToolsTrait;
use Symfony\UX\LiveComponent\ComponentWithFormTrait;
use Symfony\UX\LiveComponent\DefaultActionTrait;
use Symfony\UX\LiveComponent\Metadata\UrlMapping;

/**
 * The days of a program week (up to 7) as tabs, the selected one (?day=id, kept on reload) shown
 * below with its exercises (child ProgramDayExercises, keyed by day). In the editor (C3, $editMode), its
 * name and suggested weekday are a small form (App\Form\ProgramDayType) saved as soon as a field
 * changes; add, duplicate, move and remove are actions (template: components/ProgramDays.html.twig).
 * Read-only on A2 and for whoever may not edit the program; there, its athlete launches the day.
 *
 * Its requests go to /_components: every action checks ProgramVoter::EDIT on the week's program, and
 * looks the day up among the week's own days.
 */
#[AsLiveComponent]
#[IsGranted(User::ROLE_ATHLETE)]
final class ProgramDays extends AbstractController
{
    use ComponentToolsTrait;
    use ComponentWithFormTrait;
    use DefaultActionTrait;

    #[LiveProp]
    public ProgramWeek $week;

    /**
     * The editor (C3) rather than the read view (A2), where even the author only reads, and the athlete
     * launches the selected day. Signed: a request cannot turn it on (and every action checks the voter).
     */
    #[LiveProp]
    public bool $editMode = false;

    /**
     * Id of the selected day; the first day when it is null or not a day of this week. Writable (any
     * value is checked against the week's days) to follow the URL.
     */
    #[LiveProp(writable: true, url: new UrlMapping(as: 'day'))]
    public ?int $selected = null;

    /** Shows "Saved" after the last change was stored, until the next action. */
    #[LiveProp]
    public bool $saved = false;

    /** The last save was refused (an invalid field): nothing of it was stored. */
    #[LiveProp]
    public bool $unsaved = false;

    /** Translation key of the last action refused (a day already played cannot be removed), until the next one. */
    #[LiveProp]
    public ?string $refused = null;

    /** The selected day's stored name, read before the form writes what is typed on the day. */
    private ?string $storedName = null;

    public function __construct(
        private readonly ProgramEditor $editor,
        private readonly WorkoutSessionRecorder $recorder,
    ) {
    }

    #[LiveAction]
    public function save(): void
    {
        $this->denyUnlessEditable();
        $this->saved = false;
        $this->unsaved = true;

        // Invalid: throws a 422 and the component re-renders with the errors; nothing is flushed.
        $this->submitForm();

        $day = $this->getForm()->getData();
        if ($day instanceof ProgramDay) {
            $this->editor->saveDay($day);
        }
        $this->saved = true;
        $this->unsaved = false;
    }

    /**
     * Shows another day (open to read-only viewers too).
     */
    #[LiveAction]
    public function select(#[LiveArg] int $day): void
    {
        $this->selected = $this->day($day)->getId();
        $this->afterChange();
    }

    /**
     * Appends a day and selects it. The first one folds the program's general information (the page
     * listens to `program:first-day`): from then on, the days are what the author works on.
     */
    #[LiveAction]
    public function add(): void
    {
        $this->denyUnlessEditable();
        if ($this->week->getDays()->isEmpty()) {
            $this->dispatchBrowserEvent('program:first-day');
        }
        if (!$this->week->isFull()) {
            $this->selected = $this->editor->addDay($this->week)->getId();
        }
        $this->afterChange();
    }

    #[LiveAction]
    public function duplicate(#[LiveArg] int $day): void
    {
        $this->denyUnlessEditable();
        if (!$this->week->isFull()) {
            $this->selected = $this->editor->duplicateDay($this->day($day))->getId();
        }
        $this->afterChange();
    }

    /**
     * @param int $offset -1 = one tab to the left, +1 = to the right
     */
    #[LiveAction]
    public function move(#[LiveArg] int $day, #[LiveArg] int $offset): void
    {
        $this->denyUnlessEditable();
        $this->editor->moveDay($this->day($day), $offset <=> 0);
        $this->afterChange();
    }

    /**
     * Removes the day and selects its neighbour: the day that takes its place, or the one before when it
     * was the last (the author stays where they were, not back on day 1).
     */
    #[LiveAction]
    public function remove(#[LiveArg] int $day): void
    {
        $this->denyUnlessEditable();
        $removed = $this->day($day);
        $days = $this->week->getOrderedDays();
        $index = (int) array_search($removed, $days, true);
        $neighbour = $days[$index + 1] ?? $days[$index - 1] ?? null;

        try {
            $this->editor->removeDay($removed);
        } catch (\DomainException $e) {
            $this->afterChange();
            $this->refused = $e->getMessage();

            return;
        }
        $this->selected = $neighbour?->getId();
        $this->afterChange();
    }

    /**
     * An exercise was added to the selected day or removed from it: re-render, for the count in the dialog
     * that confirms the day's removal (nothing else to do).
     */
    #[LiveListener(ProgramDayExercises::COUNT_CHANGED)]
    public function refresh(): void
    {
        $this->denyUnlessEditable();
    }

    /**
     * @return list<ProgramDay>
     */
    public function getDays(): array
    {
        return $this->week->getOrderedDays();
    }

    public function getSelectedDay(): ?ProgramDay
    {
        $days = $this->week->getOrderedDays();

        return array_find($days, fn (ProgramDay $day): bool => $day->getId() === $this->selected) ?? ($days[0] ?? null);
    }

    /**
     * The name a day's tab shows: its stored one while what is typed is refused (an empty name would leave
     * the tab blank, with no accessible name).
     */
    public function dayName(ProgramDay $day): string
    {
        return $this->unsaved && $day === $this->getSelectedDay() ? $this->storedName ?? $day->getName() : $day->getName();
    }

    public function isEditable(): bool
    {
        return $this->editMode && $this->isGranted(ProgramVoter::EDIT, $this->week->getProgram());
    }

    /**
     * The selected day may be launched by the viewer (A2): its athlete, while the program is active.
     */
    public function canStart(): bool
    {
        $day = $this->getSelectedDay();

        return !$this->editMode && $day instanceof ProgramDay && $this->isGranted(WorkoutSessionVoter::START, $day);
    }

    /**
     * The athlete's session paused today, resumed instead of launching another day (A2).
     */
    public function getResumable(): ?WorkoutSession
    {
        $user = $this->getUser();

        return $user instanceof User ? $this->recorder->resumable($user) : null;
    }

    public function getStartTokenId(): string
    {
        return WorkoutSessionController::START_TOKEN_ID;
    }

    /**
     * The selected day's name and suggested weekday (a week without days has no form to show).
     *
     * @return FormInterface<ProgramDay|null>
     */
    protected function instantiateForm(): FormInterface
    {
        $day = $this->getSelectedDay();
        $this->storedName = $day?->getName();

        return $this->createForm(ProgramDayType::class, $day);
    }

    /**
     * The days or the selection changed: rebuild the form from the selected day.
     */
    private function afterChange(): void
    {
        $this->saved = false;
        $this->unsaved = false;
        $this->refused = null;
        $this->resetForm();
    }

    private function denyUnlessEditable(): void
    {
        if (!$this->isEditable()) {
            throw $this->createAccessDeniedException();
        }
    }

    private function day(int $id): ProgramDay
    {
        foreach ($this->week->getDays() as $day) {
            if ($day->getId() === $id) {
                return $day;
            }
        }

        throw $this->createNotFoundException('No such day in this week.');
    }
}

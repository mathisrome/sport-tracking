<?php

declare(strict_types=1);

namespace App\Twig\Components;

use App\Entity\ProgramDay;
use App\Entity\ProgramWeek;
use App\Entity\User;
use App\Form\ProgramDaysType;
use App\Security\Voter\ProgramVoter;
use App\Service\ProgramEditor;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Symfony\UX\LiveComponent\Attribute\AsLiveComponent;
use Symfony\UX\LiveComponent\Attribute\LiveAction;
use Symfony\UX\LiveComponent\Attribute\LiveArg;
use Symfony\UX\LiveComponent\Attribute\LiveProp;
use Symfony\UX\LiveComponent\ComponentWithFormTrait;
use Symfony\UX\LiveComponent\DefaultActionTrait;

/**
 * C3 · The days of a program week (up to 7), as one form (App\Form\ProgramDaysType): names and
 * suggested weekdays are saved as soon as a field changes; add, duplicate, move up / down and remove
 * are actions (template: components/ProgramDays.html.twig). Read-only for whoever may not edit the
 * program.
 *
 * One component for the whole week rather than one per day: after a reorder or a removal, nested
 * day components lost their form on re-render.
 *
 * Its requests go to /_components: every action checks ProgramVoter::EDIT on the week's program, and
 * looks the day up among the week's own days.
 */
#[AsLiveComponent]
#[IsGranted(User::ROLE_ATHLETE)]
final class ProgramDays extends AbstractController
{
    use ComponentWithFormTrait;
    use DefaultActionTrait;

    #[LiveProp]
    public ProgramWeek $week;

    /** Shows "Saved" after the last change was stored, until the next action. */
    #[LiveProp]
    public bool $saved = false;

    public function __construct(
        private readonly ProgramEditor $editor,
        private readonly EntityManagerInterface $entityManager,
    ) {
    }

    /** The last save was refused (an invalid field): nothing of it was stored, other rows included. */
    #[LiveProp]
    public bool $unsaved = false;

    #[LiveAction]
    public function save(): void
    {
        $this->denyUnlessEditable();
        $this->saved = false;
        $this->unsaved = true;

        // Invalid: throws a 422 and the component re-renders with the errors; nothing is flushed.
        $this->submitForm();

        $this->entityManager->flush();
        $this->saved = true;
        $this->unsaved = false;
    }

    #[LiveAction]
    public function add(): void
    {
        $this->denyUnlessEditable();
        if (!$this->week->isFull()) {
            $this->editor->addDay($this->week);
        }
        $this->afterChange();
    }

    #[LiveAction]
    public function duplicate(#[LiveArg] int $day): void
    {
        $this->denyUnlessEditable();
        if (!$this->week->isFull()) {
            $this->editor->duplicateDay($this->day($day));
        }
        $this->afterChange();
    }

    #[LiveAction]
    public function move(#[LiveArg] int $day, #[LiveArg] int $offset): void
    {
        $this->denyUnlessEditable();
        $this->editor->moveDay($this->day($day), $offset <=> 0);
        $this->afterChange();
    }

    #[LiveAction]
    public function remove(#[LiveArg] int $day): void
    {
        $this->denyUnlessEditable();
        $this->editor->removeDay($this->day($day));
        $this->afterChange();
    }

    /**
     * @return list<ProgramDay>
     */
    public function getDays(): array
    {
        return $this->week->getOrderedDays();
    }

    public function isEditable(): bool
    {
        return $this->isGranted(ProgramVoter::EDIT, $this->week->getProgram());
    }

    /**
     * @return FormInterface<array{days: array<int, ProgramDay>}>
     */
    protected function instantiateForm(): FormInterface
    {
        $days = [];
        foreach ($this->week->getOrderedDays() as $day) {
            $days[(int) $day->getId()] = $day;
        }

        return $this->createForm(ProgramDaysType::class, ['days' => $days]);
    }

    /**
     * The days changed: rebuild the form from them (fields of a removed day, a new day…).
     */
    private function afterChange(): void
    {
        $this->saved = false;
        $this->unsaved = false;
        $this->resetForm();
    }

    private function denyUnlessEditable(): void
    {
        $this->denyAccessUnlessGranted(ProgramVoter::EDIT, $this->week->getProgram());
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

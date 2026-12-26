<?php

declare(strict_types=1);

namespace App\Twig\Components;

use App\Dto\SetDropData;
use App\Dto\SetLogData;
use App\Entity\SessionExercise;
use App\Entity\SetLog;
use App\Entity\User;
use App\Enum\Locale;
use App\Enum\SetTechnique;
use App\Enum\SetType;
use App\Form\SetLogType;
use App\Security\Voter\WorkoutSessionVoter;
use App\Service\PreviousSetsProvider;
use App\Service\RpeRequirement;
use App\Service\WorkoutSessionRecorder;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\Form\FormFactoryInterface;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Symfony\Component\Translation\LocaleSwitcher;
use Symfony\UX\LiveComponent\Attribute\AsLiveComponent;
use Symfony\UX\LiveComponent\Attribute\LiveAction;
use Symfony\UX\LiveComponent\Attribute\LiveArg;
use Symfony\UX\LiveComponent\Attribute\LiveProp;
use Symfony\UX\LiveComponent\Attribute\PostHydrate;
use Symfony\UX\LiveComponent\ComponentToolsTrait;
use Symfony\UX\LiveComponent\ComponentWithFormTrait;
use Symfony\UX\LiveComponent\DefaultActionTrait;

/**
 * A4 · One set row of an exercise (§7 "Série réalisée"): reps, load (profile unit, or a label such as
 * "PDC") and RPE, with the drops of a drop set, saved by "Validate" the moment it is done (§8: nothing is lost if the phone sleeps).
 * A logged set is then locked; "Edit" opens it to be corrected while the session is in progress, or for 24 h after its end (A6). Read-only values for
 * whoever may not log (the coach).
 *
 * A work set of a timed exercise also has its time, typed or taken from a stopwatch (stopwatch_controller.js), beside
 * the time of the same set last time, and says when that one is beaten.
 *
 * Rendered by SessionExerciseCard, or SessionBlockRounds for the work sets of a grouped block, keyed by exercise, type and number. Its requests go to /_components:
 * each one needs WorkoutSessionVoter::VIEW, saving needs LOG.
 */
#[AsLiveComponent]
#[IsGranted(User::ROLE_ATHLETE)]
final class SetLogForm extends AbstractController
{
    use ComponentToolsTrait;
    use ComponentWithFormTrait;
    use DefaultActionTrait;

    #[LiveProp]
    public SessionExercise $exercise;

    #[LiveProp]
    public SetType $type = SetType::Work;

    /** 1, 2… numbered apart for warm-up and work sets. */
    #[LiveProp]
    public int $number = 1;

    /** A logged set shows its values, locked; "Edit" opens its fields again until the next validation. */
    #[LiveProp]
    public bool $editing = false;

    /** Shows "Saved" after the last validation, until the row changes again. */
    #[LiveProp]
    public bool $saved = false;

    /** On the page used without a network (workout_session/offline.html.twig): rendered once, its fields always open. */
    public bool $offline = false;

    /** What takes the focus of the button (or the field) this request removed: "edit" once the row is locked, "form" once it is open, "add-drop" once a drop is added or removed. */
    private ?string $focusTarget = null;

    /** The same set last time, read once per render: false without one. */
    private SetLog|false|null $previousSet = null;

    public function __construct(
        private readonly WorkoutSessionRecorder $recorder,
        private readonly FormFactoryInterface $formFactory,
        private readonly LocaleSwitcher $localeSwitcher,
        private readonly PreviousSetsProvider $previousSetsProvider,
        private readonly RpeRequirement $rpeRequirement,
    ) {
    }

    #[PostHydrate]
    public function denyUnlessViewer(): void
    {
        $this->denyAccessUnlessGranted(WorkoutSessionVoter::VIEW, $this->exercise->getSession());
    }

    #[LiveAction]
    public function save(): void
    {
        $this->denyAccessUnlessGranted(WorkoutSessionVoter::LOG, $this->exercise->getSession());
        $this->saved = false;

        // Invalid: throws a 422 and the row re-renders with its errors; nothing is stored.
        $this->submitForm();

        /** @var SetLogData $data */
        $data = $this->getForm()->getData();
        $wasSkipped = $this->exercise->isSkipped();
        $before = $this->getSetLog();
        $isNew = !$before instanceof SetLog;
        $dropsBefore = \count($before?->getDrops() ?? []);
        $set = $this->recorder->logSet($this->exercise, $this->type, $this->number, $data, $this->viewer()->getWeightUnit());
        // Reopened, the row shows what is stored: no drop left empty.
        $this->resetForm();
        $this->saved = true;
        $this->editing = false;
        $this->focusTarget = 'edit';
        if ($this->exercise->isAddedRow($this->type, $this->number)) {
            // An added row logged no longer offers the "Delete" shown under it.
            $this->emitUp('set:logged');
        }
        if ($wasSkipped) {
            // Logging un-skips the exercise: its card shows it, and so do the rounds of its block, which are not its parent.
            $this->emit('exercise:skip-changed');
        }
        // A drop added afterwards starts the running rest again.
        if ($isNew || \count($set->getDrops()) > $dropsBefore) {
            $this->refreshRest(true);
        }
    }

    #[LiveAction]
    public function edit(): void
    {
        $this->denyAccessUnlessGranted(WorkoutSessionVoter::LOG, $this->exercise->getSession());
        $this->saved = false;
        $this->editing = true;
        $this->focusTarget = 'form';
    }

    /**
     * "+ Drop": one more row under the set, stored with it by "Validate" (App\Dto\SetLogData::$drops).
     */
    #[LiveAction]
    public function addDrop(): void
    {
        $this->denyAccessUnlessGranted(WorkoutSessionVoter::LOG, $this->exercise->getSession());
        if (!$this->canAddDrop()) {
            return;
        }
        $rows = $this->dropRows();
        $rows[[] === $rows ? 0 : max(array_keys($rows)) + 1] = [];
        $this->formValues['drops'] = $rows;
        $this->saved = false;
        $this->focusTarget = $this->canAddDrop() ? 'add-drop' : 'form';
    }

    /**
     * How many drop rows show: without a network, all of them are on the page, the others hidden.
     */
    public function countOpenDrops(): int
    {
        if (!$this->offline) {
            return \count($this->dropRows());
        }
        $set = $this->getSetLog();

        return $set instanceof SetLog ? \count($set->getDrops()) : 1;
    }

    #[LiveAction]
    public function removeDrop(#[LiveArg] int $index): void
    {
        $this->denyAccessUnlessGranted(WorkoutSessionVoter::LOG, $this->exercise->getSession());
        $rows = $this->dropRows();
        unset($rows[$index]);
        $this->formValues['drops'] = $rows;
        $this->focusTarget = $this->canAddDrop() ? 'add-drop' : 'form';
    }

    /**
     * Whether the row offers "+ Drop".
     */
    public function canAddDrop(): bool
    {
        return $this->takesDrops() && ($this->offline || \count($this->dropRows()) < SetLogData::MAX_DROPS);
    }

    /**
     * A set logged by mistake: deletes it, and tells the card (or the rounds), which drops the row if it was added.
     * An empty added row is removed by what holds it (removeRow() of SessionExerciseCard or SessionBlockRounds).
     */
    #[LiveAction]
    public function remove(): void
    {
        $this->denyAccessUnlessGranted(WorkoutSessionVoter::LOG, $this->exercise->getSession());
        $this->recorder->removeSet($this->exercise, $this->type, $this->number);
        $this->editing = false;
        $this->saved = false;
        $this->focusTarget = 'form';
        $this->resetForm();
        $this->emitUp('set:removed', ['type' => $this->type->value, 'number' => $this->number, 'position' => $this->exercise->getPosition()]);
        $this->refreshRest(false);
    }

    /**
     * Whether the row offers "Delete": a logged set being corrected.
     */
    public function canRemove(): bool
    {
        return !$this->offline && $this->editing && $this->canLog() && $this->getSetLog() instanceof SetLog;
    }

    /**
     * Whether the row shows its fields: a set not logged yet, or one being corrected.
     */
    public function isOpen(): bool
    {
        return $this->canLog() && (!$this->getSetLog() instanceof SetLog || $this->editing || $this->offline);
    }

    public function getExerciseName(): string
    {
        return $this->exercise->getExercise()->getDisplayName(Locale::resolve($this->localeSwitcher->getLocale()));
    }

    public function getFocusTarget(): ?string
    {
        return $this->focusTarget;
    }

    public function getSetLog(): ?SetLog
    {
        return $this->exercise->getSetLog($this->type, $this->number);
    }

    public function canLog(): bool
    {
        return $this->isGranted(WorkoutSessionVoter::LOG, $this->exercise->getSession());
    }

    /**
     * Whether the load typed for the set, or for the drop of row $drop, is a label ("PDC"): its field then keeps a text keyboard.
     */
    public function hasLoadLabel(?int $drop = null): bool
    {
        $values = null === $drop ? $this->formValues : $this->dropRows()[$drop] ?? [];
        $load = $values['load'] ?? null;

        return \is_string($load) && SetLogData::isLoadLabel($load);
    }

    /**
     * Whether the set is done against the clock: the work sets of a timed exercise.
     */
    public function isTimed(): bool
    {
        return $this->exercise->isTimed($this->type);
    }

    /**
     * Whether the row has a stopwatch: only while the session is in progress, a time corrected afterwards is typed.
     */
    public function hasStopwatch(): bool
    {
        return $this->isTimed() && $this->exercise->getSession()->isInProgress();
    }

    /**
     * The same set last time (§5.8), when it was timed; null for whoever may not log, as the "Last session" drawer.
     */
    public function getPreviousTimedSet(): ?SetLog
    {
        if (!$this->isTimed() || !$this->canLog()) {
            return null;
        }
        $this->previousSet ??= $this->previousSetsProvider->getPreviousPerformance($this->exercise, $this->exercise->getSession()->getAthlete())?->getSet($this->number) ?? false;

        return $this->previousSet instanceof SetLog && null !== $this->previousSet->getDurationSeconds() ? $this->previousSet : null;
    }

    /**
     * Whether the logged set beat the time of last time, with the same reps.
     */
    public function isTimeBeaten(): bool
    {
        $previous = $this->getPreviousTimedSet();

        return $previous instanceof SetLog && true === $this->getSetLog()?->beatsTimeOf($previous);
    }

    /**
     * Prescribed reps as a hint in the empty reps field: "8–12", "10", nothing for AMRAP.
     */
    public function getRepsHint(): ?string
    {
        $prescription = $this->exercise->getPrescription();
        if (SetType::Warmup === $this->type || $prescription->isAmrap() || null === $prescription->getRepsMin()) {
            return null;
        }

        return null === $prescription->getRepsMax() ? (string) $prescription->getRepsMin() : $prescription->getRepsMin().'–'.$prescription->getRepsMax();
    }

    /**
     * Target RPE as a hint in the empty RPE field ("8,5"), nothing on a warm-up set.
     */
    public function getRpeHint(): ?string
    {
        $rpe = $this->exercise->getPrescription()->getTargetRpe();
        if (SetType::Warmup === $this->type || null === $rpe) {
            return null;
        }

        return str_replace('.', $this->decimalSeparator(), rtrim(rtrim($rpe, '0'), '.'));
    }

    /**
     * A work set of an exercise prescribed as a drop set. One without any drop stays valid: the coach may want one
     * on the last set only.
     */
    private function takesDrops(): bool
    {
        return SetType::Work === $this->type && SetTechnique::DropSet === $this->exercise->getPrescription()->getTechnique();
    }

    /**
     * The drops being typed, by row; written by the browser.
     *
     * @return array<int, array<mixed>>
     */
    private function dropRows(): array
    {
        $rows = $this->formValues['drops'] ?? null;

        return \is_array($rows) ? array_filter($rows, static fn (mixed $row, int|string $index): bool => \is_int($index) && \is_array($row), \ARRAY_FILTER_USE_BOTH) : [];
    }

    /**
     * The rest bar follows the last work set: one was logged, or deleted.
     */
    private function refreshRest(bool $logged): void
    {
        if (SetType::Work === $this->type) {
            $this->emit(RestTimerBar::CHANGED, ['logged' => $logged], 'RestTimerBar');
        }
    }

    /**
     * Named after the row, so that the rows of a page never share field ids.
     *
     * @return FormInterface<SetLogData>
     */
    protected function instantiateForm(): FormInterface
    {
        $set = $this->getSetLog();
        // Read again on each request: the coach may have changed it since the page was opened. Never on a timed set.
        $rpeRequired = !$this->isTimed() && $this->rpeRequirement->isRequiredFor($this->exercise->getSession()->getAthlete());
        $data = $set instanceof SetLog ? SetLogData::fromSetLog($set, $this->viewer()->getWeightUnit(), $this->decimalSeparator(), $rpeRequired) : new SetLogData($this->type, $rpeRequired);
        if (!$set instanceof SetLog && $this->takesDrops()) {
            // Typed once the whole drop set is done: its first drop is there to fill, or to leave empty.
            $data->drops = [new SetDropData()];
        }
        if ($this->offline && $this->takesDrops()) {
            // No server to ask for another row.
            while (\count($data->drops) < SetLogData::MAX_DROPS) {
                $data->drops[] = new SetDropData();
            }
        }

        return $this->formFactory->createNamed(
            \sprintf('set_%d_%s_%d', $this->exercise->getId(), $this->type->value, $this->number),
            SetLogType::class,
            $data,
            ['timed' => $this->isTimed(), 'rpe_required' => $data->isRpeRequired()],
        );
    }

    /**
     * A logged set is shown back with the decimal separator of the page's language ("82,5" in French).
     */
    private function decimalSeparator(): string
    {
        return Locale::Fr === Locale::resolve($this->localeSwitcher->getLocale()) ? ',' : '.';
    }

    /**
     * ROLE_ATHLETE is required, so a user is always logged in.
     */
    private function viewer(): User
    {
        $user = $this->getUser();

        return $user instanceof User ? $user : throw $this->createAccessDeniedException();
    }
}

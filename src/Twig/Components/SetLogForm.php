<?php

declare(strict_types=1);

namespace App\Twig\Components;

use App\Dto\SetLogData;
use App\Entity\SessionExercise;
use App\Entity\SetLog;
use App\Entity\User;
use App\Enum\Locale;
use App\Enum\SetType;
use App\Form\SetLogType;
use App\Security\Voter\WorkoutSessionVoter;
use App\Service\WorkoutSessionRecorder;
use App\ValueObject\Load;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\Form\FormFactoryInterface;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Symfony\Component\Translation\LocaleSwitcher;
use Symfony\Component\Translation\TranslatableMessage;
use Symfony\UX\LiveComponent\Attribute\AsLiveComponent;
use Symfony\UX\LiveComponent\Attribute\LiveAction;
use Symfony\UX\LiveComponent\Attribute\LiveProp;
use Symfony\UX\LiveComponent\Attribute\PostHydrate;
use Symfony\UX\LiveComponent\ComponentToolsTrait;
use Symfony\UX\LiveComponent\ComponentWithFormTrait;
use Symfony\UX\LiveComponent\DefaultActionTrait;

/**
 * A4 · One set row of an exercise (§7 "Série réalisée"): reps, load (profile unit, or a label such as
 * "PDC") and RPE, saved by "Validate" the moment it is done (§8: nothing is lost if the phone sleeps).
 * A logged set is then locked; "Edit" opens it to be corrected while the session is in progress. Read-only values for
 * whoever may not log (the coach). An empty work row shows, greyed, the set of the same number done last
 * time on that exercise (§5.8), else the prescribed reps and RPE.
 *
 * Rendered by SessionExerciseCard, keyed by exercise, type and number. Its requests go to /_components:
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

    /** The set of the same number done last time on this exercise (§5.8), given by the card for a work row. */
    #[LiveProp]
    public ?SetLog $previous = null;

    /** @var SetLogData|false|null as shown in the fields, false without one; read once per render */
    private SetLogData|false|null $previousData = null;

    public function __construct(
        private readonly WorkoutSessionRecorder $recorder,
        private readonly FormFactoryInterface $formFactory,
        private readonly LocaleSwitcher $localeSwitcher,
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
        $prescribed = SetType::Work === $this->type ? $this->exercise->getPrescription()->getSets() : 0;
        $this->recorder->logSet($this->exercise, $this->type, $this->number, $data, $this->viewer()->getWeightUnit());
        $this->saved = true;
        $this->editing = false;
        if ($wasSkipped || $this->number > $prescribed) {
            // Logging un-skips the exercise, and an added row logged no longer offers its card's "Delete".
            $this->emitUp('set:logged');
        }
    }

    #[LiveAction]
    public function edit(): void
    {
        $this->denyAccessUnlessGranted(WorkoutSessionVoter::LOG, $this->exercise->getSession());
        $this->saved = false;
        $this->editing = true;
    }

    /**
     * A set logged by mistake: deletes it, and tells the card, which drops the row if it was added.
     * An empty added row is removed by its card (SessionExerciseCard::removeRow()).
     */
    #[LiveAction]
    public function remove(): void
    {
        $this->denyAccessUnlessGranted(WorkoutSessionVoter::LOG, $this->exercise->getSession());
        $this->recorder->removeSet($this->exercise, $this->type, $this->number);
        $this->editing = false;
        $this->saved = false;
        $this->resetForm();
        $this->emitUp('set:removed', ['type' => $this->type->value, 'number' => $this->number]);
    }

    /**
     * Whether the row offers "Delete": a logged set being corrected.
     */
    public function canRemove(): bool
    {
        return $this->editing && $this->canLog() && $this->getSetLog() instanceof SetLog;
    }

    /**
     * Whether the row shows its fields: a set not logged yet, or one being corrected.
     */
    public function isOpen(): bool
    {
        return $this->canLog() && (!$this->getSetLog() instanceof SetLog || $this->editing);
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
     * Whether the load typed is a label ("PDC"): its field then keeps a text keyboard.
     */
    public function hasLoadLabel(): bool
    {
        $load = $this->formValues['load'] ?? null;

        return \is_string($load) && SetLogData::isLoadLabel($load);
    }

    /**
     * Last time's reps as a hint in the empty reps field, else the prescribed ones: "8–12", "10",
     * nothing for AMRAP.
     */
    public function getRepsHint(): ?string
    {
        $previous = $this->getPreviousData();
        if (null !== $previous?->reps) {
            return (string) $previous->reps;
        }
        $prescription = $this->exercise->getPrescription();
        if (SetType::Warmup === $this->type || $prescription->isAmrap() || null === $prescription->getRepsMin()) {
            return null;
        }

        return null === $prescription->getRepsMax() ? (string) $prescription->getRepsMin() : $prescription->getRepsMin().'–'.$prescription->getRepsMax();
    }

    /**
     * Last time's load as a hint in the empty load field, in the profile unit ("82,5") or a label ("PDC").
     */
    public function getLoadHint(): ?string
    {
        return $this->getPreviousData()?->load;
    }

    /**
     * Last time's RPE as a hint in the empty RPE field, else the target one ("8,5"); nothing on a warm-up set.
     */
    public function getRpeHint(): ?string
    {
        $previous = $this->getPreviousData();
        if (null !== $previous?->rpe) {
            return $previous->rpe;
        }
        $rpe = $this->exercise->getPrescription()->getTargetRpe();
        if (SetType::Warmup === $this->type || null === $rpe) {
            return null;
        }

        return str_replace('.', $this->decimalSeparator(), rtrim(rtrim($rpe, '0'), '.'));
    }

    /**
     * Last time's set in words, for screen readers (a placeholder is no label): "Last time: 8 ×
     * 82,5 kg, RPE 8,5".
     */
    public function getPreviousSummary(): ?TranslatableMessage
    {
        $previous = $this->getPreviousData();
        if (!$previous instanceof SetLogData) {
            return null;
        }
        $load = $previous->load ?? '–';

        return new TranslatableMessage('workout.set.previous', [
            '%reps%' => $previous->reps ?? '–',
            '%load%' => $this->previous?->getLoad() instanceof Load ? $load.' '.$this->viewer()->getWeightUnit()->value : $load,
            '%rpe%' => $previous->rpe ?? '–',
        ]);
    }

    /**
     * Last time's set as the fields would show it: in the profile unit and the page's decimal
     * separator. Never on a warm-up row.
     */
    private function getPreviousData(): ?SetLogData
    {
        $this->previousData ??= SetType::Work === $this->type && $this->previous instanceof SetLog
            ? SetLogData::fromSetLog($this->previous, $this->viewer()->getWeightUnit(), $this->decimalSeparator())
            : false;

        return $this->previousData ?: null;
    }

    /**
     * Named after the row, so that the rows of a page never share field ids.
     *
     * @return FormInterface<SetLogData>
     */
    protected function instantiateForm(): FormInterface
    {
        $set = $this->getSetLog();
        $data = $set instanceof SetLog ? SetLogData::fromSetLog($set, $this->viewer()->getWeightUnit(), $this->decimalSeparator()) : new SetLogData($this->type);

        return $this->formFactory->createNamed(
            \sprintf('set_%d_%s_%d', $this->exercise->getId(), $this->type->value, $this->number),
            SetLogType::class,
            $data,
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

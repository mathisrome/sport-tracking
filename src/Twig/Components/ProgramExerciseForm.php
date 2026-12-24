<?php

declare(strict_types=1);

namespace App\Twig\Components;

use App\Entity\Prescription;
use App\Entity\ProgramExercise;
use App\Entity\User;
use App\Enum\Locale;
use App\Enum\RepsMode;
use App\Enum\TempoPreset;
use App\Form\PrescriptionType;
use App\Security\Voter\ProgramVoter;
use App\Service\ProgramEditor;
use App\Util\RestDuration;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\HttpKernel\Exception\UnprocessableEntityHttpException;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Symfony\Component\Translation\LocaleSwitcher;
use Symfony\Component\Translation\TranslatableMessage;
use Symfony\Contracts\Translation\TranslatorInterface;
use Symfony\UX\LiveComponent\Attribute\AsLiveComponent;
use Symfony\UX\LiveComponent\Attribute\LiveAction;
use Symfony\UX\LiveComponent\Attribute\LiveArg;
use Symfony\UX\LiveComponent\Attribute\LiveProp;
use Symfony\UX\LiveComponent\ComponentToolsTrait;
use Symfony\UX\LiveComponent\ComponentWithFormTrait;
use Symfony\UX\LiveComponent\DefaultActionTrait;

/**
 * C3 · The prescription of ONE exercise of a day, in a side panel (Sheet) opened from the day's list
 * (ProgramDayExercises, which renders it keyed by exercise). Saved as soon as a field changes: an
 * invalid value only holds back this exercise, never the other rows.
 *
 * Closing validates: with an invalid value the panel opens again on the error ("fix or discard"), so
 * nothing is lost without the author knowing. Discarding is the list's own close, emitted by the button. Tells the list with emitUp(): `exercise:saved` (re-render
 * its rows), `exercise:closed`, `exercise:edit` (previous / next exercise).
 *
 * Its requests go to /_components: every action checks ProgramVoter::EDIT on the exercise's program.
 */
#[AsLiveComponent]
#[IsGranted(User::ROLE_ATHLETE)]
final class ProgramExerciseForm extends AbstractController
{
    use ComponentToolsTrait;
    use ComponentWithFormTrait;
    use DefaultActionTrait;

    /** Rest durations offered as one-click choices (seconds). */
    private const array REST_PRESETS = [0, 60, 90, 120, 180];

    /** Warm-up sets offered as one-click choices, besides none. */
    private const array WARMUP_PRESETS = ['0-1', '1-2', '2-3'];

    #[LiveProp]
    public ProgramExercise $programExercise;

    /**
     * The reps type picked in the panel, which decides the reps fields shown; null = read from the
     * prescription (getRepsMode()). Kept apart from it: a range whose max is not typed yet is stored as a
     * fixed value.
     */
    #[LiveProp]
    public ?RepsMode $pickedRepsMode = null;

    /** Time of the last save ("14:52"), null before the first one. */
    #[LiveProp]
    public ?string $savedAt = null;

    /** The last save was refused: the panel shows "not saved, fix or discard". */
    #[LiveProp]
    public bool $unsaved = false;

    /**
     * Bumped to open the panel again (a closed <dialog> only reopens when its element is new): after
     * an attempt to close it on an invalid value.
     */
    #[LiveProp]
    public int $openings = 0;

    public function __construct(
        private readonly ProgramEditor $editor,
        private readonly TranslatorInterface $translator,
        private readonly LocaleSwitcher $localeSwitcher,
    ) {
    }

    #[LiveAction]
    public function save(): void
    {
        $this->denyUnlessEditable();
        $this->unsaved = true;

        // Invalid: throws a 422 and the panel re-renders with the errors; nothing is flushed.
        $this->submitForm();

        $this->store();
    }

    /**
     * Picks how the reps are prescribed, before typing them: AMRAP clears them, a fixed value keeps the
     * min only. Saved at once unless reps are still to be typed (from AMRAP to a range or a fixed value).
     */
    #[LiveAction]
    public function reps(#[LiveArg] RepsMode $mode): void
    {
        $this->denyUnlessEditable();
        $this->pickedRepsMode = $mode;
        // An unchecked checkbox is submitted as null: '' would read as checked.
        $this->formValues['amrap'] = RepsMode::Amrap === $mode ? '1' : null;
        if (RepsMode::Range !== $mode) {
            $this->formValues['repsMax'] = '';
        }
        if (RepsMode::Amrap === $mode) {
            $this->formValues['repsMin'] = '';
        }

        if (RepsMode::Amrap === $mode || '' !== (string) ($this->formValues['repsMin'] ?? '')) {
            $this->save();

            return;
        }

        // Reps to type first: show the empty fields, without an error yet nor a "Saved at" that is no
        // longer true (soft reset: the values stay, the render does not submit them).
        $this->resetForm(true);
        $this->savedAt = null;
        $this->unsaved = false;
    }

    /**
     * A rest preset (0, 60, 90… s) picked with one click.
     */
    #[LiveAction]
    public function rest(#[LiveArg] int $seconds): void
    {
        $this->formValues['restSeconds'] = (string) $seconds;
        $this->save();
    }

    /**
     * A warm-up preset ("2-3", '' for none) picked with one click.
     */
    #[LiveAction]
    public function warmup(#[LiveArg] string $sets): void
    {
        $this->formValues['warmup'] = $sets;
        $this->save();
    }

    /**
     * A tempo preset picked with one click, typed as its label like the field itself.
     */
    #[LiveAction]
    public function tempo(#[LiveArg] string $preset): void
    {
        $this->formValues['tempo'] = TempoPreset::from($preset)->trans($this->translator);
        $this->save();
    }

    /**
     * The panel was closed (button, Escape, click outside): stored if valid, reopened on the error otherwise.
     */
    #[LiveAction]
    public function close(): void
    {
        if (!$this->stored()) {
            return;
        }

        $this->emitUp('exercise:closed');
    }

    /**
     * Goes to the previous / next exercise of the day, once this one is stored.
     */
    #[LiveAction]
    public function go(#[LiveArg] int $id): void
    {
        if (!$this->stored()) {
            return;
        }

        $this->emitUp('exercise:edit', ['id' => $id]);
    }

    public function getName(): string
    {
        return $this->programExercise->getExercise()->getDisplayName(Locale::resolve($this->localeSwitcher->getLocale()));
    }

    /**
     * Previous / next exercise of the day, for the panel's buttons.
     */
    public function getPrevious(): ?int
    {
        return $this->neighbour(-1);
    }

    public function getNext(): ?int
    {
        return $this->neighbour(1);
    }

    /**
     * @return array<int, TranslatableMessage> labels by seconds, worded as in the list ("1 min")
     */
    public function getRestPresets(): array
    {
        return array_combine(self::REST_PRESETS, array_map(RestDuration::label(...), self::REST_PRESETS));
    }

    /**
     * @return array<string, TranslatableMessage|string> labels by value of the field
     */
    public function getWarmupPresets(): array
    {
        return ['' => new TranslatableMessage('program.exercise.panel.warmup_none')] + array_combine(self::WARMUP_PRESETS, self::WARMUP_PRESETS);
    }

    /**
     * @return list<TempoPreset>
     */
    public function getTempoPresets(): array
    {
        return TempoPreset::cases();
    }

    public function getRepsMode(): RepsMode
    {
        return $this->pickedRepsMode ?? RepsMode::of($this->programExercise->getPrescription());
    }

    /**
     * @return list<RepsMode>
     */
    public function getRepsModes(): array
    {
        return RepsMode::cases();
    }

    /**
     * @return FormInterface<Prescription>
     */
    protected function instantiateForm(): FormInterface
    {
        $prescription = $this->programExercise->getPrescription();

        return $this->createForm(PrescriptionType::class, $prescription, ['in_block' => null !== $prescription->getGroupKey()]);
    }

    /**
     * Submits the current values: true once stored, false (the panel opened again on the error) when invalid.
     */
    private function stored(): bool
    {
        $this->denyUnlessEditable();
        try {
            $this->submitForm();
        } catch (UnprocessableEntityHttpException) {
            $this->unsaved = true;
            ++$this->openings;

            return false;
        }

        // No `exercise:saved`: the caller's own event (closed, edit) re-renders the list anyway.
        $this->store(false);

        return true;
    }

    private function store(bool $tellTheList = true): void
    {
        $this->editor->savePrescription($this->programExercise);
        // Read the fields back as stored: "3 - 1 - 1" → "3-1-1", "contrôlé" → "Contrôlé".
        $this->resetForm();
        $this->unsaved = false;
        $this->savedAt = new \DateTimeImmutable()->format('H:i');
        if ($tellTheList) {
            $this->emitUp('exercise:saved');
        }
    }

    private function neighbour(int $offset): ?int
    {
        $exercises = $this->programExercise->getDay()->getOrderedExercises();
        $index = array_search($this->programExercise, $exercises, true);

        return false === $index ? null : ($exercises[$index + $offset] ?? null)?->getId();
    }

    private function denyUnlessEditable(): void
    {
        $this->denyAccessUnlessGranted(ProgramVoter::EDIT, $this->programExercise->getDay()->getWeek()->getProgram());
    }
}

<?php

declare(strict_types=1);

namespace App\Form;

use App\Entity\Prescription;
use App\Enum\Muscle;
use App\Enum\SetTechnique;
use App\Enum\TempoPreset;
use App\ValueObject\Tempo;
use App\ValueObject\WarmupSets;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\CheckboxType;
use Symfony\Component\Form\Extension\Core\Type\EnumType;
use Symfony\Component\Form\Extension\Core\Type\IntegerType;
use Symfony\Component\Form\Extension\Core\Type\TextareaType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Validator\Constraints\Callback;
use Symfony\Component\Validator\Constraints\NotNull;
use Symfony\Component\Validator\Context\ExecutionContextInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * The prescription of an exercise of a day (§5.4), edited one exercise at a time (ProgramExerciseForm);
 * its rules are the constraints of App\Entity\Prescription (§7).
 *
 * Sets are a required integer: a cleared field is reported (NotNull) and not written, the setter taking
 * an int. The warm-up is checked here, not on the entity (see its field). A cleared rest is 0, "no rest" (§5.6). The tempo is shown and typed as a translated preset ("Contrôlé") or a notation,
 * the RPE with the locale's decimal separator. No placeholder: a greyed example reads like a value.
 *
 * @extends AbstractType<Prescription>
 */
final class PrescriptionType extends AbstractType
{
    public function __construct(
        private readonly TranslatorInterface $translator,
    ) {
    }

    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $storedWarmup = $options['data']?->getWarmup();

        $builder
            ->add('targetMuscle', EnumType::class, [
                'class' => Muscle::class,
                'label' => 'prescription.field.target_muscle',
            ])
            ->add('technique', EnumType::class, [
                'class' => SetTechnique::class,
                'label' => 'prescription.field.technique',
                // In a block, its type is set for all its exercises, in the block's header (§5.6); an exercise
                // alone is offered no block type (but keeps the one it has).
                'disabled' => $options['in_block'],
                'help' => $options['in_block'] ? 'prescription.help.technique_block' : null,
                'choice_filter' => $options['in_block'] ? null : static fn (?SetTechnique $technique): bool => !$technique instanceof SetTechnique || !$technique->isBlockTechnique() || $technique === $options['data']?->getTechnique(),
            ])
            ->add('warmup', TextType::class, [
                'label' => 'prescription.field.warmup',
                'required' => false,
                'help' => 'prescription.help.warmup',
                // A free text stored before the range existed ("2 light sets") stays until the coach changes it.
                'constraints' => [new Callback(static function (?string $warmup, ExecutionContextInterface $context) use ($storedWarmup): void {
                    if (null !== $warmup && $warmup !== $storedWarmup && !WarmupSets::tryFromString($warmup) instanceof WarmupSets) {
                        $context->addViolation('prescription.warmup_invalid');
                    }
                })],
                'attr' => ['maxlength' => 30],
            ])
            ->add('sets', IntegerType::class, [
                'label' => 'prescription.field.sets',
                'constraints' => [new NotNull()],
                'setter' => static function (Prescription $prescription, ?int $sets): void {
                    if (null !== $sets) {
                        $prescription->setSets($sets);
                    }
                },
                'attr' => ['min' => 1, 'max' => 10],
            ])
            ->add('repsMin', IntegerType::class, [
                'label' => 'program.exercise.panel.reps.from',
                'required' => false,
                'attr' => ['min' => 1, 'max' => 200],
            ])
            ->add('repsMax', IntegerType::class, [
                'label' => 'program.exercise.panel.reps.to',
                'required' => false,
                'attr' => ['min' => 1, 'max' => 200],
            ])
            ->add('amrap', CheckboxType::class, [
                'label' => false, // never shown: the panel's reps type sets it
                'required' => false,
                // Mapped after the reps: switching AMRAP on clears them (AMRAP excludes target reps).
                'setter' => static function (Prescription $prescription, bool $amrap): void {
                    if ($amrap) {
                        $prescription->setRepsMin(null)->setRepsMax(null);
                    }
                    $prescription->setAmrap($amrap);
                },
            ])
            ->add('timed', CheckboxType::class, [
                'label' => 'prescription.field.timed',
                'required' => false,
                'help' => 'prescription.help.timed',
            ])
            ->add('tempo', TextType::class, [
                'label' => 'prescription.field.tempo',
                'required' => false,
                'getter' => fn (Prescription $prescription): ?string => $prescription->getTempo()?->trans($this->translator),
                'setter' => fn (Prescription $prescription, ?string $tempo): Prescription => $prescription->setTempo($this->presetFromLabel($tempo) ?? $tempo),
                'help' => 'prescription.help.tempo',
                'attr' => ['maxlength' => 20],
            ])
            ->add('restSeconds', IntegerType::class, [
                'label' => 'prescription.field.rest_seconds',
                'required' => false,
                // Empty = 0: go straight to the next exercise, as in a block (§5.6).
                'setter' => static function (Prescription $prescription, ?int $seconds): void {
                    $prescription->setRestSeconds($seconds ?? 0);
                },
                'help' => 'prescription.help.rest_seconds',
                'attr' => ['min' => 0, 'max' => 600, 'step' => 15],
            ])
            ->add('percentRm', IntegerType::class, [
                'label' => 'prescription.field.percent_rm',
                'required' => false,
                'attr' => ['min' => 1, 'max' => 100],
            ])
            ->add('targetRpe', TextType::class, [
                'label' => 'prescription.field.target_rpe',
                'required' => false,
                // "8,5" in French: shown with the locale's decimal separator, typed with either.
                'getter' => fn (Prescription $prescription): ?string => null === $prescription->getTargetRpe() ? null : $this->decimal($prescription->getTargetRpe()),
                'attr' => ['inputmode' => 'decimal', 'maxlength' => 4],
            ])
            ->add('coachNotes', TextareaType::class, [
                'label' => 'prescription.field.coach_notes',
                'required' => false,
                'attr' => ['rows' => 3],
            ]);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => Prescription::class,
            // Built by ProgramExercise from its exercise, never by the form.
            'empty_data' => null,
            'in_block' => false,
        ]);
        $resolver->setAllowedTypes('in_block', 'bool');
    }

    /**
     * A stored decimal ("8.5", "8.0") as written in the current locale ("8,5", "8").
     */
    private function decimal(string $value): string
    {
        $formatter = new \NumberFormatter($this->translator->getLocale(), \NumberFormatter::DECIMAL);

        return (string) $formatter->format((float) $value);
    }

    /**
     * The preset whose translated label was typed ("contrôlé"), so the field reads back as it is shown.
     */
    private function presetFromLabel(?string $tempo): ?Tempo
    {
        $typed = mb_strtolower(trim((string) $tempo));
        foreach (TempoPreset::cases() as $preset) {
            if ('' !== $typed && mb_strtolower($preset->trans($this->translator)) === $typed) {
                return Tempo::fromString($preset->value);
            }
        }

        return null;
    }
}

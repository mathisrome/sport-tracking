<?php

declare(strict_types=1);

namespace App\Form;

use App\Dto\SessionFeedbackData;
use App\Entity\WorkoutSession;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\Form\Extension\Core\Type\IntegerType;
use Symfony\Component\Form\Extension\Core\Type\TextareaType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

/**
 * What the athlete felt about a completed session (A5, §7 "Fin de séance"), typed on a phone: the
 * session RPE from a list (1 to 10), the duration on a numeric keyboard, the elapsed time as its
 * placeholder ("elapsed_minutes" option), and a note, left out ("with_note" option) without the athlete's consent
 * (HealthDataConsent). Every field is optional.
 *
 * @extends AbstractType<SessionFeedbackData>
 */
final class SessionFeedbackType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $rpes = range(WorkoutSession::RPE_MIN, WorkoutSession::RPE_MAX);
        $durationAttr = [
            'inputmode' => 'numeric',
            'autocomplete' => 'off',
            'min' => WorkoutSession::DURATION_MIN,
            'max' => WorkoutSession::DURATION_MAX,
        ];
        if (null !== $options['elapsed_minutes']) {
            $durationAttr['placeholder'] = (string) $options['elapsed_minutes'];
        }

        $builder
            ->add('sessionRpe', ChoiceType::class, [
                'label' => 'workout.recap.field.rpe',
                'help' => 'workout.recap.help.rpe',
                'required' => false,
                'placeholder' => 'workout.recap.field.rpe_none',
                'choices' => array_combine($rpes, $rpes),
                'choice_translation_domain' => false,
            ])
            ->add('durationMinutes', IntegerType::class, [
                'label' => 'workout.recap.field.duration',
                'help' => 'workout.recap.help.duration',
                'help_translation_parameters' => ['%minutes%' => $options['elapsed_minutes']],
                'required' => false,
                'attr' => $durationAttr,
            ]);

        if ($options['with_note']) {
            $builder->add('note', TextareaType::class, [
                'label' => 'workout.recap.field.note',
                'required' => false,
                'attr' => [
                    'maxlength' => WorkoutSession::NOTE_MAX_LENGTH,
                    'rows' => 3,
                    'placeholder' => 'workout.recap.field.note_placeholder',
                ],
            ]);
        }
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => SessionFeedbackData::class,
            'elapsed_minutes' => null,
            'with_note' => true,
        ]);
        $resolver->setAllowedTypes('elapsed_minutes', ['null', 'int']);
        $resolver->setAllowedTypes('with_note', 'bool');
    }
}

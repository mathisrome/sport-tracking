<?php

declare(strict_types=1);

namespace App\Form;

use App\Dto\SetLogData;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\IntegerType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

/**
 * One set of a session (§7 "Série réalisée"), typed at the gym on a phone: numeric keyboards
 * (inputmode), the load in the profile unit or a free label, the RPE with a decimal comma. The
 * time, in minutes and seconds, only on a work set of a timed exercise ("timed").
 *
 * @extends AbstractType<SetLogData>
 */
final class SetLogType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('reps', IntegerType::class, [
                'label' => 'workout.set.field.reps',
                'attr' => ['inputmode' => 'numeric', 'autocomplete' => 'off', 'min' => 0, 'max' => 200],
            ])
            ->add('load', TextType::class, [
                'label' => 'workout.set.field.load',
                'required' => false,
                'attr' => ['inputmode' => 'decimal', 'autocomplete' => 'off', 'maxlength' => 50],
            ])
            ->add('rpe', TextType::class, [
                'label' => 'workout.set.field.rpe',
                'required' => $options['rpe_required'],
                'attr' => ['inputmode' => 'decimal', 'autocomplete' => 'off', 'maxlength' => 4],
            ]);
        if ($options['timed']) {
            $builder
                ->add('minutes', IntegerType::class, [
                    'label' => 'workout.set.field.minutes',
                    'required' => false,
                    'attr' => ['inputmode' => 'numeric', 'autocomplete' => 'off', 'min' => 0, 'max' => 99],
                ])
                ->add('seconds', IntegerType::class, [
                    'label' => 'workout.set.field.seconds',
                    'required' => false,
                    'attr' => ['inputmode' => 'numeric', 'autocomplete' => 'off', 'min' => 0, 'max' => 59],
                ]);
        }
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => SetLogData::class,
            'empty_data' => static fn (): SetLogData => new SetLogData(),
            'timed' => false,
            'rpe_required' => false,
        ]);
        $resolver->setAllowedTypes('timed', 'bool');
        $resolver->setAllowedTypes('rpe_required', 'bool');
    }
}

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
 * (inputmode), the load in the profile unit or a free label, the RPE with a decimal comma.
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
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => SetLogData::class,
            'empty_data' => static fn (): SetLogData => new SetLogData(),
            'rpe_required' => false,
        ]);
        $resolver->setAllowedTypes('rpe_required', 'bool');
    }
}

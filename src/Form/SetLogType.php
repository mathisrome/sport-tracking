<?php

declare(strict_types=1);

namespace App\Form;

use App\Dto\EffortData;
use App\Dto\SetLogData;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\CollectionType;
use Symfony\Component\Form\Extension\Core\Type\IntegerType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

/**
 * One set of a session (§7 "Série réalisée"), typed at the gym on a phone: numeric keyboards
 * (inputmode), the load in the profile unit or a free label, the RPE with a decimal comma, and the
 * drops of a drop set. The time, in minutes and seconds, only on a work set of a timed exercise ("timed").
 *
 * @extends AbstractType<SetLogData>
 */
final class SetLogType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        self::addEffort($builder, $options['rpe_required']);
        $builder
            // Rows added and removed by SetLogForm: the keys tell them apart.
            ->add('drops', CollectionType::class, [
                'label' => false,
                'entry_type' => SetDropType::class,
                'entry_options' => ['required' => false], // A row left empty is no drop.
                'allow_add' => true,
                'allow_delete' => true,
                'prototype' => false,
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

    /**
     * The fields a set and each of its drops share.
     *
     * @param FormBuilderInterface<covariant mixed> $builder
     */
    public static function addEffort(FormBuilderInterface $builder, bool $rpeRequired = false): void
    {
        $builder
            ->add('reps', IntegerType::class, [
                'label' => 'workout.set.field.reps',
                'attr' => ['inputmode' => 'numeric', 'autocomplete' => 'off', 'min' => 0, 'max' => 200],
            ])
            ->add('load', TextType::class, [
                'label' => 'workout.set.field.load',
                'attr' => ['inputmode' => 'decimal', 'autocomplete' => 'off', 'maxlength' => 50, 'pattern' => EffortData::LOAD_HTML_PATTERN],
            ])
            ->add('rpe', TextType::class, [
                'label' => 'workout.set.field.rpe',
                'required' => $rpeRequired,
                'attr' => ['inputmode' => 'decimal', 'autocomplete' => 'off', 'maxlength' => 4, 'pattern' => EffortData::RPE_PATTERN],
            ]);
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

<?php

declare(strict_types=1);

namespace App\Form;

use App\Entity\ProgramDay;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

/**
 * A day of a program week (§7): its name and, optionally, the weekday it is suggested on.
 *
 * @extends AbstractType<ProgramDay>
 */
final class ProgramDayType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('name', TextType::class, [
                'label' => 'program.day.field.name',
                // A cleared field gives '' rather than null, for NotBlank to report it.
                'empty_data' => '',
                'attr' => ['maxlength' => 100],
            ])
            ->add('suggestedWeekday', ChoiceType::class, [
                'label' => 'program.day.field.suggested_weekday',
                'required' => false,
                'placeholder' => 'program.day.no_weekday',
                'choices' => [
                    'weekday.1' => 1,
                    'weekday.2' => 2,
                    'weekday.3' => 3,
                    'weekday.4' => 4,
                    'weekday.5' => 5,
                    'weekday.6' => 6,
                    'weekday.7' => 7,
                ],
            ]);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => ProgramDay::class,
            // Created by ProgramWeek::addDay(), never by the form (ProgramDays builds it without a day for an empty week).
            'empty_data' => null,
        ]);
    }
}

<?php

declare(strict_types=1);

namespace App\Form;

use App\Entity\ProgramDay;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\CollectionType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Validator\Constraints\Valid;

/**
 * The days of a program week, edited together: data is ['days' => [day id => ProgramDay]].
 *
 * Keyed by id rather than by index: the days move between requests (reorder, duplicate, remove),
 * and a field must keep pointing at the same day.
 *
 * @extends AbstractType<array{days: array<int, ProgramDay>}>
 */
final class ProgramDaysType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder->add('days', CollectionType::class, [
            'entry_type' => ProgramDayType::class,
            'entry_options' => ['label' => false],
            'label' => false,
            'constraints' => [new Valid()],
        ]);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults(['data_class' => null]);
    }
}

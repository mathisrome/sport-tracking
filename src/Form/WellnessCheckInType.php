<?php

declare(strict_types=1);

namespace App\Form;

use App\Dto\WellnessCheckInData;
use App\Entity\WellnessCheckIn;
use App\Enum\WellnessCriterion;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\TextareaType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

/**
 * How the athlete feels before a session (A3, §7 "Check-in"): a slider by WellnessCriterion and a note,
 * all optional.
 *
 * @extends AbstractType<WellnessCheckInData>
 */
final class WellnessCheckInType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        foreach (WellnessCriterion::cases() as $criterion) {
            $builder->add($criterion->value, WellnessRatingType::class, ['label' => $criterion->label()]);
        }
        $builder->add('note', TextareaType::class, [
            'label' => 'wellness.field.note',
            'required' => false,
            'attr' => [
                'maxlength' => WellnessCheckIn::NOTE_MAX_LENGTH,
                'rows' => 3,
                'placeholder' => 'wellness.field.note_placeholder',
            ],
        ]);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults(['data_class' => WellnessCheckInData::class]);
    }
}

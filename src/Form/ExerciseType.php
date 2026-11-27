<?php

declare(strict_types=1);

namespace App\Form;

use App\Entity\Exercise;
use App\Enum\Muscle;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\EnumType;
use Symfony\Component\Form\Extension\Core\Type\TextareaType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\Extension\Core\Type\UrlType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

/**
 * Library exercise (§7): names FR / EN (at least one), muscles, YouTube link, instructions FR / EN.
 *
 * @extends AbstractType<Exercise>
 */
final class ExerciseType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('nameFr', TextType::class, [
                'label' => 'exercise.field.name_fr',
                'required' => false,
                'attr' => ['maxlength' => 100],
            ])
            ->add('nameEn', TextType::class, [
                'label' => 'exercise.field.name_en',
                'required' => false,
                'attr' => ['maxlength' => 100],
            ])
            ->add('primaryMuscle', EnumType::class, [
                'class' => Muscle::class,
                'label' => 'exercise.field.primary_muscle',
            ])
            ->add('secondaryMuscles', EnumType::class, [
                'class' => Muscle::class,
                'label' => 'exercise.field.secondary_muscles',
                'multiple' => true,
                'expanded' => true,
                'required' => false,
            ])
            ->add('youtubeUrl', UrlType::class, [
                'label' => 'exercise.field.youtube_url',
                'help' => 'exercise.help.youtube_url',
                'required' => false,
                'default_protocol' => null,
                'attr' => ['placeholder' => 'https://www.youtube.com/watch?v=…'],
            ])
            ->add('instructionsFr', TextareaType::class, [
                'label' => 'exercise.field.instructions_fr',
                'required' => false,
            ])
            ->add('instructionsEn', TextareaType::class, [
                'label' => 'exercise.field.instructions_en',
                'required' => false,
            ]);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => Exercise::class,
        ]);
    }
}

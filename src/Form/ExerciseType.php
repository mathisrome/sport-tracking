<?php

declare(strict_types=1);

namespace App\Form;

use App\Entity\Exercise;
use App\Entity\User;
use App\Enum\ExerciseScope;
use App\Enum\Muscle;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\EnumType;
use Symfony\Component\Form\Extension\Core\Type\TextareaType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\Extension\Core\Type\UrlType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

/**
 * Library exercise (§7): names FR / EN (at least one), muscles, YouTube link, instructions FR / EN.
 * Who adds an exercise as an admin also picks its library (option choose_library).
 *
 * @extends AbstractType<Exercise>
 */
final class ExerciseType extends AbstractType
{
    public function __construct(
        private readonly Security $security,
    ) {
    }

    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        if (true === $options['choose_library']) {
            $builder->add('library', EnumType::class, [
                'class' => ExerciseScope::class,
                'label' => 'exercise.field.library',
                'help' => 'exercise.help.library',
                'getter' => static fn (Exercise $exercise): ExerciseScope => $exercise->isGlobal() ? ExerciseScope::Global : ExerciseScope::Private,
                'setter' => function (Exercise $exercise, ?ExerciseScope $library): void {
                    $user = $this->security->getUser();
                    $exercise->setOwner(ExerciseScope::Private === $library && $user instanceof User ? $user : null);
                },
            ]);
        }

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
            'choose_library' => false,
        ]);
        $resolver->setAllowedTypes('choose_library', 'bool');
    }
}

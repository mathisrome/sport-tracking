<?php

declare(strict_types=1);

namespace App\Form;

use App\Dto\ProgramData;
use App\Entity\User;
use Symfony\Bridge\Doctrine\Form\Type\EntityType;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\DateType;
use Symfony\Component\Form\Extension\Core\Type\IntegerType;
use Symfony\Component\Form\Extension\Core\Type\TextareaType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * General information of a program (§7): name, athlete, goal, start date, planned weeks.
 *
 * The athlete is a choice among the "athletes" option (the author first, then their athletes), shown
 * only when there is more than one: an athlete without the coach role writes for themself, and the
 * athlete of an existing program does not change.
 *
 * @extends AbstractType<ProgramData>
 */
final class ProgramType extends AbstractType
{
    public function __construct(
        private readonly TranslatorInterface $translator,
    ) {
    }

    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder->add('name', TextType::class, [
            'label' => 'program.field.name',
            'attr' => ['maxlength' => 100],
        ]);

        /** @var list<User> $athletes */
        $athletes = $options['athletes'];
        if (\count($athletes) > 1) {
            $author = $athletes[0];
            $builder->add('athlete', EntityType::class, [
                'class' => User::class,
                'label' => 'program.field.athlete',
                'choices' => $athletes,
                'choice_label' => fn (User $athlete): string => $athlete === $author
                    ? $this->translator->trans('program.field.athlete_self', ['%name%' => $athlete->getDisplayName()])
                    : $athlete->getDisplayName(),
                'choice_translation_domain' => false,
            ]);
        }

        $builder
            ->add('goal', TextareaType::class, [
                'label' => 'program.field.goal',
                'required' => false,
            ])
            ->add('startDate', DateType::class, [
                'label' => 'program.field.start_date',
                'widget' => 'single_text',
                'input' => 'datetime_immutable',
            ])
            ->add('plannedWeeks', IntegerType::class, [
                'label' => 'program.field.planned_weeks',
                'help' => 'program.help.planned_weeks',
                'attr' => ['min' => 1, 'max' => 52],
            ]);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => ProgramData::class,
            'athletes' => [],
        ]);
        $resolver->setAllowedTypes('athletes', 'array');
    }
}

<?php

declare(strict_types=1);

namespace App\Form;

use App\Dto\SessionCommentData;
use App\Entity\WorkoutSession;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\TextareaType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Validator\Constraints\NotBlank;

/**
 * The coach's comment on a session (C4). Emptying it removes a comment already there ("commented" option);
 * without one, there is nothing to send.
 *
 * @extends AbstractType<SessionCommentData>
 */
final class SessionCommentType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder->add('comment', TextareaType::class, [
            'label' => 'workout.comment.field',
            'help' => $options['commented'] ? 'workout.comment.help_edit' : 'workout.comment.help',
            'required' => !$options['commented'],
            'constraints' => $options['commented'] ? [] : [new NotBlank(message: 'session_comment.blank', normalizer: 'trim')],
            'attr' => [
                'maxlength' => WorkoutSession::NOTE_MAX_LENGTH,
                'rows' => 4,
            ],
        ]);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults(['data_class' => SessionCommentData::class, 'commented' => false]);
        $resolver->setAllowedTypes('commented', 'bool');
    }
}

<?php

declare(strict_types=1);

namespace App\Form;

use App\Dto\InvitationData;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\EmailType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

/**
 * C6 · invite an athlete by email.
 *
 * @extends AbstractType<InvitationData>
 */
final class InvitationType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder->add('email', EmailType::class, [
            'label' => 'coaching.athletes.invite.email',
            'attr' => ['maxlength' => 180, 'autocomplete' => 'off', 'placeholder' => 'athlete@example.com'],
        ]);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults(['data_class' => InvitationData::class]);
    }
}

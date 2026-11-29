<?php

declare(strict_types=1);

namespace App\Form;

use App\Dto\RegistrationData;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\EmailType;
use Symfony\Component\Form\Extension\Core\Type\PasswordType;
use Symfony\Component\Form\Extension\Core\Type\RepeatedType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

/**
 * Account creation from an invitation link (§6.1).
 *
 * @extends AbstractType<RegistrationData>
 */
final class RegistrationType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('firstName', TextType::class, [
                'label' => 'profile.field.first_name',
                'attr' => ['maxlength' => 100, 'autocomplete' => 'given-name'],
            ])
            ->add('lastName', TextType::class, [
                'label' => 'profile.field.last_name',
                'attr' => ['maxlength' => 100, 'autocomplete' => 'family-name'],
            ])
            ->add('email', EmailType::class, [
                'label' => 'profile.field.email',
                'attr' => ['maxlength' => 180, 'autocomplete' => 'email'],
            ])
            ->add('plainPassword', RepeatedType::class, [
                'type' => PasswordType::class,
                'invalid_message' => 'profile.password.mismatch',
                'error_mapping' => ['.' => 'first'],
                'first_options' => [
                    'label' => 'registration.field.password',
                    'help' => 'profile.help.new_password',
                    'attr' => ['autocomplete' => 'new-password'],
                ],
                'second_options' => [
                    'label' => 'registration.field.password_repeat',
                    'attr' => ['autocomplete' => 'new-password'],
                ],
            ]);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults(['data_class' => RegistrationData::class]);
    }
}

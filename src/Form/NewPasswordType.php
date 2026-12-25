<?php

declare(strict_types=1);

namespace App\Form;

use App\Dto\NewPasswordData;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\PasswordType;
use Symfony\Component\Form\Extension\Core\Type\RepeatedType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

/**
 * The new password chosen from a reset link (§6.1).
 *
 * @extends AbstractType<NewPasswordData>
 */
final class NewPasswordType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder->add('plainPassword', RepeatedType::class, [
            'type' => PasswordType::class,
            'invalid_message' => 'profile.password.mismatch',
            'error_mapping' => ['.' => 'first'],
            // Typed passwords are kept after an error (docs/DESIGN.md, "Forms").
            'options' => ['always_empty' => false],
            'first_options' => [
                'label' => 'profile.field.new_password',
                'help' => 'profile.help.new_password',
                'attr' => ['autocomplete' => 'new-password'],
            ],
            'second_options' => [
                'label' => 'profile.field.new_password_repeat',
                'attr' => ['autocomplete' => 'new-password'],
            ],
        ]);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults(['data_class' => NewPasswordData::class]);
    }
}

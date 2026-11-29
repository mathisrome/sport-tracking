<?php

declare(strict_types=1);

namespace App\Form;

use App\Dto\UserData;
use App\Enum\Role;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\EmailType;
use Symfony\Component\Form\Extension\Core\Type\EnumType;
use Symfony\Component\Form\Extension\Core\Type\PasswordType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

/**
 * Account created by the admin (§6.4).
 *
 * @extends AbstractType<UserData>
 */
final class UserType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('firstName', TextType::class, [
                'label' => 'profile.field.first_name',
                'attr' => ['maxlength' => 100, 'autocomplete' => 'off'],
            ])
            ->add('lastName', TextType::class, [
                'label' => 'profile.field.last_name',
                'attr' => ['maxlength' => 100, 'autocomplete' => 'off'],
            ])
            ->add('email', EmailType::class, [
                'label' => 'profile.field.email',
                'attr' => ['maxlength' => 180, 'autocomplete' => 'off'],
            ])
            ->add('role', EnumType::class, [
                'class' => Role::class,
                'label' => 'admin.users.field.role',
            ])
            ->add('plainPassword', PasswordType::class, [
                'label' => 'admin.users.field.password',
                'help' => 'admin.users.help.password',
                // The Live Component re-reads the values from the view on each re-render.
                'always_empty' => false,
                'attr' => ['autocomplete' => 'new-password'],
            ]);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults(['data_class' => UserData::class]);
    }
}

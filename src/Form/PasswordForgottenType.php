<?php

declare(strict_types=1);

namespace App\Form;

use App\Dto\PasswordForgottenData;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\EmailType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

/**
 * "Forgot your password" (§6.1): the email of the account.
 *
 * @extends AbstractType<PasswordForgottenData>
 */
final class PasswordForgottenType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder->add('email', EmailType::class, [
            'label' => 'security.login.email',
            'attr' => ['maxlength' => 180, 'autocomplete' => 'email'],
        ]);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults(['data_class' => PasswordForgottenData::class]);
    }
}

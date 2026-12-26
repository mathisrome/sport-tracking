<?php

declare(strict_types=1);

namespace App\Form;

use App\Dto\ProfileData;
use App\Enum\Locale;
use App\Enum\NotificationChannel;
use App\Enum\NotificationEvent;
use App\Enum\WeightUnit;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\CheckboxType;
use Symfony\Component\Form\Extension\Core\Type\EmailType;
use Symfony\Component\Form\Extension\Core\Type\EnumType;
use Symfony\Component\Form\Extension\Core\Type\FileType;
use Symfony\Component\Form\Extension\Core\Type\FormType;
use Symfony\Component\Form\Extension\Core\Type\PasswordType;
use Symfony\Component\Form\Extension\Core\Type\RepeatedType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\Form\FormView;
use Symfony\Component\OptionsResolver\OptionsResolver;

/**
 * Profile (§6.1): identity and photo, password change, interface and session preferences,
 * notification channels per event.
 *
 * @extends AbstractType<ProfileData>
 */
final class ProfileType extends AbstractType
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
            ->add('avatar', FileType::class, [
                'label' => 'profile.field.avatar',
                'help' => 'profile.help.avatar',
                'required' => false,
                'attr' => ['accept' => implode(',', ProfileData::AVATAR_MIME_TYPES)],
            ]);

        if ($options['has_avatar']) {
            $builder->add('removeAvatar', CheckboxType::class, [
                'label' => 'profile.field.remove_avatar',
                'required' => false,
            ]);
        }

        // The form is a Live Component (App\Twig\Components\ProfileForm): its values are re-read from
        // the view on every re-render, so an "always empty" password would be lost before "Save".
        $builder
            ->add('currentPassword', PasswordType::class, [
                'label' => 'profile.field.current_password',
                'required' => false,
                'always_empty' => false,
                'attr' => ['autocomplete' => 'current-password'],
            ])
            ->add('newPassword', RepeatedType::class, [
                'type' => PasswordType::class,
                'options' => ['always_empty' => false],
                'required' => false,
                'invalid_message' => 'profile.password.mismatch',
                // Mismatch and length errors are shown on the first field, which has a row of its own.
                'error_mapping' => ['.' => 'first'],
                'first_options' => [
                    'label' => 'profile.field.new_password',
                    'help' => 'profile.help.new_password',
                    'attr' => ['autocomplete' => 'new-password'],
                ],
                'second_options' => [
                    'label' => 'profile.field.new_password_repeat',
                    'attr' => ['autocomplete' => 'new-password'],
                ],
            ])
            ->add('locale', EnumType::class, [
                'class' => Locale::class,
                'label' => 'profile.field.locale',
                'choice_label' => static fn (Locale $locale): string => $locale->nativeName(),
                'choice_translation_domain' => false,
            ])
            ->add('weightUnit', EnumType::class, [
                'class' => WeightUnit::class,
                'label' => 'profile.field.weight_unit',
            ])
            ->add('autoStartRest', CheckboxType::class, [
                'label' => 'profile.field.auto_start_rest',
                'help' => 'profile.help.auto_start_rest',
                'required' => false,
            ])
            // Required by the coach: shown ticked and locked, apart from the user's own choice, which is kept.
            ->add('rpeRequired', CheckboxType::class, [
                'label' => 'profile.field.rpe_required',
                'help' => $options['rpe_required_by_coach'] ? 'profile.help.rpe_required_by_coach' : 'profile.help.rpe_required',
                'required' => false,
            ] + ($options['rpe_required_by_coach'] ? ['mapped' => false, 'data' => true, 'disabled' => true] : []));

        $notifications = $builder->create('notifications', FormType::class, ['label' => false]);
        foreach (NotificationEvent::cases() as $event) {
            $notifications->add($event->value, EnumType::class, [
                'class' => NotificationChannel::class,
                'label' => $event->label(),
                'multiple' => true,
                'expanded' => true,
                'required' => false,
            ]);
        }
        $builder->add($notifications);
    }

    public function finishView(FormView $view, FormInterface $form, array $options): void
    {
        // Read by the form theme's file_widget (templates/form/shadcn_layout.html.twig).
        $view['avatar']->vars['button_label'] = 'profile.action.choose_avatar';
        $view['avatar']->vars['max_size'] = ProfileData::AVATAR_MAX_SIZE;
        $view['avatar']->vars['max_size_message'] = 'profile.avatar.too_large';
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => ProfileData::class,
            'has_avatar' => false,
            'rpe_required_by_coach' => false,
        ]);
        $resolver->setAllowedTypes('has_avatar', 'bool');
        $resolver->setAllowedTypes('rpe_required_by_coach', 'bool');
    }
}

<?php

declare(strict_types=1);

namespace App\Form;

use App\Enum\WellnessRating;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\CallbackTransformer;
use Symfony\Component\Form\Exception\TransformationFailedException;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\Form\FormView;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Translation\TranslatableMessage;

/**
 * A WellnessRating on a slider (the form theme's wellness_rating_row). The slider has one more position
 * before 1, "not set": a slider always has a value, and a rating nobody gave must not be stored.
 *
 * @extends AbstractType<WellnessRating>
 */
final class WellnessRatingType extends AbstractType
{
    public const string NOT_SET = '0';

    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder->addViewTransformer(new CallbackTransformer(
            static fn (?WellnessRating $rating): string => $rating instanceof WellnessRating ? (string) $rating->value : self::NOT_SET,
            static function (mixed $value): ?WellnessRating {
                if (null === $value || '' === $value || self::NOT_SET === $value) {
                    return null;
                }

                return array_find(WellnessRating::cases(), static fn (WellnessRating $rating): bool => (string) $rating->value === $value)
                    ?? throw new TransformationFailedException('Not a rating.');
            },
        ));
    }

    public function buildView(FormView $view, FormInterface $form, array $options): void
    {
        // What each position says, the first being NOT_SET.
        $view->vars['position_labels'] = [
            new TranslatableMessage('wellness.rating.none'),
            ...array_map(static fn (WellnessRating $rating): TranslatableMessage => $rating->summary(), WellnessRating::cases()),
        ];
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'compound' => false,
            'required' => false,
            'invalid_message' => 'wellness.rating_range',
        ]);
    }
}

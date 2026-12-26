<?php

declare(strict_types=1);

namespace App\Form;

use App\Dto\SetDropData;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

/**
 * One drop of a set, typed under it (SetLogType).
 *
 * @extends AbstractType<SetDropData>
 */
final class SetDropType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        SetLogType::addRepsAndLoad($builder);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => SetDropData::class,
            'empty_data' => static fn (): SetDropData => new SetDropData(),
        ]);
    }
}

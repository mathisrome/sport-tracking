<?php

declare(strict_types=1);

namespace App\ValueResolver;

use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Attribute\AsTargetedValueResolver;
use Symfony\Component\HttpKernel\Controller\ValueResolverInterface;
use Symfony\Component\HttpKernel\ControllerMetadata\ArgumentMetadata;
use Symfony\Component\Serializer\Exception\PartialDenormalizationException;
use Symfony\Component\Serializer\Normalizer\DenormalizerInterface;

/**
 * Reads a list's URL query (App\Util\ListQuery) back into its filter DTO, for the forms and actions opened
 * from the list: #[ValueResolver(ListQueryValueResolver::class)]. Like #[MapQueryString], but a value
 * the DTO can't take (a muscle typed by hand, ?q[]=) is dropped, as the list itself does with its URL
 * props, instead of answering 404.
 */
#[AsTargetedValueResolver]
final readonly class ListQueryValueResolver implements ValueResolverInterface
{
    public function __construct(private DenormalizerInterface $denormalizer)
    {
    }

    /**
     * @return iterable<object>
     */
    public function resolve(Request $request, ArgumentMetadata $argument): iterable
    {
        $type = $argument->getType();
        if (null === $type || !class_exists($type)) {
            return [];
        }

        $query = $request->query->all();
        try {
            return [$this->denormalizer->denormalize($query, $type, 'csv', [DenormalizerInterface::COLLECT_DENORMALIZATION_ERRORS => true])];
        } catch (PartialDenormalizationException $exception) {
            foreach ($exception->getNotNormalizableValueErrors() as $error) {
                unset($query[(string) $error->getPath()]);
            }
        }

        return [$this->denormalizer->denormalize($query, $type, 'csv')];
    }
}

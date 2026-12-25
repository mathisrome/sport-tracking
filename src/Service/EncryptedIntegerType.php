<?php

declare(strict_types=1);

namespace App\Service;

use Doctrine\Bundle\DoctrineBundle\Attribute\AsDbalType;
use Doctrine\DBAL\Platforms\AbstractPlatform;

/**
 * The column type of an integer (or of an enum backed by one), stored like EncryptedTextType.
 */
#[AsDbalType('encrypted_integer')]
final class EncryptedIntegerType extends EncryptedTextType
{
    public function convertToPHPValue(mixed $value, AbstractPlatform $platform): ?int
    {
        $plain = parent::convertToPHPValue($value, $platform);

        return null === $plain ? null : (int) $plain;
    }
}

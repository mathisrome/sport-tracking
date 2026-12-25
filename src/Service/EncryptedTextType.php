<?php

declare(strict_types=1);

namespace App\Service;

use Doctrine\Bundle\DoctrineBundle\Attribute\AsDbalType;
use Doctrine\DBAL\Platforms\AbstractPlatform;
use Doctrine\DBAL\Types\Type;

/**
 * The column type of a text the database only holds encrypted (HealthDataCipher). SQL can tell whether there is
 * one (IS NULL), not compare, sort nor search it.
 */
#[AsDbalType('encrypted_text')]
class EncryptedTextType extends Type
{
    public function __construct(private readonly HealthDataCipher $cipher)
    {
    }

    public function getSQLDeclaration(array $column, AbstractPlatform $platform): string
    {
        return $platform->getClobTypeDeclarationSQL($column);
    }

    public function convertToDatabaseValue(#[\SensitiveParameter] mixed $value, AbstractPlatform $platform): ?string
    {
        return null === $value ? null : $this->cipher->encrypt((string) $value);
    }

    public function convertToPHPValue(mixed $value, AbstractPlatform $platform): mixed
    {
        return null === $value ? null : $this->cipher->decrypt($value);
    }
}

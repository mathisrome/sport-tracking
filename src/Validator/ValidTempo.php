<?php

declare(strict_types=1);

namespace App\Validator;

use Symfony\Component\Validator\Constraint;

/**
 * The value is a tempo (§2): a preset (Control, Paused) or a digit notation such as "3-1-1-0".
 *
 * Validated through App\ValueObject\Tempo::tryFromString(), the single definition of a tempo.
 */
#[\Attribute(\Attribute::TARGET_PROPERTY | \Attribute::TARGET_METHOD | \Attribute::IS_REPEATABLE)]
final class ValidTempo extends Constraint
{
    public const string INVALID_TEMPO_ERROR = '5c6b1f0e-2f0a-4c6e-9d7c-3c1b8e4a7f21';

    protected const ERROR_NAMES = [
        self::INVALID_TEMPO_ERROR => 'INVALID_TEMPO_ERROR',
    ];

    public string $message = 'tempo.invalid';

    /**
     * @param string[]|null $groups
     */
    public function __construct(?string $message = null, ?array $groups = null, mixed $payload = null)
    {
        parent::__construct(null, $groups, $payload);

        $this->message = $message ?? $this->message;
    }
}

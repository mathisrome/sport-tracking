<?php

declare(strict_types=1);

namespace App\Validator;

use Symfony\Component\Validator\Constraint;

/**
 * An athlete has at most one active coach at a time (§3). Class constraint on CoachAthlete.
 *
 * The unique index on coach_athlete.active_athlete_id backs it up against concurrent acceptances.
 */
#[\Attribute(\Attribute::TARGET_CLASS)]
final class OneActiveCoachPerAthlete extends Constraint
{
    public const string ALREADY_COACHED_ERROR = '8f3d2a61-4b7e-4c39-a0d5-6e1f9b2c7a48';

    protected const ERROR_NAMES = [
        self::ALREADY_COACHED_ERROR => 'ALREADY_COACHED_ERROR',
    ];

    public string $message = 'coach_athlete.already_coached';

    /**
     * @param string[]|null $groups
     */
    public function __construct(?string $message = null, ?array $groups = null, mixed $payload = null)
    {
        parent::__construct(null, $groups, $payload);

        $this->message = $message ?? $this->message;
    }

    public function getTargets(): string
    {
        return self::CLASS_CONSTRAINT;
    }
}

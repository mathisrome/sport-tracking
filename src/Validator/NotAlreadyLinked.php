<?php

declare(strict_types=1);

namespace App\Validator;

use Symfony\Component\Validator\Constraint;

/**
 * A coach cannot invite themselves, an athlete they already coach, or an email they already
 * invited (§7). Class constraint on App\Dto\InvitationData.
 */
#[\Attribute(\Attribute::TARGET_CLASS)]
final class NotAlreadyLinked extends Constraint
{
    public string $selfMessage = 'coach_athlete.self_coaching';
    public string $coachedMessage = 'coach_athlete.already_linked';
    public string $invitedMessage = 'coach_athlete.already_invited';

    /**
     * @param string[]|null $groups
     */
    public function __construct(?array $groups = null, mixed $payload = null)
    {
        parent::__construct(null, $groups, $payload);
    }

    public function getTargets(): string
    {
        return self::CLASS_CONSTRAINT;
    }
}

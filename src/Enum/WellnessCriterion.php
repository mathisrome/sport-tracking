<?php

declare(strict_types=1);

namespace App\Enum;

use Symfony\Component\Translation\TranslatableMessage;
use Symfony\Contracts\Translation\TranslatableInterface;

/**
 * What an athlete rates before a session (§5.5 WellnessCheckIn, A3), each from 1 (very bad) to 5 (very
 * good): no soreness and no stress are a 5. The order is the screen's. Each value is the name of a
 * property of WellnessCheckInData.
 */
enum WellnessCriterion: string implements TranslatableInterface
{
    use TranslatableEnum;

    case Mood = 'mood';
    case Sleep = 'sleep';
    case Energy = 'energy';
    case SorenessUpper = 'sorenessUpper';
    case SorenessLower = 'sorenessLower';
    case Nutrition = 'nutrition';
    case Stress = 'stress';
    case Motivation = 'motivation';

    public function label(): TranslatableMessage
    {
        return match ($this) {
            self::Mood => new TranslatableMessage('wellness.criterion.mood'),
            self::Sleep => new TranslatableMessage('wellness.criterion.sleep'),
            self::Energy => new TranslatableMessage('wellness.criterion.energy'),
            self::SorenessUpper => new TranslatableMessage('wellness.criterion.soreness_upper'),
            self::SorenessLower => new TranslatableMessage('wellness.criterion.soreness_lower'),
            self::Nutrition => new TranslatableMessage('wellness.criterion.nutrition'),
            self::Stress => new TranslatableMessage('wellness.criterion.stress'),
            self::Motivation => new TranslatableMessage('wellness.criterion.motivation'),
        };
    }
}

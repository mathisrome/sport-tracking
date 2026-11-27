<?php

declare(strict_types=1);

namespace App\Enum;

use Symfony\Component\Translation\TranslatableMessage;
use Symfony\Contracts\Translation\TranslatableInterface;

/**
 * How the sets of a prescribed exercise are performed (§2, from the Excel).
 */
enum SetTechnique: string implements TranslatableInterface
{
    use TranslatableEnum;

    case StraightSet = 'straight_set';
    case TopSet = 'top_set';
    case BackOffSet = 'back_off_set';
    case Aps = 'aps';
    case BiSet = 'bi_set';
    case GiantSet = 'giant_set';
    case Superset = 'superset';
    case DropSet = 'drop_set';
    case RestPause = 'rest_pause';
    case MyoReps = 'myo_reps';

    public function label(): TranslatableMessage
    {
        return match ($this) {
            self::StraightSet => new TranslatableMessage('set_technique.straight_set'),
            self::TopSet => new TranslatableMessage('set_technique.top_set'),
            self::BackOffSet => new TranslatableMessage('set_technique.back_off_set'),
            self::Aps => new TranslatableMessage('set_technique.aps'),
            self::BiSet => new TranslatableMessage('set_technique.bi_set'),
            self::GiantSet => new TranslatableMessage('set_technique.giant_set'),
            self::Superset => new TranslatableMessage('set_technique.superset'),
            self::DropSet => new TranslatableMessage('set_technique.drop_set'),
            self::RestPause => new TranslatableMessage('set_technique.rest_pause'),
            self::MyoReps => new TranslatableMessage('set_technique.myo_reps'),
        };
    }
}

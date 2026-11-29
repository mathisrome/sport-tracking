<?php

declare(strict_types=1);

namespace App\Dto;

use App\Enum\ExerciseScope;
use App\Enum\Muscle;
use App\ValueObject\YouTubeVideo;

/**
 * One line of the exercise library table (C5), resolved for the viewer: name in their language and
 * the actions they are allowed.
 */
final readonly class ExerciseRow
{
    /**
     * @param list<Muscle> $secondaryMuscles
     * @param bool         $editable         the viewer manages this exercise
     * @param bool         $used             referenced by a program or a session, hence not deletable
     */
    public function __construct(
        public int $id,
        public string $name,
        public Muscle $primaryMuscle,
        public array $secondaryMuscles,
        public ExerciseScope $scope,
        public ?YouTubeVideo $video,
        public bool $editable,
        public bool $used,
    ) {
    }

    public function isDeletable(): bool
    {
        return $this->editable && !$this->used;
    }
}

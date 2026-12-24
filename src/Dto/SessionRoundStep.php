<?php

declare(strict_types=1);

namespace App\Dto;

use App\Entity\SessionExercise;
use App\Util\RestDuration;
use Symfony\Component\Translation\TranslatableMessage;

/**
 * One set to perform in a round of a grouped block (§5.6): the exercise, its set number, and what comes
 * after it.
 */
final readonly class SessionRoundStep
{
    public function __construct(
        public SessionExercise $exercise,
        public int $number,
        /** Letter of the exercise performed next, null when it is the same one, or on the block's last set. */
        public ?string $nextLetter = null,
    ) {
    }

    /**
     * The rest prescribed after this exercise ("Rest: 2 min"); without any, "Straight to I", or nothing
     * when no other exercise follows.
     */
    public function transition(): ?TranslatableMessage
    {
        $rest = $this->exercise->getPrescription()->getRestSeconds();

        return match (true) {
            $rest > 0 => new TranslatableMessage('workout.round.rest', ['%duration%' => RestDuration::label($rest)]),
            null !== $this->nextLetter => new TranslatableMessage('workout.round.chain', ['%letter%' => $this->nextLetter]),
            default => null,
        };
    }
}

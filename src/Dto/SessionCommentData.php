<?php

declare(strict_types=1);

namespace App\Dto;

use App\Entity\WorkoutSession;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * The coach's comment on a session (C4, App\Form\SessionCommentType).
 */
final class SessionCommentData
{
    #[Assert\Length(max: WorkoutSession::NOTE_MAX_LENGTH)]
    public ?string $comment = null;

    public static function fromSession(WorkoutSession $session): self
    {
        $data = new self();
        $data->comment = $session->getCoachComment();

        return $data;
    }
}

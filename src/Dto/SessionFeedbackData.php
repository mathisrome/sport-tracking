<?php

declare(strict_types=1);

namespace App\Dto;

use App\Entity\WorkoutSession;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * What the athlete felt about a completed session (A5, §7 "Fin de séance", App\Form\SessionFeedbackType):
 * every field is optional. An empty duration keeps the elapsed time.
 */
final class SessionFeedbackData
{
    #[Assert\Range(notInRangeMessage: 'session_feedback.rpe_range', min: WorkoutSession::RPE_MIN, max: WorkoutSession::RPE_MAX)]
    public ?int $sessionRpe = null;

    #[Assert\Range(notInRangeMessage: 'session_feedback.duration_range', min: WorkoutSession::DURATION_MIN, max: WorkoutSession::DURATION_MAX)]
    public ?int $durationMinutes = null;

    #[Assert\Length(max: WorkoutSession::NOTE_MAX_LENGTH)]
    public ?string $note = null;

    public static function fromSession(WorkoutSession $session): self
    {
        $data = new self();
        $data->sessionRpe = $session->getSessionRpe();
        $data->durationMinutes = $session->getDurationMinutes();
        $data->note = $session->getAthleteNote();

        return $data;
    }
}

<?php

declare(strict_types=1);

namespace App\MessageHandler;

use App\Dto\CoachNews;
use App\Entity\User;
use App\Entity\WorkoutSession;
use App\Enum\NotificationEvent;
use App\Message\CoachCommentNotice;
use App\Repository\WorkoutSessionRepository;
use App\Service\AthleteNotifier;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;
use Symfony\Component\Translation\TranslatableMessage;

/**
 * Tells an athlete that their coach commented a session. The comment itself is never sent: it may speak of the
 * athlete's health, and a mail or a locked screen is no place for it.
 */
#[AsMessageHandler]
final readonly class CoachCommentNoticeHandler
{
    public function __construct(
        private WorkoutSessionRepository $workoutSessionRepository,
        private AthleteNotifier $athleteNotifier,
    ) {
    }

    public function __invoke(CoachCommentNotice $message): void
    {
        $session = $this->workoutSessionRepository->find($message->sessionId);
        // Deleted, or its comment removed since.
        if (!$session instanceof WorkoutSession || null === $session->getCoachComment()) {
            return;
        }

        $coach = $session->getProgram()->getAuthor();
        if (!$coach instanceof User) {
            return;
        }

        $parameters = ['%coach%' => $coach->getDisplayName(), '%day%' => $session->getProgramDay()->getName()];
        $this->athleteNotifier->tell($session->getAthlete(), $coach, new CoachNews(
            NotificationEvent::CoachComment,
            new TranslatableMessage('workout.comment.notice.title', $parameters),
            new TranslatableMessage('workout.comment.notice.body', $parameters),
            new TranslatableMessage('workout.comment.notice.cta'),
            'app_workout_session_recap',
            // An address with a query is loaded anew, even when the summary is already on screen without the comment
            // (push_sync_controller.js).
            ['id' => $session->getId(), 'from' => 'comment'],
            'comment-'.$session->getId(),
        ));
    }
}

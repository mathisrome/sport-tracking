<?php

declare(strict_types=1);

namespace App\Service;

use App\Entity\WorkoutSession;
use App\Message\CoachCommentNotice;
use App\Util\BlankText;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Clock\ClockInterface;
use Symfony\Component\Messenger\MessageBusInterface;

/**
 * The coach's comment on a session (C4). Its athlete is told of a new one (§8), not of each correction of it.
 * Rights are checked by the caller (WorkoutSessionVoter::COMMENT).
 */
final readonly class SessionCommenter
{
    public function __construct(
        private EntityManagerInterface $entityManager,
        private MessageBusInterface $messageBus,
        private ClockInterface $clock,
    ) {
    }

    /**
     * A blank comment removes the one there.
     */
    public function save(WorkoutSession $session, ?string $comment): void
    {
        $comment = BlankText::toNull($comment);
        $isNew = null !== $comment && null === $session->getCoachComment();
        $session->comment($comment, $this->clock->now());
        $this->entityManager->flush();

        if ($isNew) {
            $this->messageBus->dispatch(new CoachCommentNotice((int) $session->getId()));
        }
    }
}

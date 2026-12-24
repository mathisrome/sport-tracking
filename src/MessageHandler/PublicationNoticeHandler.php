<?php

declare(strict_types=1);

namespace App\MessageHandler;

use App\Entity\Program;
use App\Entity\ProgramWeek;
use App\Message\PublicationNotice;
use App\Repository\ProgramRepository;
use App\Service\PublicationNotifier;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;

#[AsMessageHandler]
final readonly class PublicationNoticeHandler
{
    public function __construct(
        private ProgramRepository $programRepository,
        private PublicationNotifier $publicationNotifier,
    ) {
    }

    public function __invoke(PublicationNotice $message): void
    {
        $program = $this->programRepository->find($message->programId);
        // Archived or deleted since.
        if (!$program instanceof Program || !$program->isActive()) {
            return;
        }

        if (null === $message->weekNumber) {
            $this->publicationNotifier->announceProgram($program);
        } elseif (($week = $program->getWeek($message->weekNumber)) instanceof ProgramWeek) {
            $this->publicationNotifier->announceWeek($week);
        }
    }
}

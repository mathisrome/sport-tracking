<?php

declare(strict_types=1);

namespace App\Service;

use App\Dto\CoachNews;
use App\Entity\Program;
use App\Entity\ProgramWeek;
use App\Entity\User;
use App\Enum\NotificationEvent;
use Symfony\Component\Translation\TranslatableMessage;

/**
 * Tells an athlete that their coach published their program, or a new week of it (§8, AthleteNotifier). Called by
 * the worker (PublicationNoticeHandler).
 */
final readonly class PublicationNotifier
{
    public function __construct(
        private AthleteNotifier $athleteNotifier,
        private ProgramSchedule $programSchedule,
    ) {
    }

    public function announceProgram(Program $program): void
    {
        $this->announce($program, 'program', $this->programSchedule->playedWeek($program));
    }

    public function announceWeek(ProgramWeek $week): void
    {
        $this->announce($week->getProgram(), 'week', $week);
    }

    /**
     * @param 'program'|'week' $what
     */
    private function announce(Program $program, string $what, ?ProgramWeek $week): void
    {
        $coach = $program->getAuthor();
        if (!$coach instanceof User) {
            return;
        }

        $parameters = ['%coach%' => $coach->getDisplayName(), '%program%' => $program->getName(), '%number%' => $week?->getNumber()];
        $this->athleteNotifier->tell($program->getAthlete(), $coach, new CoachNews(
            NotificationEvent::WeekPublished,
            new TranslatableMessage('publication.'.$what.'.title', $parameters),
            new TranslatableMessage('publication.'.$what.'.body', $parameters),
            new TranslatableMessage('publication.cta'),
            'app_program_show',
            // The week is always named: an address with a query is loaded anew, even when the program is already on
            // screen as it was before (push_sync_controller.js).
            ['id' => $program->getId(), 'week' => $week?->getNumber()],
            'program-'.$program->getId(),
        ));
    }
}

<?php

declare(strict_types=1);

namespace App\Service;

use App\Dto\PushNotification;
use App\Entity\Program;
use App\Entity\ProgramWeek;
use App\Entity\User;
use App\Enum\Locale;
use App\Enum\NotificationChannel;
use App\Enum\NotificationEvent;
use Symfony\Bridge\Twig\Mime\TemplatedEmail;
use Symfony\Component\Mailer\MailerInterface;
use Symfony\Component\Mime\Address;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Tells an athlete that their coach published their program, or a new week of it (§8): on the channels chosen
 * in their profile only, in its language. Called by the worker (PublicationNoticeHandler).
 */
final readonly class PublicationNotifier
{
    /** A phone turned off for a few days still hears of it. */
    private const int TTL_SECONDS = 7 * 24 * 3600;

    public function __construct(
        private PushNotifier $pushNotifier,
        private MailerInterface $mailer,
        private ProgramSchedule $programSchedule,
        private TranslatorInterface $translator,
        private UrlGeneratorInterface $urlGenerator,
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
        $athlete = $program->getAthlete();
        $coach = $program->getAuthor();
        if (!$coach instanceof User || !$athlete->isActive()) {
            return;
        }

        $locale = Locale::ofProfile($athlete->getLocale())->value;
        $parameters = ['%coach%' => $coach->getDisplayName(), '%program%' => $program->getName(), '%number%' => $week?->getNumber()];
        $title = $this->translator->trans('publication.'.$what.'.title', $parameters, locale: $locale);
        $body = $this->translator->trans('publication.'.$what.'.body', $parameters, locale: $locale);
        // The week is always named: an address with a query is loaded anew, even when the program is already on
        // screen as it was before (push_sync_controller.js).
        $route = ['id' => $program->getId(), 'week' => $week?->getNumber()];
        $channels = $athlete->getNotificationChannels(NotificationEvent::WeekPublished);

        if (\in_array(NotificationChannel::Email, $channels, true)) {
            $this->mailer->send(new TemplatedEmail()
                ->to(new Address((string) $athlete->getEmail(), $athlete->getDisplayName()))
                ->replyTo(new Address((string) $coach->getEmail(), $coach->getDisplayName()))
                ->subject($title)
                ->locale($locale)
                ->htmlTemplate('email/publication.html.twig')
                ->textTemplate('email/publication.txt.twig')
                // Scalars only: the message is serialized for the async transport.
                ->context(['body' => $body, 'program_url' => $this->urlGenerator->generate('app_program_show', $route, UrlGeneratorInterface::ABSOLUTE_URL)]));
        }

        if (\in_array(NotificationChannel::Push, $channels, true)) {
            $this->pushNotifier->send($athlete, new PushNotification(
                $title,
                $body,
                $this->urlGenerator->generate('app_program_show', $route),
                'program-'.$program->getId(),
                self::TTL_SECONDS,
            ));
        }
    }
}

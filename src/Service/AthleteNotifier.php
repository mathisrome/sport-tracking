<?php

declare(strict_types=1);

namespace App\Service;

use App\Dto\CoachNews;
use App\Dto\PushNotification;
use App\Entity\User;
use App\Enum\Locale;
use App\Enum\NotificationChannel;
use Symfony\Bridge\Twig\Mime\TemplatedEmail;
use Symfony\Component\Mailer\MailerInterface;
use Symfony\Component\Mime\Address;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Tells an athlete what their coach did (§8): on the channels chosen in their profile only, in its language.
 * Called by the worker.
 */
final readonly class AthleteNotifier
{
    /** A phone turned off for a few days still hears of it. */
    private const int TTL_SECONDS = 7 * 24 * 3600;

    public function __construct(
        private PushNotifier $pushNotifier,
        private MailerInterface $mailer,
        private TranslatorInterface $translator,
        private UrlGeneratorInterface $urlGenerator,
    ) {
    }

    public function tell(User $athlete, User $coach, CoachNews $news): void
    {
        if (!$athlete->isActive()) {
            return;
        }

        $locale = Locale::ofProfile($athlete->getLocale())->value;
        $title = $news->title->trans($this->translator, $locale);
        $body = $news->body->trans($this->translator, $locale);
        $channels = $athlete->getNotificationChannels($news->event);

        if (\in_array(NotificationChannel::Email, $channels, true)) {
            $this->mailer->send(new TemplatedEmail()
                ->to(new Address((string) $athlete->getEmail(), $athlete->getDisplayName()))
                ->replyTo(new Address((string) $coach->getEmail(), $coach->getDisplayName()))
                ->subject($title)
                ->locale($locale)
                ->htmlTemplate('email/coach_news.html.twig')
                ->textTemplate('email/coach_news.txt.twig')
                // Scalars only: the message is serialized for the async transport.
                ->context([
                    'body' => $body,
                    'cta' => $news->cta->trans($this->translator, $locale),
                    'page_url' => $this->urlGenerator->generate($news->route, $news->routeParameters, UrlGeneratorInterface::ABSOLUTE_URL),
                ]));
        }

        if (\in_array(NotificationChannel::Push, $channels, true)) {
            $this->pushNotifier->send($athlete, new PushNotification(
                $title,
                $body,
                $this->urlGenerator->generate($news->route, $news->routeParameters),
                $news->tag,
                self::TTL_SECONDS,
            ));
        }
    }
}

<?php

declare(strict_types=1);

namespace App\Service;

use App\Dto\PushNotification;
use App\Dto\SessionRoundStep;
use App\Entity\RestTimer;
use App\Enum\Locale;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Tells an athlete on their devices that their rest is nearly over, then over and what comes next (§5.7), in
 * the language of their profile: the worker has no request to read it from. The second notification takes the
 * place of the first.
 */
final readonly class RestNotifier
{
    /** A phone out of reach for a minute is told nothing: the rest is long over. */
    private const int END_TTL_SECONDS = 60;

    public function __construct(
        private PushNotifier $pushNotifier,
        private BlockRoundPlanner $blockRoundPlanner,
        private TranslatorInterface $translator,
        private UrlGeneratorInterface $urlGenerator,
    ) {
    }

    public function remind(RestTimer $timer): void
    {
        $this->notify($timer, $this->trans($timer, 'workout.rest.push.reminder', ['%seconds%' => RestTimer::REMINDER_SECONDS]), RestTimer::REMINDER_SECONDS);
    }

    public function announceEnd(RestTimer $timer): void
    {
        $this->notify($timer, $this->trans($timer, 'workout.rest.push.over'), self::END_TTL_SECONDS);
    }

    private function notify(RestTimer $timer, string $title, int $ttl): void
    {
        $session = $timer->getSession();
        $this->pushNotifier->send($session->getAthlete(), new PushNotification(
            $title,
            $this->next($timer),
            $this->urlGenerator->generate('app_workout_session_show', ['id' => $session->getId()]),
            'rest-'.$session->getId(),
            $ttl,
            urgent: true,
        ));
    }

    /**
     * "I, Overhead Cable Extension, set 2".
     */
    private function next(RestTimer $timer): string
    {
        $next = $this->blockRoundPlanner->next($timer->getSession(), $timer->getTriggerSetLog());
        if (!$next instanceof SessionRoundStep) {
            return $this->trans($timer, 'workout.rest.push.no_set_left');
        }

        return $this->trans($timer, 'workout.rest.push.next', [
            '%letter%' => $next->exercise->getLetter(),
            '%name%' => $next->exercise->getExercise()->getDisplayName($this->locale($timer)),
            '%number%' => $next->number,
        ]);
    }

    /**
     * @param array<string, string|int> $parameters
     */
    private function trans(RestTimer $timer, string $key, array $parameters = []): string
    {
        return $this->translator->trans($key, $parameters, locale: $this->locale($timer)->value);
    }

    private function locale(RestTimer $timer): Locale
    {
        return Locale::ofProfile($timer->getSession()->getAthlete()->getLocale());
    }
}

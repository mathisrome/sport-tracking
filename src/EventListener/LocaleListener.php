<?php

declare(strict_types=1);

namespace App\EventListener;

use App\Entity\User;
use App\Enum\Locale;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\HttpKernel\Event\RequestEvent;
use Symfony\Component\HttpKernel\KernelEvents;
use Symfony\Component\Security\Http\Event\LoginSuccessEvent;

/**
 * "Sticky" interface language (§8): the session holds the chosen locale (login-page selector,
 * overwritten at login by the profile language when set) and is fed to the framework's own
 * LocaleListener, which otherwise negotiates Accept-Language against enabled_locales.
 * App\Service\ProfileEditor also writes SESSION_KEY when the profile language changes.
 */
final class LocaleListener
{
    public const string SESSION_KEY = '_locale';

    /** Before the core LocaleListener (16), which applies the `_locale` attribute. */
    #[AsEventListener(event: KernelEvents::REQUEST, priority: 20)]
    public function onKernelRequest(RequestEvent $event): void
    {
        $request = $event->getRequest();
        if (!$request->hasPreviousSession() || $request->attributes->has('_locale')) {
            return;
        }

        $locale = $request->getSession()->get(self::SESSION_KEY);
        if (null !== $locale) {
            $request->attributes->set('_locale', $locale);
        }
    }

    #[AsEventListener]
    public function onLoginSuccess(LoginSuccessEvent $event): void
    {
        $user = $event->getUser();
        if ($user instanceof User && $user->getLocale() instanceof Locale) {
            $event->getRequest()->getSession()->set(self::SESSION_KEY, $user->getLocale()->value);
        }
    }
}

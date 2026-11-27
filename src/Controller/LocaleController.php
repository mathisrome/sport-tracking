<?php

declare(strict_types=1);

namespace App\Controller;

use App\Enum\Locale;
use App\EventListener\LocaleListener;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Attribute\Route;

final class LocaleController extends AbstractController
{
    /**
     * Language selector of the login page: remembers the choice in the session (an unknown
     * locale is a 404). The profile language, once set, still takes precedence.
     */
    #[Route('/locale/{locale}', name: 'app_locale_switch', methods: ['GET'])]
    public function switch(Locale $locale, Request $request): RedirectResponse
    {
        $request->getSession()->set(LocaleListener::SESSION_KEY, $locale->value);

        return $this->redirectToRoute('app_login');
    }
}

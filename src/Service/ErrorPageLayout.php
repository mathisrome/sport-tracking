<?php

declare(strict_types=1);

namespace App\Service;

use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\Security\Core\User\UserInterface;

/**
 * Layout of the error pages: a logged-in user keeps the sidebar on a 4xx, a visitor gets the centered page.
 * A server error (5xx) always gets the centered page: the sidebar reads the database, which may be the
 * very thing that failed, and a failing error page would leave Symfony's bare English one.
 */
final readonly class ErrorPageLayout
{
    public const string AUTHENTICATED = 'layout/app.html.twig';
    public const string ANONYMOUS = 'layout/centered.html.twig';

    public function __construct(
        private Security $security,
    ) {
    }

    public function template(int $statusCode): string
    {
        if ($statusCode >= 500) {
            return self::ANONYMOUS;
        }

        try {
            // The lazy firewall reloads the user from the database here.
            $user = $this->security->getUser();
        } catch (\Throwable) {
            return self::ANONYMOUS;
        }

        return $user instanceof UserInterface ? self::AUTHENTICATED : self::ANONYMOUS;
    }
}

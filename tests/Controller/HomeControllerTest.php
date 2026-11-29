<?php

declare(strict_types=1);

namespace App\Tests\Controller;

use App\Entity\User;
use App\Tests\Support\CreatesFrenchClient;
use App\Tests\Support\CreatesUsers;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

final class HomeControllerTest extends WebTestCase
{
    use CreatesFrenchClient;
    use CreatesUsers;

    public function testAuthenticatedHomeRendersSidebarLayout(): void
    {
        $client = self::createFrenchClient();
        $user = self::createUser('sidebar-test@sport-tracking.test', [User::ROLE_ATHLETE]);
        $client->loginUser($user);

        $client->request('GET', '/');

        self::assertResponseIsSuccessful();
        // sidebar-05 block: provider, sidebar, inset with trigger and breadcrumb.
        self::assertSelectorExists('[data-slot="sidebar-provider"] [data-slot="sidebar"]');
        self::assertSelectorExists('[data-slot="sidebar-inset"] [data-slot="sidebar-trigger"]');
        self::assertSelectorTextContains('[data-slot="breadcrumb-page"]', 'Tableau de bord');
        // Current route is highlighted in the collapsible menu.
        self::assertSelectorTextContains('[data-slot="sidebar-menu-sub-button"][data-active="true"]', 'Tableau de bord');
        // Footer shows the user and a working logout form.
        self::assertSelectorTextContains('[data-test="current-user"]', 'sidebar-test@sport-tracking.test');
        // sidebar-16 style user menu: avatar with initials, dropdown with a submitting logout item.
        self::assertSelectorTextContains('[data-slot="sidebar-footer"] [data-slot="avatar-fallback"]', 'SI');
        self::assertSelectorTextContains('[data-slot="sidebar-footer"] [data-slot="dropdown-menu-content"]', 'Sportif');
        self::assertSelectorExists('[data-slot="dropdown-menu-content"] form[action="/logout"] [data-slot="dropdown-menu-item"][type="submit"]');
        // No names in the profile yet: greeted by the start of the email.
        self::assertSelectorTextContains('main h1', 'sidebar-test');
    }
}

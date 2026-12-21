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
        self::assertSelectorTextContains('[data-slot="breadcrumb-page"]', 'Accueil');
        // Current route is highlighted in the collapsible menu.
        self::assertSelectorTextContains('[data-slot="sidebar-menu-sub-button"][data-active="true"]', 'Accueil');
        // Footer shows the user and a working logout form.
        self::assertSelectorTextContains('[data-test="current-user"]', 'sidebar-test@sport-tracking.test');
        // sidebar-16 style user menu: avatar with initials, dropdown with a submitting logout item.
        self::assertSelectorTextContains('[data-slot="sidebar-footer"] [data-slot="avatar-fallback"]', 'SI');
        self::assertSelectorTextContains('[data-slot="sidebar-footer"] [data-slot="dropdown-menu-content"]', 'Sportif');
        self::assertSelectorExists('[data-slot="dropdown-menu-content"] form[action="/logout"] [data-slot="dropdown-menu-item"][type="submit"]');
        // The page is named in its title; no names in the profile yet: greeted by the start of the email.
        self::assertSelectorTextSame('main h1', 'Accueil');
        self::assertSelectorTextContains('[data-test="home-greeting"]', 'sidebar-test');
        // The phone's tab bar, its home tab current; an athlete has no coaching nor admin card.
        self::assertSelectorTextContains('[data-test="tab-bar"] [data-test="tab-home"][aria-current="page"]', 'Accueil');
        self::assertSelectorNotExists('[data-test="home-coaching"]');
        self::assertSelectorNotExists('[data-test="home-admin"]');
    }

    public function testACoachReachesTheirAthletesFromHome(): void
    {
        $client = self::createFrenchClient();
        $client->loginUser(self::createUser('home-coach@sport-tracking.test', [User::ROLE_COACH]));

        $crawler = $client->request('GET', '/');

        self::assertResponseIsSuccessful();
        self::assertSelectorExists('[data-test="today-workout"]');
        $client->click($crawler->filter('[data-test="home-coaching-athletes"]')->link());
        self::assertResponseIsSuccessful();
        self::assertRouteSame('app_coaching_athlete_index');
        self::assertSelectorExists('[data-test="tab-athletes"][aria-current="page"]');
    }

    /**
     * The tab bar has no room for it: the home page is the only way there on a phone.
     */
    public function testACoachReachesTheirDashboardFromHome(): void
    {
        $client = self::createFrenchClient();
        $client->loginUser(self::createUser('home-coach@sport-tracking.test', [User::ROLE_COACH]));

        $crawler = $client->request('GET', '/');
        $link = $crawler->filter('[data-test="home-coaching-dashboard"]');

        self::assertSame('Tableau de bord coach', $link->text());
        $client->click($link->link());
        self::assertResponseIsSuccessful();
        self::assertRouteSame('app_coaching_dashboard');
    }

    public function testTheAdminReachesUsersAndExercisesFromHome(): void
    {
        $client = self::createFrenchClient();
        $client->loginUser(self::createUser('home-admin@sport-tracking.test', [User::ROLE_ADMIN]));

        $crawler = $client->request('GET', '/');

        self::assertResponseIsSuccessful();
        self::assertSelectorNotExists('[data-test="today-workout"]');
        self::assertSelectorNotExists('[data-test="home-coaching"]');
        self::assertSame('/admin/users', $crawler->filter('[data-test="home-admin-users"]')->attr('href'));
        self::assertSame('/exercises', $crawler->filter('[data-test="home-admin-exercises"]')->attr('href'));
    }
}

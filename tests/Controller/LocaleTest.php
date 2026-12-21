<?php

declare(strict_types=1);

namespace App\Tests\Controller;

use App\DataFixtures\UserFixtures;
use App\Entity\User;
use App\Enum\Locale;
use App\Tests\Support\CreatesUsers;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/**
 * Interface language (§8): profile preference, then login-page choice, then browser language.
 */
final class LocaleTest extends WebTestCase
{
    use CreatesUsers;

    private const string EMAIL = 'locale-coach@sport-tracking.test';

    /**
     * @return iterable<string, array{string, string, string}>
     */
    public static function browserLanguages(): iterable
    {
        yield 'french browser' => ['fr-FR,fr;q=0.9,en;q=0.8', 'fr', 'Connexion à votre compte'];
        yield 'english browser' => ['en-GB,en;q=0.9', 'en', 'Sign in to your account'];
        yield 'unsupported language falls back to french' => ['de-DE,de;q=0.9', 'fr', 'Connexion à votre compte'];
    }

    #[DataProvider('browserLanguages')]
    public function testLoginPageFollowsBrowserLanguage(string $acceptLanguage, string $lang, string $heading): void
    {
        $client = self::createClient(server: ['HTTP_ACCEPT_LANGUAGE' => $acceptLanguage]);

        $client->request('GET', '/login');

        self::assertResponseIsSuccessful();
        self::assertSelectorExists(\sprintf('html[lang="%s"]', $lang));
        self::assertSelectorTextContains('form h1', $heading);
        // Only the current language is shown as the active segment.
        self::assertSelectorExists(\sprintf('[data-test="locale-switcher"] button[aria-current="true"][data-active="true"][lang="%s"]', $lang));
        self::assertCount(1, $client->getCrawler()->filter('[data-test="locale-switcher"] button[data-active="true"]'));
    }

    public function testLoginPageSelectorSwitchesLanguageForTheSession(): void
    {
        $client = self::createClient(server: ['HTTP_ACCEPT_LANGUAGE' => 'fr']);
        $crawler = $client->request('GET', '/login');
        self::assertSelectorTextContains('[data-test="locale-switcher"] button[lang="en"]', 'English');
        self::assertSelectorTextContains('[data-test="locale-switcher"] button[lang="fr"]', 'Français');

        // submit() keeps the form's GET method (submitForm() would force POST).
        $client->submit($crawler->selectButton('English')->form());

        self::assertResponseRedirects('/login');
        $client->followRedirect();
        self::assertSelectorExists('html[lang="en"]');
        self::assertSelectorTextContains('form h1', 'Sign in to your account');
        self::assertSelectorExists('form button[type="submit"]:contains("Sign in")');

        // The choice outlives the request, despite the French browser.
        $client->request('GET', '/login');
        self::assertSelectorTextContains('form h1', 'Sign in to your account');

        $client->request('GET', '/locale/fr');
        $client->followRedirect();
        self::assertSelectorTextContains('form h1', 'Connexion à votre compte');
    }

    public function testUnknownLocaleIsNotFound(): void
    {
        $client = self::createClient();

        $client->request('GET', '/locale/de');

        self::assertResponseStatusCodeSame(404);
    }

    /**
     * @return iterable<string, array{Locale, string, string, string}>
     */
    public static function profileLanguages(): iterable
    {
        yield 'fr' => [Locale::Fr, 'en', 'Mon entraînement', 'Se déconnecter'];
        yield 'en' => [Locale::En, 'fr', 'My training', 'Sign out'];
    }

    /**
     * At login, the profile language wins over both the browser and the login-page choice.
     */
    #[DataProvider('profileLanguages')]
    public function testSidebarFollowsProfileLanguage(Locale $profile, string $other, string $training, string $logout): void
    {
        $client = $this->logInThroughForm($profile, $other);

        $client->request('GET', '/coaching');

        self::assertResponseIsSuccessful();
        self::assertSelectorExists(\sprintf('html[lang="%s"]', $profile->value));
        self::assertSelectorTextContains('[data-test="sidebar-section-training"]', $training);
        self::assertSelectorTextContains('[data-slot="dropdown-menu-content"] form[action="/logout"]', $logout);
    }

    public function testWithoutProfileLanguageTheSidebarFollowsTheBrowser(): void
    {
        $client = self::createClient(server: ['HTTP_ACCEPT_LANGUAGE' => 'en-US,en;q=0.9']);
        $client->loginUser(self::createUser(self::EMAIL, [User::ROLE_COACH]));

        $client->request('GET', '/');

        self::assertSelectorTextContains('[data-test="sidebar-section-training"]', 'My training');
        self::assertSelectorTextContains('[data-test="home-greeting"]', 'Hello');
    }

    public function testEnabledLocalesMatchTheLocaleEnum(): void
    {
        self::bootKernel();

        self::assertSame(Locale::values(), self::getContainer()->getParameter('kernel.enabled_locales'));
    }

    /**
     * Real form login (loginUser() skips LoginSuccessEvent), after picking $other on the login
     * page with a browser also asking for $other.
     */
    private function logInThroughForm(Locale $profile, string $other): KernelBrowser
    {
        $client = self::createClient(server: ['HTTP_ACCEPT_LANGUAGE' => $other, 'HTTP_ORIGIN' => 'http://localhost']);
        self::createUser(self::EMAIL, [User::ROLE_COACH], $profile);

        $client->request('GET', '/locale/'.$other);
        $crawler = $client->followRedirect();
        $client->submit($crawler->filter('form[action="/login"]')->form([
            '_username' => self::EMAIL,
            '_password' => UserFixtures::PASSWORD,
        ]));
        self::assertResponseRedirects('/');

        return $client;
    }
}

<?php

declare(strict_types=1);

namespace App\Tests\Controller;

use App\Entity\User;
use App\Tests\Support\CreatesUsers;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\ErrorHandler\Exception\FlattenException;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\HttpFoundation\Session\Session;
use Symfony\Component\HttpFoundation\Session\Storage\MockArraySessionStorage;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Symfony\Contracts\Translation\LocaleAwareInterface;

/**
 * Error pages (templates/bundles/TwigBundle/Exception/) as production renders them: kernel.debug off,
 * so Symfony shows them instead of its exception page.
 */
final class ErrorPageTest extends WebTestCase
{
    use CreatesUsers;

    private const string SIDEBAR = '[data-test="sidebar-section-training"]';

    /**
     * @return iterable<string, array{string, string, string}>
     */
    public static function languages(): iterable
    {
        yield 'fr' => ['fr', 'Accès refusé', 'Page introuvable'];
        yield 'en' => ['en', 'Access denied', 'Page not found'];
    }

    #[DataProvider('languages')]
    public function testAthleteRefusedACoachPageSeesAccessDeniedWithTheSidebar(string $lang, string $forbidden, string $notFound): void
    {
        $client = $this->loggedInAthlete($lang);

        $client->request('GET', '/exercises');

        self::assertResponseStatusCodeSame(403);
        $this->assertErrorPage($lang, $forbidden);
        self::assertSelectorExists(self::SIDEBAR);
    }

    #[DataProvider('languages')]
    public function testLoggedInUserOnAnUnknownUrlSeesNotFoundWithTheSidebar(string $lang, string $forbidden, string $notFound): void
    {
        $client = $this->loggedInAthlete($lang);

        $client->request('GET', '/does-not-exist/at-all');

        self::assertResponseStatusCodeSame(404);
        $this->assertErrorPage($lang, $notFound);
        self::assertSelectorExists(self::SIDEBAR);
    }

    #[DataProvider('languages')]
    public function testDeletedRecordIsNotFound(string $lang, string $forbidden, string $notFound): void
    {
        $client = $this->loggedInAthlete($lang);

        $client->request('GET', '/sessions/999999999');

        self::assertResponseStatusCodeSame(404);
        $this->assertErrorPage($lang, $notFound);
        self::assertSelectorExists(self::SIDEBAR);
    }

    #[DataProvider('languages')]
    public function testVisitorOnAnUnknownUrlSeesNotFoundOnTheCenteredLayout(string $lang, string $forbidden, string $notFound): void
    {
        $client = self::createClient(['debug' => false], ['HTTP_ACCEPT_LANGUAGE' => $lang]);

        $client->request('GET', '/does-not-exist');

        self::assertResponseStatusCodeSame(404);
        $this->assertErrorPage($lang, $notFound);
        self::assertSelectorNotExists(self::SIDEBAR);
        self::assertSelectorExists('[data-test="locale-switcher"]');
    }

    public function testErrorPageFollowsTheSessionLanguageOverTheBrowser(): void
    {
        $client = self::createClient(['debug' => false], ['HTTP_ACCEPT_LANGUAGE' => 'fr']);
        $client->request('GET', '/locale/en');

        $client->request('GET', '/does-not-exist');

        self::assertResponseStatusCodeSame(404);
        $this->assertErrorPage('en', 'Page not found');
    }

    /**
     * Any other status (here a 405: an unknown URL only answers GET) gets the generic page.
     */
    public function testOtherErrorsGetTheGenericPage(): void
    {
        $client = self::createClient(['debug' => false], ['HTTP_ACCEPT_LANGUAGE' => 'fr']);

        $client->request('POST', '/does-not-exist');

        self::assertResponseStatusCodeSame(405);
        $this->assertErrorPage('fr', "La page n'a pas pu s'afficher");
    }

    /**
     * A server error shows the generic page in the user's language, never the exception's message.
     */
    public function testServerErrorShowsNoTechnicalDetail(): void
    {
        $exception = $this->renderError('fr', new \RuntimeException('SQLSTATE[HY000] secret detail'));

        self::assertSame(500, $exception->getStatusCode());
        self::assertStringContainsString('Le problème vient de notre côté', $exception->getAsString());
        self::assertStringNotContainsString('SQLSTATE', $exception->getAsString());
        self::assertStringNotContainsString('secret detail', $exception->getAsString());
    }

    public function testHttpExceptionMessageIsNotShownEither(): void
    {
        $exception = $this->renderError('en', new HttpException(503, 'internal host db-1 unreachable'));

        self::assertSame(503, $exception->getStatusCode());
        self::assertStringContainsString('The problem is on our side', $exception->getAsString());
        self::assertStringNotContainsString('db-1', $exception->getAsString());
    }

    /**
     * Renders $error as the error listener would, for a visitor whose language is $lang
     * (the request listeners that set the locale don't run outside a request).
     */
    private function renderError(string $lang, \Throwable $error): FlattenException
    {
        self::bootKernel(['debug' => false]);
        $request = Request::create('/');
        $request->setLocale($lang);
        $request->setSession(new Session(new MockArraySessionStorage()));
        self::getContainer()->get(RequestStack::class)->push($request);
        self::getContainer()->get(LocaleAwareInterface::class)->setLocale($lang);

        return self::getContainer()->get('twig.error_renderer.html')->render($error);
    }

    private function loggedInAthlete(string $lang): KernelBrowser
    {
        $client = self::createClient(['debug' => false], ['HTTP_ACCEPT_LANGUAGE' => $lang]);
        $client->loginUser(self::createUser('athlete@error-page.test', [User::ROLE_ATHLETE]));

        return $client;
    }

    private function assertErrorPage(string $lang, string $title): void
    {
        self::assertSelectorExists(\sprintf('html[lang="%s"]', $lang));
        self::assertSelectorTextSame('[data-test="error-page"] h1', $title);
        self::assertSelectorExists('[data-test="error-page"] a[data-test="error-home"][href="/"]');
        self::assertSelectorTextNotContains('body', 'Oops');
    }
}

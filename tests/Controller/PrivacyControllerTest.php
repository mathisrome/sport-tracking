<?php

declare(strict_types=1);

namespace App\Tests\Controller;

use App\Entity\User;
use App\Tests\Support\CreatesFrenchClient;
use App\Tests\Support\CreatesUsers;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

final class PrivacyControllerTest extends WebTestCase
{
    use CreatesFrenchClient;
    use CreatesUsers;

    protected function tearDown(): void
    {
        unset($_ENV['PRIVACY_CONTROLLER'], $_ENV['PRIVACY_CONTACT']);
        parent::tearDown();
    }

    /** @return iterable<string, array{string}> */
    public static function languages(): iterable
    {
        yield 'fr' => ['fr'];
        yield 'en' => ['en'];
    }

    #[DataProvider('languages')]
    public function testAnyoneReadsWhoAnswersForTheirDataFromTheLoginPage(string $locale): void
    {
        $_ENV['PRIVACY_CONTROLLER'] = 'Jeanne Exemple';
        $_ENV['PRIVACY_CONTACT'] = 'privacy@example.test';
        $client = self::createFrenchClient();
        $client->request('GET', '/locale/'.$locale);

        $crawler = $client->request('GET', '/login');
        $client->click($crawler->filter('[data-test="privacy-link"]')->link());

        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('[data-test="privacy-controller"]', 'Jeanne Exemple');
        self::assertSelectorExists('[data-test="privacy-controller"] a[href="mailto:privacy@example.test"]');
        self::assertSelectorTextNotContains('main', 'privacy.');
        self::assertSelectorExists('[data-test="privacy-back"][href="/login"]');
    }

    public function testAnInstallationWithoutThemSaysSo(): void
    {
        $client = self::createFrenchClient();
        $client->request('GET', '/privacy');

        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('[data-test="privacy-controller"]', "n'est pas renseigné");
    }

    public function testItLeadsBackToThePageItWasOpenedFrom(): void
    {
        $client = self::createFrenchClient();
        $token = str_repeat('a', 64);
        $client->request('GET', '/privacy?invitation='.$token);
        self::assertSelectorExists(\sprintf('[data-test="privacy-back"][href="/invitation/%s"]', $token));
        $client->request('GET', '/privacy?invitation=https://example.test');
        self::assertSelectorExists('[data-test="privacy-back"][href="/login"]');

        $client->loginUser(self::createUser('athlete@privacy.test', [User::ROLE_ATHLETE]));
        foreach (['/profile' => 'profile-privacy', '/health-data?from=profile' => 'health-data-privacy'] as $page => $link) {
            $crawler = $client->request('GET', $page);
            $client->click($crawler->filter(\sprintf('[data-test="%s"]', $link))->link());
            self::assertSelectorExists(\sprintf('[data-test="privacy-back"][href="%s"]', $page));
        }

        $client->loginUser(self::createUser('new@privacy.test', [User::ROLE_ATHLETE], healthDataConsent: null));
        $crawler = $client->request('GET', '/health-data');
        $client->click($crawler->filter('[data-test="health-data-privacy"]')->link());
        self::assertSelectorExists('[data-test="privacy-back"][href="/health-data"]');
    }
}

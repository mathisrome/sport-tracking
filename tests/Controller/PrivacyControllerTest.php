<?php

declare(strict_types=1);

namespace App\Tests\Controller;

use App\Tests\Support\CreatesFrenchClient;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

final class PrivacyControllerTest extends WebTestCase
{
    use CreatesFrenchClient;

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
    }

    public function testAnInstallationWithoutThemSaysSo(): void
    {
        $client = self::createFrenchClient();
        $client->request('GET', '/privacy');

        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('[data-test="privacy-controller"]', "n'est pas renseigné");
    }
}

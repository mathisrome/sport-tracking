<?php

declare(strict_types=1);

namespace App\Tests\Controller;

use App\DataFixtures\UserFixtures;
use App\Entity\User;
use App\Enum\Locale;
use App\Message\PasswordForgotten;
use App\MessageHandler\PasswordForgottenHandler;
use App\Repository\UserRepository;
use App\Service\AccountEraser;
use App\Tests\Support\CreatesFrenchClient;
use App\Tests\Support\CreatesUsers;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bridge\Twig\Mime\TemplatedEmail;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;
use Symfony\Component\Messenger\Transport\InMemory\InMemoryTransport;

/**
 * §6.1 · "Forgot your password", end to end: the link of the login page, the mail captured, its link followed, then
 * a login with the new password. And what must not work: a link used twice, expired, or for a deactivated account.
 */
final class ResetPasswordControllerTest extends WebTestCase
{
    use ClockSensitiveTrait;
    use CreatesFrenchClient;
    use CreatesUsers;

    private const string EMAIL = 'athlete@reset-password-controller.test';
    private const string NEW_PASSWORD = 'a-brand-new-password';

    private KernelBrowser $client;
    private User $user;

    protected function setUp(): void
    {
        // The stateless "submit" / "authenticate" CSRF tokens are validated against the Origin header.
        $this->client = self::createFrenchClient(['HTTP_ORIGIN' => 'http://localhost']);
        // One container for the whole test: its messages and its mails.
        $this->client->disableReboot();
        $this->user = self::createUser(self::EMAIL, [User::ROLE_ATHLETE], Locale::Fr);
    }

    public function testAForgottenPasswordIsChangedFromTheMailThenLogsIn(): void
    {
        $crawler = $this->client->request('GET', '/login');
        $this->client->click($crawler->selectLink('Mot de passe oublié ?')->link());
        self::assertResponseIsSuccessful();
        $this->client->submitForm('Envoyer le lien', ['password_forgotten[email]' => self::EMAIL]);
        self::assertResponseRedirects('/reset-password/check-email');
        $this->work();
        self::assertEmailCount(1);
        $mail = $this->mail();
        self::assertEmailAddressContains($mail, 'To', self::EMAIL);
        self::assertEmailSubjectContains($mail, 'Choisissez un nouveau mot de passe');
        self::assertEmailTextBodyContains($mail, 'pendant 60 minutes');
        $path = $this->path($mail);

        $this->client->followRedirect();
        self::assertSelectorTextContains('[data-test="reset-password-sent"]', 'Son lien fonctionne pendant 60 minutes.');
        self::assertSelectorTextContains('[data-test="reset-password-sent"]', 'envoyé 15 minutes après le précédent.');

        $this->client->request('GET', $path);
        self::assertResponseRedirects('/reset-password/new');
        $this->client->followRedirect();
        $this->submitNewPassword(self::NEW_PASSWORD);
        self::assertResponseRedirects('/login');
        $this->client->followRedirect();
        self::assertSelectorTextContains('[data-test="flash-success"]', 'Votre mot de passe a été changé.');
        self::assertInputValueSame('_username', self::EMAIL);

        $this->logIn(UserFixtures::PASSWORD);
        self::assertResponseRedirects('/login');
        $this->logIn(self::NEW_PASSWORD);
        self::assertResponseRedirects('/');

        // Once only.
        $this->client->request('GET', $path);
        $this->client->followRedirect();
        self::assertResponseStatusCodeSame(404);
        self::assertSelectorExists('[data-test="reset-password-invalid"]');
    }

    public function testAnUnknownEmailGetsTheSameAnswerAndNoMail(): void
    {
        $answers = [];
        foreach ([self::EMAIL => 1, 'nobody@reset-password-controller.test' => 0] as $email => $mails) {
            $this->client->request('GET', '/reset-password');
            $this->client->submitForm('Envoyer le lien', ['password_forgotten[email]' => $email]);
            self::assertResponseRedirects('/reset-password/check-email');
            $this->work();
            self::assertEmailCount($mails);
            $answers[] = $this->client->followRedirect()->filter('main')->html();
        }
        self::assertSame($answers[0], $answers[1]);
    }

    public function testThePagesNameTheirFieldsAndLetThePhoneFillThem(): void
    {
        $crawler = $this->client->request('GET', '/reset-password');
        self::assertSame('E-mail', trim($crawler->filter('label[for="password_forgotten_email"]')->text()));
        self::assertSelectorExists('#password_forgotten_email[type="email"][autocomplete="email"][maxlength="180"]');

        $this->client->request('GET', $this->sendLink());
        $crawler = $this->client->followRedirect();
        self::assertSame('Nouveau mot de passe', trim($crawler->filter('label[for="new_password_plainPassword_first"]')->text()));
        self::assertSame('Confirmer le nouveau mot de passe', trim($crawler->filter('label[for="new_password_plainPassword_second"]')->text()));
        self::assertSelectorCount(2, 'input[type="password"][autocomplete="new-password"]');
        self::assertSelectorTextContains('main', '8 caractères minimum.');
        self::assertSelectorTextContains('main', 'Pour le compte '.self::EMAIL.'.');
    }

    public function testAnInvalidEmailIsRefused(): void
    {
        $this->client->request('GET', '/reset-password');
        $this->client->submitForm('Envoyer le lien', ['password_forgotten[email]' => 'nobody']);

        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('main', "Cette adresse e-mail n'est pas valide");
    }

    public function testTheMailIsInTheLanguageOfTheProfile(): void
    {
        $this->user->setLocale(Locale::En);
        $this->flush();

        $this->sendLink();

        self::assertEmailSubjectContains($this->mail(), 'Choose a new password');
        self::assertEmailHtmlBodyContains($this->mail(), 'for 60 minutes');
    }

    public function testADeactivatedAccountGetsNoMailAndStaysClosed(): void
    {
        $path = $this->sendLink();
        $this->user->setActive(false);
        $this->flush();

        $this->sendLink();
        self::assertEmailCount(1);

        // The link sent before the deactivation doesn't open the account either.
        $this->client->request('GET', $path);
        $this->client->followRedirect();
        $this->submitNewPassword(self::NEW_PASSWORD);
        $this->logIn(self::NEW_PASSWORD);
        self::assertResponseRedirects('/login');
        $this->client->followRedirect();
        self::assertSelectorExists('#login-error');
    }

    public function testAnAccountGetsOneMailEveryFifteenMinutes(): void
    {
        $clock = self::mockTime();
        $this->sendLink();
        $clock->sleep(14 * 60);
        $this->sendLink();
        self::assertEmailCount(1);

        $clock->sleep(60);
        $this->sendLink();
        self::assertEmailCount(2);
    }

    public function testALinkWorksForAnHour(): void
    {
        $clock = self::mockTime();
        $this->client->request('GET', $this->sendLink());
        $clock->sleep(59 * 60);
        $this->client->request('GET', '/reset-password/new');
        self::assertResponseIsSuccessful();

        $clock->sleep(60);
        $this->client->submitForm('Changer le mot de passe', [
            'new_password[plainPassword][first]' => self::NEW_PASSWORD,
            'new_password[plainPassword][second]' => self::NEW_PASSWORD,
        ]);
        self::assertResponseStatusCodeSame(404);
        $this->logIn(UserFixtures::PASSWORD);
        self::assertResponseRedirects('/');
    }

    public function testARefusedPasswordLeavesTheLinkUsable(): void
    {
        $this->client->request('GET', $this->sendLink());
        $this->client->followRedirect();
        $this->client->submitForm('Changer le mot de passe', [
            'new_password[plainPassword][first]' => self::NEW_PASSWORD,
            'new_password[plainPassword][second]' => 'another-password',
        ]);
        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('main', 'Les deux mots de passe ne correspondent pas.');
        // What was typed is kept.
        self::assertInputValueSame('new_password[plainPassword][first]', self::NEW_PASSWORD);
        self::assertInputValueSame('new_password[plainPassword][second]', 'another-password');

        $this->submitNewPassword('short');
        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('main', 'Le mot de passe compte au moins 8 caractères.');

        $this->submitNewPassword(self::NEW_PASSWORD);
        self::assertResponseRedirects('/login');
    }

    public function testWhoeverTriedTooManyPasswordsSignsInRightAfterTheReset(): void
    {
        // Its own address: the attempts of the other tests, and of earlier runs, don't count.
        $this->client->setServerParameter('REMOTE_ADDR', long2ip(random_int(ip2long('10.0.0.1'), ip2long('10.255.255.254'))));
        for ($attempt = 1; $attempt <= 6; ++$attempt) {
            $this->logIn('wrong-password');
        }
        $this->client->followRedirect();
        self::assertSelectorTextContains('#login-error', 'Trop de tentatives');

        $this->client->request('GET', $this->sendLink());
        $this->client->followRedirect();
        $this->submitNewPassword(self::NEW_PASSWORD);

        $this->logIn(self::NEW_PASSWORD);
        self::assertResponseRedirects('/');
    }

    public function testChangingThePasswordClosesTheOpenSessions(): void
    {
        $this->client->loginUser($this->user);
        $this->client->request('GET', '/');
        self::assertResponseIsSuccessful();
        $session = $this->client->getCookieJar()->all();

        $this->client->getCookieJar()->clear();
        $this->client->request('GET', $this->sendLink());
        $this->client->followRedirect();
        $this->submitNewPassword(self::NEW_PASSWORD);

        $this->client->getCookieJar()->clear();
        foreach ($session as $cookie) {
            $this->client->getCookieJar()->set($cookie);
        }
        $this->client->request('GET', '/');
        self::assertResponseRedirects('/login');
    }

    public function testAnAccountIsDeletedWithItsLinks(): void
    {
        $path = $this->sendLink();
        self::getContainer()->get(AccountEraser::class)->erase($this->user);

        $this->client->request('GET', $path);
        $this->client->followRedirect();
        self::assertResponseStatusCodeSame(404);
        self::assertNull(self::getContainer()->get(UserRepository::class)->findOneBy(['email' => self::EMAIL]));
    }

    /** What the worker does with a request; returns the path of the last link mailed. */
    private function sendLink(): string
    {
        self::getContainer()->get(PasswordForgottenHandler::class)(new PasswordForgotten(self::EMAIL));

        return $this->path($this->mail());
    }

    /** What the worker does with the requests waiting. */
    private function work(): void
    {
        $transport = self::getContainer()->get('messenger.transport.async');
        self::assertInstanceOf(InMemoryTransport::class, $transport);
        self::assertCount(1, $transport->getSent());
        foreach ($transport->getSent() as $envelope) {
            $message = $envelope->getMessage();
            self::assertInstanceOf(PasswordForgotten::class, $message);
            self::getContainer()->get(PasswordForgottenHandler::class)($message);
        }
    }

    private function mail(): TemplatedEmail
    {
        $mails = self::getMailerMessages();
        $mail = end($mails);
        self::assertInstanceOf(TemplatedEmail::class, $mail);

        return $mail;
    }

    private function path(TemplatedEmail $mail): string
    {
        self::assertSame(1, preg_match('#http://[^/]+(/reset-password/[0-9a-zA-Z]{40})\s#', (string) $mail->getTextBody(), $matches));

        return $matches[1];
    }

    private function submitNewPassword(string $password): void
    {
        $this->client->submitForm('Changer le mot de passe', [
            'new_password[plainPassword][first]' => $password,
            'new_password[plainPassword][second]' => $password,
        ]);
    }

    private function logIn(string $password): void
    {
        $this->client->request('GET', '/login');
        $this->client->submitForm('Se connecter', ['_username' => self::EMAIL, '_password' => $password]);
    }

    private function flush(): void
    {
        self::getContainer()->get(EntityManagerInterface::class)->flush();
    }
}

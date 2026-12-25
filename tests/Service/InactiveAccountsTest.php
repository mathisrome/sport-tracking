<?php

declare(strict_types=1);

namespace App\Tests\Service;

use App\Entity\User;
use App\Enum\Locale;
use App\Service\ActivityRecorder;
use App\Service\InactiveAccounts;
use App\Service\UserAdministration;
use App\Tests\Support\CreatesCoachAthleteLinks;
use App\Tests\Support\CreatesUsers;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bridge\Twig\Mime\TemplatedEmail;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Mailer\Exception\TransportException;
use Symfony\Component\Mailer\Transport\TransportInterface;

/**
 * Deletion of the accounts unused for two years (GDPR): never without a mail 30 days before, never once used again.
 *
 * The shared test database holds the accounts of other tests, all used lately: "now" stays the real one and
 * only the accounts created here are aged.
 */
final class InactiveAccountsTest extends KernelTestCase
{
    use CreatesCoachAthleteLinks;
    use CreatesUsers;

    private const string EMAIL = 'athlete@inactive-accounts.test';
    private const string COACH = 'coach@inactive-accounts.test';

    private EntityManagerInterface $em;
    private \DateTimeImmutable $now;

    protected function setUp(): void
    {
        $this->em = self::getContainer()->get(EntityManagerInterface::class);
        $this->now = new \DateTimeImmutable('today 04:00');
        self::deleteUser(self::EMAIL);
        self::deleteUser(self::COACH);
    }

    protected function tearDown(): void
    {
        self::deleteUser(self::EMAIL);
        self::deleteUser(self::COACH);
        parent::tearDown();
    }

    public function testAnAccountIsWarnedOnceThenDeletedThirtyDaysLater(): void
    {
        $id = $this->inactiveUser('-2 years', locale: Locale::En)->getId();

        self::assertSame(0, $this->service()->delete($this->now), 'Never without a mail before.');
        self::assertSame(1, $this->service()->warn($this->now));
        self::assertSame(0, $this->service()->warn($this->now->modify('+1 day')), 'Warned once.');
        self::assertSame(0, $this->service()->delete($this->now->modify('+29 days')));
        self::assertNotNull($this->reload($id));

        self::assertEmailCount(1);
        $mail = self::getMailerMessage();
        self::assertInstanceOf(TemplatedEmail::class, $mail);
        self::assertEmailAddressContains($mail, 'To', self::EMAIL);
        self::assertEmailSubjectContains($mail, 'about to be deleted');
        $deletion = \IntlDateFormatter::create('en', \IntlDateFormatter::LONG, \IntlDateFormatter::NONE)->format($this->now->modify('+30 days'));
        self::assertEmailTextBodyContains($mail, 'before '.$deletion);
        self::assertEmailTextBodyContains($mail, '/login');
        self::assertEmailHtmlBodyContains($mail, 'before '.$deletion);

        self::assertSame(1, $this->service()->delete($this->now->modify('+30 days')));
        self::assertNull($this->reload($id));
    }

    public function testTheMailLeavesThirtyDaysBeforeTheTwoYears(): void
    {
        $id = $this->inactiveUser('-2 years +31 days')->getId();
        self::assertSame(0, $this->service()->warn($this->now));

        self::assertSame(1, $this->service()->warn($this->now->modify('+1 day')));
        self::assertSame(0, $this->service()->delete($this->now->modify('+30 days')));
        self::assertSame(1, $this->service()->delete($this->now->modify('+31 days')));
        self::assertNull($this->reload($id));
    }

    public function testUsingTheAppCancelsTheDeletion(): void
    {
        $user = $this->inactiveUser('-2 years', warnedAt: '-31 days');
        self::getContainer()->get(ActivityRecorder::class)->record($user, $this->now);

        self::assertSame(0, $this->service()->delete($this->now));
        $kept = $this->reload($user->getId());
        self::assertEquals($this->now, $kept?->getLastActiveAt());
        $this->assertInstanceOf(User::class, $kept);
        self::assertNull($kept->getInactivityWarnedAt(), 'The next time, a new mail is needed.');
    }

    public function testAMailThatDidNotLeaveDeletesNothing(): void
    {
        $id = $this->inactiveUser('-3 years')->getId();
        $transport = $this->createStub(TransportInterface::class);
        $transport->method('send')->willThrowException(new TransportException('Mail server down.'));
        self::getContainer()->set('mailer.transports', $transport);

        self::assertSame(0, $this->service()->warn($this->now));
        self::assertSame(0, $this->service()->delete($this->now->modify('+31 days')));
        self::assertNull($this->reload($id)?->getInactivityWarnedAt());
    }

    public function testAnAdminIsNeverConcerned(): void
    {
        $this->inactiveUser('-3 years', [User::ROLE_ADMIN], '-1 year');

        $this->assertNothingHappens();
    }

    public function testACoachIsKeptAsLongAsTheyHaveAnAthlete(): void
    {
        $athlete = self::createUser(self::EMAIL, [User::ROLE_ATHLETE]);
        $coach = $this->inactiveUser('-3 years', [User::ROLE_COACH], '-1 year', email: self::COACH);
        $link = self::createActiveLink($coach, $athlete);

        $this->assertNothingHappens();

        $link->end();
        $this->em->flush();
        self::assertSame(1, $this->service()->delete($this->now));
        self::assertNotNull($this->reload($athlete->getId()));
    }

    public function testADeactivatedAccountIsKeptAndWarnedAgainOnceReactivated(): void
    {
        $user = $this->inactiveUser('-3 years', warnedAt: '-1 year');
        $administration = self::getContainer()->get(UserAdministration::class);
        $administration->setActive($user, false);

        $this->assertNothingHappens();

        $administration->setActive($user, true);
        self::assertSame(0, $this->service()->delete($this->now), 'The mail sent before the deactivation no longer counts.');
        self::assertSame(1, $this->service()->warn($this->now));
    }

    private function assertNothingHappens(): void
    {
        self::assertSame(0, $this->service()->warn($this->now));
        self::assertSame(0, $this->service()->delete($this->now));
    }

    /**
     * @param list<string> $roles
     */
    private function inactiveUser(string $lastActiveAt, array $roles = [User::ROLE_ATHLETE], ?string $warnedAt = null, ?Locale $locale = null, string $email = self::EMAIL): User
    {
        $user = self::createUser($email, $roles, $locale)->recordActivity($this->now->modify($lastActiveAt));
        if (null !== $warnedAt) {
            $user->markInactivityWarned($this->now->modify($warnedAt));
        }
        $this->em->flush();

        return $user;
    }

    private function reload(?int $id): ?User
    {
        $this->em->clear();

        return $this->em->find(User::class, $id);
    }

    private function service(): InactiveAccounts
    {
        return self::getContainer()->get(InactiveAccounts::class);
    }
}

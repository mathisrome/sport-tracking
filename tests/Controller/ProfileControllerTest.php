<?php

declare(strict_types=1);

namespace App\Tests\Controller;

use App\DataFixtures\UserFixtures;
use App\Entity\User;
use App\Enum\Locale;
use App\Enum\NotificationChannel;
use App\Enum\NotificationEvent;
use App\Enum\WeightUnit;
use App\Tests\Support\CreatesUsers;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\DomCrawler\Crawler;
use Symfony\Component\DomCrawler\Field\ChoiceFormField;
use Symfony\Component\DomCrawler\Field\FileFormField;
use Symfony\Component\DomCrawler\Form;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;

/**
 * Profile (§6.1) through HTTP: details, photo, password, language, load unit, automatic rest and
 * notification channels, with errors shown on the field concerned.
 */
final class ProfileControllerTest extends WebTestCase
{
    use CreatesUsers;

    private const string EMAIL = 'profile@sport-tracking.test';
    private const string OTHER_EMAIL = 'profile-other@sport-tracking.test';
    private const string NEW_EMAIL = 'profile-renamed@sport-tracking.test';

    /** 1×1 transparent PNG. */
    private const string PNG = 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mNkYAAAAAYAAjCB0C8AAAAASUVORK5CYII=';

    private KernelBrowser $client;
    private User $user;

    protected function setUp(): void
    {
        // The stateless "submit" CSRF token is validated against the Origin header.
        $this->client = static::createClient(server: ['HTTP_ORIGIN' => 'http://localhost']);
        self::getContainer()->get(EntityManagerInterface::class)->createQuery('DELETE FROM '.User::class.' u WHERE u.email = :email')
            ->setParameter('email', self::NEW_EMAIL)
            ->execute();
        $this->user = self::createUser(self::EMAIL, [User::ROLE_COACH]);
    }

    public function testProfileRequiresAuthentication(): void
    {
        $this->client->request('GET', '/profile');

        self::assertResponseRedirects('/login');
    }

    public function testProfileIsReachableFromTheUserMenu(): void
    {
        $this->client->loginUser($this->user);
        $crawler = $this->client->request('GET', '/');

        $this->client->click($crawler->filter('[data-test="profile-link"]')->link());

        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('main h1', 'My profile');
        self::assertInputValueSame('profile[email]', self::EMAIL);
        // Defaults: push + mail for every event, no automatic rest.
        self::assertCheckboxChecked('profile[notifications][week_published][]', 'push');
        self::assertCheckboxChecked('profile[notifications][coach_comment][]', 'email');
        self::assertCheckboxNotChecked('profile[autoStartRest]');
    }

    public function testUserUpdatesDetailsAndPreferences(): void
    {
        $form = $this->profileForm();
        $form->setValues([
            'profile[firstName]' => 'Jeanne',
            'profile[lastName]' => 'Dupont',
            'profile[email]' => self::NEW_EMAIL,
            'profile[weightUnit]' => WeightUnit::Lb->value,
        ]);
        $autoStartRest = $form['profile[autoStartRest]'];
        self::assertInstanceOf(ChoiceFormField::class, $autoStartRest);
        $autoStartRest->tick();
        $this->channel($form, NotificationEvent::WeekPublished, NotificationChannel::Email)->untick();
        $this->channel($form, NotificationEvent::CoachComment, NotificationChannel::Push)->untick();
        $this->channel($form, NotificationEvent::CoachComment, NotificationChannel::Email)->untick();

        $this->client->submit($form);

        self::assertResponseRedirects('/profile', 303);
        $this->client->followRedirect();
        // Still logged in despite the new email, shown in the user menu.
        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('[data-test="flash-info"]', 'Your profile has been updated.');
        self::assertSelectorTextContains('[data-test="current-user"]', self::NEW_EMAIL);
        self::assertSelectorTextContains('[data-slot="sidebar-footer"]', 'Jeanne Dupont');
        self::assertCheckboxChecked('profile[autoStartRest]');

        $user = $this->reloadUser();
        self::assertSame('Jeanne', $user->getFirstName());
        self::assertSame('Dupont', $user->getLastName());
        self::assertSame(self::NEW_EMAIL, $user->getEmail());
        self::assertSame(WeightUnit::Lb, $user->getWeightUnit());
        self::assertTrue($user->isAutoStartRest());
        self::assertSame([NotificationChannel::Push], $user->getNotificationChannels(NotificationEvent::WeekPublished));
        self::assertSame([], $user->getNotificationChannels(NotificationEvent::CoachComment));
    }

    public function testChosenLanguageAppliesOnReload(): void
    {
        $this->client->setServerParameter('HTTP_ACCEPT_LANGUAGE', 'fr');
        $crawler = $this->profilePage();
        self::assertSelectorExists('html[lang="fr"]');
        // No profile language yet: the language in use is preselected.
        self::assertSelectorExists('select[name="profile[locale]"] option[value="fr"][selected]');

        $this->client->submit($crawler->selectButton('Enregistrer')->form(['profile[locale]' => Locale::En->value] + $this->names()));
        $this->client->followRedirect();

        self::assertSelectorExists('html[lang="en"]');
        self::assertSelectorTextContains('main h1', 'My profile');
        self::assertSelectorTextContains('[data-test="flash-info"]', 'Your profile has been updated.');
        self::assertSame(Locale::En, $this->reloadUser()->getLocale());

        // The choice outlives the request, despite the French browser; and back to French.
        $crawler = $this->client->request('GET', '/profile');
        self::assertSelectorExists('html[lang="en"]');
        $this->client->submit($crawler->selectButton('Save')->form(['profile[locale]' => Locale::Fr->value]));
        $this->client->followRedirect();
        self::assertSelectorExists('html[lang="fr"]');
        self::assertSelectorTextContains('main h1', 'Mon profil');
    }

    public function testInvalidEmailIsReportedOnItsField(): void
    {
        $this->submitProfile(['profile[email]' => 'not-an-email']);

        self::assertResponseStatusCodeSame(422);
        self::assertFieldError('profile_email', 'This value is not a valid email address.');
        self::assertSame(self::EMAIL, $this->reloadUser()->getEmail());

        // The logged-in user was left untouched: the next request is still theirs.
        $this->client->request('GET', '/profile');
        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('[data-test="current-user"]', self::EMAIL);
    }

    public function testRequiredNamesAndTakenEmailAreReported(): void
    {
        self::createUser(self::OTHER_EMAIL, [User::ROLE_ATHLETE]);

        $this->submitProfile(['profile[firstName]' => '', 'profile[email]' => self::OTHER_EMAIL]);

        self::assertResponseStatusCodeSame(422);
        self::assertFieldError('profile_firstName', 'This value should not be blank.');
        self::assertFieldError('profile_email', 'This email is already used by another account.');
    }

    public function testPasswordChangeNeedsTheCurrentPassword(): void
    {
        $this->submitProfile([
            'profile[newPassword][first]' => 'new-password',
            'profile[newPassword][second]' => 'new-password',
        ]);
        self::assertResponseStatusCodeSame(422);
        self::assertFieldError('profile_currentPassword', 'The current password is wrong.');

        $this->submitProfile([
            'profile[currentPassword]' => 'wrong-password',
            'profile[newPassword][first]' => 'new-password',
            'profile[newPassword][second]' => 'new-password',
        ]);
        self::assertResponseStatusCodeSame(422);
        self::assertFieldError('profile_currentPassword', 'The current password is wrong.');

        $this->submitProfile([
            'profile[currentPassword]' => UserFixtures::PASSWORD,
            'profile[newPassword][first]' => 'new-password',
            'profile[newPassword][second]' => 'other-password',
        ]);
        self::assertResponseStatusCodeSame(422);
        self::assertFieldError('profile_newPassword_first', 'The two passwords do not match.');

        $this->submitProfile([
            'profile[currentPassword]' => UserFixtures::PASSWORD,
            'profile[newPassword][first]' => 'short',
            'profile[newPassword][second]' => 'short',
        ]);
        self::assertResponseStatusCodeSame(422);
        self::assertFieldError('profile_newPassword_first', 'This value is too short.');

        $hasher = self::getContainer()->get(UserPasswordHasherInterface::class);
        self::assertTrue($hasher->isPasswordValid($this->reloadUser(), UserFixtures::PASSWORD));
    }

    public function testPasswordChangeKeepsTheUserLoggedIn(): void
    {
        $this->submitProfile([
            'profile[currentPassword]' => UserFixtures::PASSWORD,
            'profile[newPassword][first]' => 'new-password',
            'profile[newPassword][second]' => 'new-password',
        ]);

        self::assertResponseRedirects('/profile', 303);
        $this->client->followRedirect();
        self::assertResponseIsSuccessful();
        $hasher = self::getContainer()->get(UserPasswordHasherInterface::class);
        self::assertTrue($hasher->isPasswordValid($this->reloadUser(), 'new-password'));
    }

    public function testEmptyPasswordFieldsKeepThePassword(): void
    {
        $this->submitProfile();

        self::assertResponseRedirects('/profile', 303);
        $hasher = self::getContainer()->get(UserPasswordHasherInterface::class);
        self::assertTrue($hasher->isPasswordValid($this->reloadUser(), UserFixtures::PASSWORD));
    }

    public function testUserUploadsThenRemovesTheirPhoto(): void
    {
        $form = $this->profileForm();
        $avatar = $form['profile[avatar]'];
        self::assertInstanceOf(FileFormField::class, $avatar);
        $avatar->upload($this->file('avatar.png', base64_decode(self::PNG)));
        $this->client->submit($form);

        self::assertResponseRedirects('/profile', 303);
        $fileName = $this->reloadUser()->getAvatarPath();
        self::assertNotNull($fileName);
        self::assertStringEndsWith('.png', $fileName);
        $path = self::getContainer()->getParameter('app.avatar_directory').'/'.$fileName;
        self::assertFileExists($path);

        $this->client->followRedirect();
        self::assertSelectorExists(\sprintf('img[data-test="profile-avatar"][src="/uploads/avatars/%s"]', $fileName));
        self::assertSelectorExists(\sprintf('[data-slot="sidebar-footer"] img[src="/uploads/avatars/%s"]', $fileName));

        $this->submitProfile(['profile[removeAvatar]' => true]);

        self::assertResponseRedirects('/profile', 303);
        self::assertNull($this->reloadUser()->getAvatarPath());
        self::assertFileDoesNotExist($path);
    }

    public function testPhotoMustBeAnImage(): void
    {
        $form = $this->profileForm();
        $avatar = $form['profile[avatar]'];
        self::assertInstanceOf(FileFormField::class, $avatar);
        $avatar->upload($this->file('avatar.txt', 'not an image'));
        $this->client->submit($form);

        self::assertResponseStatusCodeSame(422);
        self::assertFieldError('profile_avatar', 'The photo must be a JPEG, PNG or WebP image.');
        self::assertNull($this->reloadUser()->getAvatarPath());
    }

    /**
     * @param array<string, mixed> $values
     */
    private function submitProfile(array $values = []): Crawler
    {
        return $this->client->submit($this->profileForm(), $values);
    }

    /**
     * Profile form of the logged-in user, with the names required to save it.
     */
    private function profileForm(): Form
    {
        return $this->profilePage()->selectButton('Save')->form($this->names());
    }

    private function profilePage(): Crawler
    {
        $this->client->loginUser($this->user);
        $crawler = $this->client->request('GET', '/profile');
        self::assertResponseIsSuccessful();

        return $crawler;
    }

    /**
     * @return array<string, string>
     */
    private function names(): array
    {
        return ['profile[firstName]' => 'Jeanne', 'profile[lastName]' => 'Dupont'];
    }

    private function channel(Form $form, NotificationEvent $event, NotificationChannel $channel): ChoiceFormField
    {
        $field = $form[\sprintf('profile[notifications][%s]', $event->value)][array_search($channel, NotificationChannel::cases(), true)];
        self::assertInstanceOf(ChoiceFormField::class, $field);

        return $field;
    }

    private static function assertFieldError(string $id, string $message): void
    {
        self::assertSelectorTextContains(\sprintf('[data-slot="field"][data-invalid="true"]:has(#%s)', $id), $message);
    }

    /**
     * Path of a file to upload: the browser sends its base name as the client file name.
     */
    private function file(string $name, string $contents): string
    {
        $directory = sys_get_temp_dir().'/'.bin2hex(random_bytes(8));
        mkdir($directory);
        file_put_contents($path = $directory.'/'.$name, $contents);

        return $path;
    }

    private function reloadUser(): User
    {
        $em = self::getContainer()->get(EntityManagerInterface::class);
        $em->clear();
        $user = $em->find(User::class, $this->user->getId());
        self::assertInstanceOf(User::class, $user);

        return $user;
    }
}

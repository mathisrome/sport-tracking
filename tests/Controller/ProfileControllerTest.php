<?php

declare(strict_types=1);

namespace App\Tests\Controller;

use App\DataFixtures\UserFixtures;
use App\Dto\ProfileData;
use App\Entity\Program;
use App\Entity\PushSubscription;
use App\Entity\User;
use App\Enum\Locale;
use App\Enum\NotificationChannel;
use App\Enum\NotificationEvent;
use App\Enum\WeightUnit;
use App\EventListener\PushDeviceListener;
use App\Repository\PushSubscriptionRepository;
use App\Service\PersonalDataExporter;
use App\Service\RpeRequirement;
use App\Tests\Support\CreatesCoachAthleteLinks;
use App\Tests\Support\CreatesUsers;
use App\Tests\Support\RegistersPushDevices;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\TestWith;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;
use Symfony\Contracts\Translation\TranslatorInterface;
use Symfony\UX\LiveComponent\Test\InteractsWithLiveComponents;
use Symfony\UX\LiveComponent\Test\TestLiveComponent;

/**
 * Profile (§6.1) through HTTP: details, photo, password, language, load unit, automatic rest and
 * notification channels, with errors shown on the field concerned. The form is the ProfileForm Live
 * Component: it is submitted through its own requests (/_components), the way the browser does.
 */
final class ProfileControllerTest extends WebTestCase
{
    use CreatesCoachAthleteLinks;
    use CreatesUsers;
    use InteractsWithLiveComponents;
    use RegistersPushDevices;

    private const string EMAIL = 'profile@sport-tracking.test';
    private const string OTHER_EMAIL = 'profile-other@sport-tracking.test';
    private const string NEW_EMAIL = 'profile-renamed@sport-tracking.test';

    /**
     * Values required to save, and the language the English page preselects (the test mounts the
     * component outside any request, where the default locale is French).
     */
    private const array REQUIRED = ['firstName' => 'Jeanne', 'lastName' => 'Dupont', 'locale' => 'en'];

    /** 1×1 transparent PNG. */
    private const string PNG = 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mNkYAAAAAYAAjCB0C8AAAAASUVORK5CYII=';

    private KernelBrowser $client;
    private User $user;

    protected function setUp(): void
    {
        // The stateless "submit" CSRF token is validated against the Origin header.
        $this->client = self::createClient(server: ['HTTP_ORIGIN' => 'http://localhost']);
        self::deleteUser(self::NEW_EMAIL);
        $this->user = self::createUser(self::EMAIL, [User::ROLE_COACH]);
    }

    /**
     * Under 768 px the tab bar replaces the sidebar and its user menu: the profile is where a phone signs out.
     */
    public function testTheProfileSignsOut(): void
    {
        $this->client->loginUser($this->user);
        $crawler = $this->client->request('GET', '/profile');

        $this->client->submit($crawler->filter('[data-test="profile-logout"]')->form());
        self::assertResponseRedirects();

        $this->client->request('GET', '/profile');
        self::assertResponseRedirects('/login');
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
        // Checkbox groups are one model each, set as the browser does: the list of checked values.
        $form->set('profile.notifications.week_published', [NotificationChannel::Push->value]);
        $form->set('profile.notifications.coach_comment', []);
        $form->submitForm(['profile' => [
            'email' => self::NEW_EMAIL,
            'weightUnit' => WeightUnit::Lb->value,
            'autoStartRest' => '1',
        ] + self::REQUIRED], 'save');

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

    public function testUserMakesTheRpeMandatoryForThemself(): void
    {
        $this->profilePage();
        self::assertCheckboxNotChecked('profile[rpeRequired]');
        self::assertSelectorExists('input[name="profile[rpeRequired]"]:not([required]):not([disabled])');
        self::assertSelectorTextSame('label[for="profile_rpeRequired"]', 'Make the RPE mandatory');

        $this->profileForm()->submitForm(['profile' => ['rpeRequired' => '1'] + self::REQUIRED], 'save');

        self::assertResponseRedirects('/profile', 303);
        self::assertTrue($this->reloadUser()->isRpeRequired());
    }

    /**
     * Ticked and locked, with the reason; the user's own choice isn't touched, even when the coach changes their mind
     * while the page is open.
     */
    public function testTheRpeRequiredByTheCoachIsLocked(): void
    {
        $coach = self::createUser('profile-coach@sport-tracking.test', [User::ROLE_COACH]);
        $link = self::createActiveLink($coach, $this->user)->setRpeRequired(true);
        self::getContainer()->get(EntityManagerInterface::class)->flush();

        $this->profilePage();
        self::assertSelectorExists('input[name="profile[rpeRequired]"][checked][disabled]');
        self::assertSelectorTextContains('#profile_rpeRequired_help', 'Your coach made the RPE mandatory');

        $this->profileForm()->submitForm(['profile' => ['rpeRequired' => '1'] + self::REQUIRED], 'save');
        self::assertResponseRedirects('/profile', 303);
        self::assertFalse($this->reloadUser()->isRpeRequired());

        $form = $this->profileForm();
        $form->render();
        $link = self::links()->find($link->getId());
        self::assertNotNull($link);
        self::getContainer()->get(RpeRequirement::class)->saveCoachChoice($link, false);
        $form->submitForm(['profile' => self::REQUIRED], 'save');
        self::assertFalse($this->reloadUser()->isRpeRequired(), "The coach's choice does not become the user's.");
    }

    public function testChosenLanguageAppliesOnReload(): void
    {
        $this->client->setServerParameter('HTTP_ACCEPT_LANGUAGE', 'fr');
        $this->profilePage();
        self::assertSelectorExists('html[lang="fr"]');
        // No profile language yet: the language in use is preselected.
        self::assertSelectorExists('select[name="profile[locale]"] option[value="fr"][selected]');

        $this->saveProfile(['locale' => Locale::En->value]);
        $this->client->followRedirect();

        self::assertSelectorExists('html[lang="en"]');
        self::assertSelectorTextContains('main h1', 'My profile');
        self::assertSelectorTextContains('[data-test="flash-info"]', 'Your profile has been updated.');
        self::assertSame(Locale::En, $this->reloadUser()->getLocale());

        // The choice outlives the request, despite the French browser; and back to French.
        $this->client->request('GET', '/profile');
        self::assertSelectorExists('html[lang="en"]');
        $this->saveProfile(['locale' => Locale::Fr->value]);
        $this->client->followRedirect();
        self::assertSelectorExists('html[lang="fr"]');
        self::assertSelectorTextContains('main h1', 'Mon profil');
    }

    public function testAFieldIsValidatedAsItChanges(): void
    {
        $form = $this->profileForm();

        // As the browser does on a field "change": the new value, and that field marked as validated.
        $form->submitForm(['profile' => ['email' => 'not-an-email', 'firstName' => ''], 'validatedFields' => ['profile.email', 'profile.firstName']]);

        self::assertResponseStatusCodeSame(422);
        $this->assertFieldError('profile_email', "This email address isn't valid");
        // Only the changed fields are reported, not the still-empty last name.
        $this->assertFieldError('profile_firstName', 'Enter the first name.');
        self::assertSelectorNotExists('[data-slot="field"][data-invalid="true"]:has(#profile_lastName)');
        self::assertSame(self::EMAIL, $this->reloadUser()->getEmail(), 'A re-render does not save.');

        $form->submitForm(['profile' => ['email' => self::NEW_EMAIL], 'validatedFields' => ['profile.email', 'profile.firstName']]);
        self::assertSelectorNotExists('[data-slot="field"][data-invalid="true"]:has(#profile_email)');
    }

    public function testInvalidEmailIsReportedOnItsField(): void
    {
        $this->saveProfile(['email' => 'not-an-email']);

        self::assertResponseStatusCodeSame(422);
        $this->assertFieldError('profile_email', "This email address isn't valid");
        self::assertSame(self::EMAIL, $this->reloadUser()->getEmail());

        // The logged-in user was left untouched: the next request is still theirs.
        $this->client->request('GET', '/profile');
        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('[data-test="current-user"]', self::EMAIL);
    }

    public function testRequiredNamesAndTakenEmailAreReported(): void
    {
        self::createUser(self::OTHER_EMAIL, [User::ROLE_ATHLETE]);

        $this->saveProfile(['firstName' => '', 'email' => self::OTHER_EMAIL]);

        self::assertResponseStatusCodeSame(422);
        $this->assertFieldError('profile_firstName', 'Enter the first name.');
        $this->assertFieldError('profile_email', 'This email is already used by another account.');
    }

    public function testPasswordChangeNeedsTheCurrentPassword(): void
    {
        $this->saveProfile(['newPassword' => ['first' => 'new-password', 'second' => 'new-password']]);
        self::assertResponseStatusCodeSame(422);
        $this->assertFieldError('profile_currentPassword', 'The current password is wrong.');

        $this->saveProfile([
            'currentPassword' => 'wrong-password',
            'newPassword' => ['first' => 'new-password', 'second' => 'new-password'],
        ]);
        self::assertResponseStatusCodeSame(422);
        $this->assertFieldError('profile_currentPassword', 'The current password is wrong.');

        $this->saveProfile([
            'currentPassword' => UserFixtures::PASSWORD,
            'newPassword' => ['first' => 'new-password', 'second' => 'other-password'],
        ]);
        self::assertResponseStatusCodeSame(422);
        $this->assertFieldError('profile_newPassword_first', 'The two passwords do not match.');

        $this->saveProfile([
            'currentPassword' => UserFixtures::PASSWORD,
            'newPassword' => ['first' => 'short', 'second' => 'short'],
        ]);
        self::assertResponseStatusCodeSame(422);
        $this->assertFieldError('profile_newPassword_first', 'The password has at least 8 characters.');

        $hasher = self::getContainer()->get(UserPasswordHasherInterface::class);
        self::assertTrue($hasher->isPasswordValid($this->reloadUser(), UserFixtures::PASSWORD));
    }

    public function testPasswordChangeKeepsTheUserLoggedIn(): void
    {
        $this->saveProfile([
            'currentPassword' => UserFixtures::PASSWORD,
            'newPassword' => ['first' => 'new-password', 'second' => 'new-password'],
        ]);

        self::assertResponseRedirects('/profile', 303);
        $this->client->followRedirect();
        self::assertResponseIsSuccessful();
        $hasher = self::getContainer()->get(UserPasswordHasherInterface::class);
        self::assertTrue($hasher->isPasswordValid($this->reloadUser(), 'new-password'));
    }

    /**
     * @param list<string> $roles
     */
    #[TestWith([[User::ROLE_ATHLETE], 1])]
    #[TestWith([[User::ROLE_COACH], 1])]
    #[TestWith([[User::ROLE_ADMIN], 0])]
    public function testTheSettingsOfTheDeviceAreForWhoHasRests(array $roles, int $count): void
    {
        $this->client->loginUser(self::createUser(self::EMAIL, $roles));
        $crawler = $this->client->request('GET', '/profile');

        self::assertCount($count, $crawler->filter('[data-test="push-switch"]'));
        self::assertCount($count, $crawler->filter('[data-test="sound-switch"]'));
        self::assertCount($count, $crawler->filter('#push-settings'), 'What assets/push_device.js needs.');
    }

    public function testAPasswordChangeStopsTheNotificationsOfTheOtherDevices(): void
    {
        $inUse = self::registerDevice($this->reloadUser(), 'profile-in-use');
        self::registerDevice($this->reloadUser(), 'profile-lost');
        $this->client->loginUser($this->reloadUser());
        $this->client->request('GET', '/profile');
        $session = $this->client->getRequest()->getSession();
        $session->set(PushDeviceListener::SESSION_KEY, $inUse->getId());
        $session->save();
        $endpoints = fn (): array => array_map(static fn (PushSubscription $device): string => $device->getEndpoint(), self::getContainer()->get(PushSubscriptionRepository::class)->findForUser($this->reloadUser()));

        $this->saveProfile();
        self::assertCount(2, $endpoints(), 'Another setting changes nothing.');

        $this->saveProfile([
            'currentPassword' => UserFixtures::PASSWORD,
            'newPassword' => ['first' => 'new-password', 'second' => 'new-password'],
        ]);

        self::assertSame([self::endpoint('profile-in-use')], $endpoints());
    }

    public function testTypedPasswordsSurviveAReRender(): void
    {
        $form = $this->profileForm();
        // As the browser does: each field "change" re-renders the component before "Save".
        $form->submitForm(['profile' => [
            'currentPassword' => UserFixtures::PASSWORD,
            'newPassword' => ['first' => 'new-password', 'second' => 'new-password'],
        ]]);
        $form->submitForm(['profile' => self::REQUIRED]);
        $form->call('save');

        self::assertResponseRedirects('/profile', 303);
        $hasher = self::getContainer()->get(UserPasswordHasherInterface::class);
        self::assertTrue($hasher->isPasswordValid($this->reloadUser(), 'new-password'));
    }

    public function testEmptyPasswordFieldsKeepThePassword(): void
    {
        $this->saveProfile();

        self::assertResponseRedirects('/profile', 303);
        $hasher = self::getContainer()->get(UserPasswordHasherInterface::class);
        self::assertTrue($hasher->isPasswordValid($this->reloadUser(), UserFixtures::PASSWORD));
    }

    public function testUserUploadsThenRemovesTheirPhoto(): void
    {
        $this->saveProfile(avatar: $this->file('avatar.png', base64_decode(self::PNG)));

        self::assertResponseRedirects('/profile', 303);
        $fileName = $this->reloadUser()->getAvatarPath();
        self::assertNotNull($fileName);
        self::assertStringEndsWith('.png', $fileName);
        $path = self::getContainer()->getParameter('app.avatar_directory').'/'.$fileName;
        self::assertFileExists($path);

        $this->client->followRedirect();
        self::assertSelectorExists(\sprintf('img[data-test="profile-avatar"][src="/uploads/avatars/%s"]', $fileName));
        self::assertSelectorExists(\sprintf('[data-slot="sidebar-footer"] img[src="/uploads/avatars/%s"]', $fileName));

        $this->saveProfile(['removeAvatar' => '1']);

        self::assertResponseRedirects('/profile', 303);
        self::assertNull($this->reloadUser()->getAvatarPath());
        self::assertFileDoesNotExist($path);
    }

    public function testThePhotoFieldIsAButtonThatLabelsItsInput(): void
    {
        $this->client->setServerParameter('HTTP_ACCEPT_LANGUAGE', 'fr');
        $this->profilePage();

        self::assertSelectorTextSame('[data-slot="file-input"] label[for="profile_avatar"]', 'Choisir une photo');
        self::assertSelectorExists('[data-slot="file-input"] input#profile_avatar[type="file"][name="profile[avatar]"][accept="image/jpeg,image/png,image/webp"][aria-describedby="profile_avatar_help profile_avatar_file_error"]');
        // Where file_input_controller.js writes the chosen file's name.
        self::assertSelectorExists('[data-controller="file-input"] #profile_avatar[data-file-input-target="input"][data-action="file-input#choose"]');
        self::assertSelectorTextSame('[data-file-input-target="selection"][hidden] [data-slot="file-input-name"]', '');
        self::assertSelectorExists('[data-file-input-target="selection"] button[type="button"][data-action="file-input#clear"][aria-label="Retirer le fichier choisi"]');
    }

    public function testPhotoMustBeAnImage(): void
    {
        $this->saveProfile(avatar: $this->file('avatar.txt', 'not an image'));

        self::assertResponseStatusCodeSame(422);
        $this->assertFieldError('profile_avatar', 'The photo must be a JPEG, PNG or WebP image.');
        self::assertNull($this->reloadUser()->getAvatarPath());
    }

    /**
     * Over the constraint's limit, then over PHP's own (upload_max_filesize), which never reaches it.
     */
    #[TestWith([2_000_001, 'fr', 'La photo dépasse 2 Mo : choisissez-en une plus légère.'])]
    #[TestWith([2_000_001, 'en', 'The photo is over 2 MB: choose a lighter one.'])]
    #[TestWith([null, 'fr', 'La photo dépasse 2 Mo : choisissez-en une plus légère.'])]
    #[TestWith([null, 'en', 'The photo is over 2 MB: choose a lighter one.'])]
    public function testAPhotoTooBigSaysSoInTheUsersWords(?int $size, string $locale, string $message): void
    {
        $this->client->setServerParameter('HTTP_ACCEPT_LANGUAGE', $locale);
        $photo = $this->file('photo.png', str_pad(base64_decode(self::PNG), $size ?? 1, "\0"));
        if (null === $size) {
            $photo = new UploadedFile($photo->getPathname(), 'photo.png', error: \UPLOAD_ERR_INI_SIZE, test: true);
        }
        $this->saveProfile(avatar: $photo);

        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextSame('[data-slot="field"]:has(#profile_avatar) [data-slot="field-error"]', $message);
        self::assertNull($this->reloadUser()->getAvatarPath());
    }

    #[TestWith(['fr', 'Mo'])]
    #[TestWith(['en', 'MB'])]
    public function testTheTextsGiveTheRealSizeLimit(string $locale, string $unit): void
    {
        $translator = self::getContainer()->get(TranslatorInterface::class);
        $limit = \sprintf('%d %s', ProfileData::AVATAR_MAX_SIZE / 1_000_000, $unit);

        self::assertStringContainsString($limit, (string) $translator->trans('profile.help.avatar', locale: $locale));
        self::assertStringContainsString($limit, (string) $translator->trans('profile.avatar.too_large', domain: 'validators', locale: $locale));
    }

    public function testTheComponentRequiresAuthentication(): void
    {
        $form = $this->profileForm();
        $form->refresh();
        // Logged out (session lost) while the page was open.
        $this->client->getCookieJar()->clear();

        $form->call('save');

        self::assertResponseRedirects('/login');
    }

    public function testUserDownloadsTheirData(): void
    {
        $program = new Program($this->user, $this->user, 'Export program', new \DateTimeImmutable('2026-12-01'));
        $program->addWeek()->addDay('Upper');
        $em = self::getContainer()->get(EntityManagerInterface::class);
        $em->persist($program);
        $em->flush();

        $this->profilePage();
        $this->client->click($this->client->getCrawler()->filter('[data-test="profile-export"]')->link());

        self::assertResponseIsSuccessful();
        self::assertResponseHeaderSame('Content-Type', 'application/json');
        self::assertStringStartsWith('attachment; filename=sport-tracking-', (string) $this->client->getResponse()->headers->get('Content-Disposition'));
        $json = (string) $this->client->getResponse()->getContent();
        $data = json_decode($json, true, flags: \JSON_THROW_ON_ERROR);
        self::assertSame(PersonalDataExporter::FORMAT_VERSION, $data['formatVersion']);
        self::assertSame(self::EMAIL, $data['profile']['email']);
        self::assertSame(['Export program'], array_column($data['programs'], 'name'));
        self::assertTrue($data['programs'][0]['writtenByMe']);
        self::assertSame('Upper', $data['programs'][0]['weeks'][0]['days'][0]['name']);
        self::assertSame([], $data['workoutSessions']);
        // No secret in the file.
        self::assertStringNotContainsString((string) $this->user->getPassword(), $json);
    }

    public function testUserDeletesTheirAccountAndCannotLogInAgain(): void
    {
        $this->profilePage();
        // The dialog says what goes and what stays before asking for the password.
        self::assertSelectorTextContains('[data-test="profile-delete-consequences"]', 'the programs you follow and all your sessions');
        self::assertSelectorTextContains('[data-test="profile-delete-consequences"]', 'your private exercises');
        self::assertSelectorTextContains('[data-test="profile-delete-consequences"]', 'Your athletes keep the programs you wrote for them');
        $form = $this->client->getCrawler()->filter('[data-test="profile-delete-confirm"]')->form(['password' => UserFixtures::PASSWORD]);
        $this->client->submit($form);

        self::assertResponseRedirects('/login', 303);
        $this->client->followRedirect();
        self::assertSelectorTextContains('[data-test="flash-destructive"]', 'Your account has been deleted.');
        $em = self::getContainer()->get(EntityManagerInterface::class);
        self::assertNull($em->getRepository(User::class)->findOneBy(['email' => self::EMAIL]));

        // Logged out: the profile is out of reach, and the old credentials no longer open a session.
        $this->client->request('GET', '/profile');
        self::assertResponseRedirects('/login');
        $this->client->request('GET', '/login');
        $this->client->submitForm('Sign in', ['_username' => self::EMAIL, '_password' => UserFixtures::PASSWORD]);
        self::assertResponseRedirects('/login');
        $this->client->followRedirect();
        self::assertSelectorExists('#login-error');
    }

    public function testAWrongPasswordKeepsTheAccount(): void
    {
        $this->profilePage();
        $form = $this->client->getCrawler()->filter('[data-test="profile-delete-confirm"]')->form(['password' => 'not-my-password']);
        $this->client->submit($form);

        self::assertResponseRedirects('/profile', 303);
        $this->client->followRedirect();
        self::assertSelectorTextContains('[data-test="flash-destructive"]', 'Wrong password. Your account has not been deleted.');
        self::assertSame(self::EMAIL, $this->reloadUser()->getEmail());
    }

    public function testDeletionNeedsTheCsrfToken(): void
    {
        $this->client->loginUser($this->user);
        $this->client->request('POST', '/profile/delete', ['password' => UserFixtures::PASSWORD]);

        // An invalid CSRF token is an authentication failure: the firewall sends back to the login.
        self::assertResponseRedirects('/login');
        self::assertSame(self::EMAIL, $this->reloadUser()->getEmail());
    }

    public function testDeletionIsPostOnly(): void
    {
        $this->client->loginUser($this->user);
        $this->client->request('GET', '/profile/delete');

        self::assertResponseStatusCodeSame(404); // NotFoundController catches a GET on a POST-only route.
        self::assertSame(self::EMAIL, $this->reloadUser()->getEmail());
    }

    /**
     * Fills the profile form of the logged-in user (with self::REQUIRED), then clicks "Save",
     * sending the chosen photo with the action as the browser does.
     *
     * @param array<string, mixed> $values ProfileType fields
     */
    private function saveProfile(array $values = [], ?UploadedFile $avatar = null): void
    {
        $form = $this->profileForm();
        $form->submitForm(['profile' => $values + self::REQUIRED]);
        $form->call('save', files: $avatar instanceof UploadedFile ? ['profile' => ['avatar' => $avatar]] : []);
    }

    /**
     * The ProfileForm Live Component of the logged-in user, requested through $this->client (its
     * locale and session). Errors are rendered as for a browser (422) instead of being thrown.
     */
    private function profileForm(): TestLiveComponent
    {
        $this->client->loginUser($this->user);
        $component = $this->createLiveComponent('ProfileForm', client: $this->client);
        $this->client->catchExceptions(true);

        return $component;
    }

    public function testAnAthleteIsNotToldAboutProgramsWrittenForAthletes(): void
    {
        $this->client->loginUser(self::createUser(self::OTHER_EMAIL, [User::ROLE_ATHLETE]));
        $this->client->request('GET', '/profile');

        self::assertSelectorTextContains('[data-test="profile-delete-consequences"]', 'the programs you follow and all your sessions');
        self::assertSelectorTextContains('[data-test="profile-delete-consequences"]', 'your link with your coach');
        self::assertSelectorTextNotContains('[data-test="profile-delete-consequences"]', 'Your athletes keep');
        self::assertSelectorTextNotContains('[data-test="profile-delete-consequences"]', 'private exercises');
    }

    private function profilePage(): void
    {
        $this->client->loginUser($this->user);
        $this->client->request('GET', '/profile');
        self::assertResponseIsSuccessful();
    }

    private function assertFieldError(string $id, string $message): void
    {
        self::assertSelectorTextContains(\sprintf('[data-slot="field"][data-invalid="true"]:has(#%s)', $id), $message);
    }

    /**
     * A file chosen in the browser, sent under its client name.
     */
    private function file(string $name, string $contents): UploadedFile
    {
        $directory = sys_get_temp_dir().'/'.bin2hex(random_bytes(8));
        mkdir($directory);
        file_put_contents($path = $directory.'/'.$name, $contents);

        return new UploadedFile($path, $name, test: true);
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

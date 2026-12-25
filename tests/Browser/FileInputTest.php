<?php

declare(strict_types=1);

namespace App\Tests\Browser;

use App\DataFixtures\BrowserWalkFixtures;
use App\Tests\Support\Browser\BrowserTestCase;
use App\Tests\Support\Browser\Locator;
use App\Tests\Support\Browser\Screen;

/**
 * The profile's photo field (FileInput.html.twig, file_input_controller.js): the chosen file's name beside the
 * button, and the file still there, and sent, after a refused save. Nothing is saved: every save here is refused
 * for its e-mail.
 */
final class FileInputTest extends BrowserTestCase
{
    private const string PNG = 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mNkYAAAAAYAAjCB0C8AAAAASUVORK5CYII=';
    /** Over PHP's post_max_size (8 MB). */
    private const int TOO_BIG = 9_000_000;

    protected function screen(): Screen
    {
        return Screen::phone();
    }

    protected function setUp(): void
    {
        parent::setUp();
        $this->logIn(BrowserWalkFixtures::ATHLETE);
        $this->page->open('/profile');
    }

    public function testTheButtonOpensTheFilePickerAndALongFileNameStaysInsideThePage(): void
    {
        // The browser opens its picker on a click of the user's the page doesn't prevent; it isn't shown here.
        $this->page->devTools('Page.setInterceptFileChooserDialog', ['enabled' => true]);
        $this->photo()->evaluate(<<<'JS'
            (input) => window.addEventListener('click', (event) => {
                window.pickerOpened = event.target === input && event.isTrusted && !event.defaultPrevented;
            })
            JS);
        $button = $this->page->find('[data-slot="field"]')->having('#profile_avatar')->find('*')->withText('Choisir une photo')->last();
        $button->click(force: true); // The transparent input is over it.
        self::assertTrue($this->page->evaluate('() => window.pickerOpened'));

        $name = str_repeat('une-photo-au-nom-tres-long-', 4).'.png';
        $this->choosePhoto($name);

        $this->fileName()->assertText($name);
        $this->page->assertNoSideScroll();
    }

    public function testTheChosenPhotoSurvivesRefusedSavesAndIsSentWithEachSaveOnly(): void
    {
        $this->choosePhoto('moi.png');
        foreach (['pas-un-email', 'toujours-pas', 'encore-non'] as $email) {
            $this->refusedSave($email);
            $this->field('#profile_email')->assertAttribute('data-invalid', 'true');
            $this->fileName()->assertText('moi.png');
        }

        self::assertSame(['moi.png', 'moi.png', 'moi.png'], $this->sentPhotos('/save$'));
        $validations = $this->sentPhotos('ProfileForm$');
        self::assertNotEmpty($validations);
        self::assertSame([], array_filter($validations));
    }

    public function testARefusedPhotoIsDroppedAndTheNextSaveGoesWithoutIt(): void
    {
        $this->chooseText();
        $this->refusedSave('pas-un-email');

        $this->field('#profile_avatar')->assertContains('La photo doit être une image');
        $this->fileName()->assertText('');
        $this->refusedSave('toujours-pas');
        $this->field('#profile_avatar')->assertAttribute('data-invalid', 'false');
        self::assertSame(['notes.txt', null], $this->sentPhotos('/save$'));
    }

    public function testAPhotoOverTheSizeLimitIsRefusedUnderTheFieldAndNothingIsSentUntilItIsGivenUp(): void
    {
        $field = $this->field('#profile_avatar');
        $error = $field->find('[role="alert"]')->visible();
        $this->chooseTooBig();
        $error->assertText('La photo dépasse 2 Mo : choisissez-en une plus légère.');
        $field->assertAttribute('data-invalid', 'true');
        $this->photo()->assertAttribute('aria-invalid', 'true');
        self::assertStringContainsString('La photo dépasse 2 Mo', (string) $this->photo()->evaluate(
            "(input) => input.getAttribute('aria-describedby').split(' ').map((id) => document.getElementById(id)?.textContent).join(' ')",
        ));
        $this->fileName()->assertText('enorme.png');

        // Still there after a field's validation; a save doesn't leave, and leads back to it.
        $this->leaveEmail('pas-un-email');
        $error->assertText('La photo dépasse 2 Mo : choisissez-en une plus légère.');
        $this->save()->click();
        $this->photo()->assertFocused();
        $this->photo()->assertInViewport();
        $this->page->waitUntilIdle();
        self::assertSame([], $this->sentPhotos('/save$'));

        // Given up: the save goes without any photo, and its refusal leads to its own field.
        $this->giveUp()->click();
        $error->assertCount(0);
        $this->refusedSave('toujours-pas');
        $this->email()->assertFocused();

        // Replaced by a lighter one: sent.
        $this->chooseTooBig();
        $error->assertCount(1);
        $this->choosePhoto('moi.png');
        $error->assertCount(0);
        $this->photo()->assertAttribute('aria-invalid', 'false');
        $field->assertAttribute('data-invalid', 'false');
        $this->refusedSave('encore-non');
        self::assertSame([null, 'moi.png'], $this->sentPhotos('/save$'));
    }

    public function testTheChosenPhotoCanBeGivenUpEvenAfterARefusedSave(): void
    {
        $this->choosePhoto('moi.png');
        $this->refusedSave('pas-un-email');
        $this->giveUp()->assertTouchTargets();
        $this->giveUp()->click();

        $this->giveUp()->assertHidden();
        $this->photo()->assertFocused();
        $this->refusedSave('toujours-pas');
        self::assertSame(['moi.png', null], $this->sentPhotos('/save$'));
    }

    public function testAPhotoChosenWhileARefusedOneWasUploadingIsKept(): void
    {
        $this->leaveEmail('pas-un-email');
        $this->chooseText();
        $this->page->waitUntilIdle();
        $held = $this->page->hold('/_components/ProfileForm/save$');
        $refused = $this->page->waitForAnswer('/save$', function () use ($held): void {
            $this->save()->click();
            $this->page->waitForRequests('/save$', 1);
            $this->choosePhoto('moi.png');
            $this->page->release($held);
        });
        self::assertSame(422, $refused['status']);
        $this->page->waitUntilIdle();

        $this->fileName()->assertText('moi.png');
    }

    public function testASaveSentWhileAFieldIsBeingValidatedStillSendsThePhoto(): void
    {
        $this->choosePhoto('moi.png');
        $this->refusedSave('pas-un-email');
        $held = $this->page->hold('/_components/ProfileForm$');
        $this->email()->fill('toujours-pas');
        $this->email()->blur();
        $refused = $this->page->waitForAnswer('/save$', function () use ($held): void {
            $this->save()->click();
            $this->page->release($held);
        });
        self::assertSame(422, $refused['status']);

        self::assertSame(['moi.png', 'moi.png'], $this->sentPhotos('/save$'));
    }

    public function testAPhotoTheServerFailsOnIsDropped(): void
    {
        $this->choosePhoto('moi.png');
        $this->page->waitUntilIdle();
        $this->page->fail('/_components/ProfileForm/save$');
        $this->save()->click();

        $this->fileName()->assertText('');
    }

    public function testComingBackToThePageShowsNoNameWithoutItsPhoto(): void
    {
        $this->choosePhoto('moi.png');
        $this->fileName()->assertText('moi.png');
        $this->leaveAndComeBack();

        $this->fileName()->assertText('');
        self::assertSame(0, $this->photo()->evaluate('(input) => input.files.length'));
    }

    public function testComingBackToThePageShowsNoErrorLeftFromAPhotoTooBig(): void
    {
        $this->chooseTooBig();
        $this->photo()->assertAttribute('aria-invalid', 'true');
        $this->leaveAndComeBack();

        $this->photo()->assertAttribute('aria-invalid', 'false');
        $this->field('#profile_avatar')->assertAttribute('data-invalid', 'false');

        // And a refusal by the server still shows there: nothing of the old error was kept over its renders.
        $this->chooseText();
        $this->refusedSave('pas-un-email');
        $this->field('#profile_avatar')->assertAttribute('data-invalid', 'true');
        $this->fileName()->assertText('');
    }

    private function photo(): Locator
    {
        return $this->page->find('#profile_avatar');
    }

    private function email(): Locator
    {
        return $this->page->find('#profile_email');
    }

    private function field(string $input): Locator
    {
        return $this->page->find('[data-slot="field"]')->having($input);
    }

    private function fileName(): Locator
    {
        return $this->page->find('[data-slot="file-input-name"]');
    }

    private function save(): Locator
    {
        return $this->page->find('button')->named('Enregistrer');
    }

    private function giveUp(): Locator
    {
        return $this->page->find('button')->named('Retirer le fichier choisi');
    }

    private function choosePhoto(string $name): void
    {
        $this->photo()->chooseFile($name, 'image/png', base64_decode(self::PNG, true));
    }

    private function chooseText(): void
    {
        $this->photo()->chooseFile('notes.txt', 'text/plain', 'not an image');
    }

    private function chooseTooBig(): void
    {
        $this->photo()->chooseFile('enorme.png', 'image/png', size: self::TOO_BIG);
    }

    /** Leaves the e-mail field on $email, then saves: refused (422), at least for that e-mail. */
    private function refusedSave(string $email): void
    {
        $this->leaveEmail($email);
        $refused = $this->page->waitForAnswer('/_components/ProfileForm/save$', fn () => $this->save()->click());
        self::assertSame(422, $refused['status']);
        $this->page->waitUntilIdle();
    }

    private function leaveEmail(string $email): void
    {
        $this->page->waitForAnswer('/_components/ProfileForm$', function () use ($email): void {
            $this->email()->fill($email);
            $this->email()->blur();
        });
        $this->page->waitUntilIdle();
    }

    private function leaveAndComeBack(): void
    {
        $this->page->find('a')->named('Programmes')->last()->click();
        $this->page->waitForUrl('#^/programs#');
        $this->page->waitUntilIdle();
        $this->page->back();
        $this->page->waitForUrl('#^/profile$#');
        $this->page->waitUntilIdle();
    }

    /** @return list<?string> the photo's name in each request of the form */
    private function sentPhotos(string $pattern): array
    {
        return array_map(
            static fn (array $request): ?string => 1 === preg_match('/^profile\[avatar\]=file:(.*)$/m', $request['body'], $match) ? $match[1] : null,
            $this->page->requests('/_components/ProfileForm.*(?<='.$pattern.')'),
        );
    }
}

<?php

declare(strict_types=1);

namespace App\Tests\Browser;

use App\DataFixtures\BrowserWalkFixtures;
use App\Tests\Support\Browser\BrowserTestCase;
use App\Tests\Support\Browser\Screen;

/**
 * Behaviour of the Apple HIG pass (docs/ux-guidelines.md):
 * - the header's title shows only once the page's <h1> has scrolled under it (page_title_controller.js);
 * - a refused Live form puts the focus on its first invalid field (focus_invalid_controller.js);
 * - a form sheet (FormSheet) asks before losing something typed, closes on the page behind it, at its address, and
 *   gives the focus back;
 * - on a phone, the tab bar leads to each section, and the first Tab stop skips to the content.
 */
final class HigBehaviourTest extends BrowserTestCase
{
    protected function screen(): Screen
    {
        return Screen::phone();
    }

    protected function setUp(): void
    {
        parent::setUp();
        $this->logIn(BrowserWalkFixtures::COACH);
    }

    public function testTheHeaderTitleShowsOnceThePageTitleHasScrolledAway(): void
    {
        $this->page->open('/exercises');
        $title = $this->page->find('[data-page-title-target="title"]');

        $title->assertAttribute('aria-hidden', 'true');
        $this->page->find('main h1')->evaluate('(h1) => window.scrollTo(0, h1.getBoundingClientRect().bottom + window.scrollY + 200)');
        $title->assertNoAttribute('aria-hidden', 'true');
        $title->assertInViewport();
    }

    public function testARefusedFormFocusesItsFirstInvalidField(): void
    {
        $this->page->open('/programs/new');
        $this->page->find('main form button[type="submit"]')->first()->click();

        $name = $this->page->find('#program_name');
        $name->assertAttribute('aria-invalid', 'true');
        $name->assertFocused();
        $this->page->find('main')->assertContains('Donnez un nom au programme.');
    }

    public function testTheTabBarOpensEachSectionAndMarksTheCurrentOne(): void
    {
        $this->page->open('/');
        $this->page->find('[data-test="tab-bar"]')->assertVisible();

        $athletes = $this->page->find('[data-test="tab-bar"] [data-test="tab-athletes"]');
        $athletes->click();
        $this->page->waitForUrl('#^/coaching/athletes$#');
        $athletes->assertAttribute('aria-current', 'page');
        $this->page->waitUntilIdle();

        $this->page->press('Tab');
        $skipLink = $this->page->find('[data-test="skip-link"]');
        $skipLink->assertFocused();
        $skipLink->assertInViewport();
    }

    public function testTheInviteSheetOpensOverTheListAndClosingItLeavesTheListAsItWas(): void
    {
        $this->page->open('/coaching/athletes?q=browser');
        $invite = $this->page->find('[data-test="athlete-invite"]');
        $invite->click();
        $this->page->waitForUrl('#^/coaching/athletes/invite\?q=browser$#');

        $sheet = $this->page->find('dialog')->having('[data-test="invitation-form"]');
        $sheet->assertVisible();
        // From the bottom of a phone, over its whole width.
        $this->page->waitUntil(static function () use ($sheet): bool {
            $box = $sheet->box();

            return [0.0, 375.0, 667.0] === array_map(round(...), [$box['x'], $box['width'], $box['y'] + $box['height']]);
        }, 'the sheet at the bottom of the screen');

        $this->page->find('[data-test="form-sheet-close"]')->click();
        $sheet->assertHidden();
        $this->page->waitForUrl('#^/coaching/athletes\?q=browser$#');
        $invite->assertFocused();

        // The copy of the page Turbo keeps for "Back" doesn't open the sheet again.
        $this->page->find('[data-test="tab-home"]')->click();
        $this->page->waitForUrl('#^/$#');
        $this->page->waitUntilIdle();
        $this->page->back();
        $this->page->find('main h1')->assertText('Mes athlètes');
        $sheet->assertHidden();
    }

    public function testClosingTheInviteSheetAsksBeforeLosingTheTypedEmailAndALateValidationKeepsTheListAddress(): void
    {
        $this->page->open('/coaching/athletes/invite');
        $sheet = $this->page->find('dialog')->having('[data-test="invitation-form"]');
        $email = $this->page->find('#invitation_email');
        $sheet->assertVisible();
        // The validation of the field left by the click answers after the sheet has closed.
        $late = $this->page->hold('/_components/InvitationForm');
        $email->fill('late@example.com');

        $this->page->press('Escape');
        $this->page->answer(false);
        $sheet->assertVisible();
        $email->assertValue('late@example.com');

        // A tap outside asks once, not once for `cancel` and once for `click`.
        $this->page->clickAt(180, 20);
        $this->page->answer(false);
        $this->page->pause(500);
        $this->page->assertNoQuestion();
        $sheet->assertVisible();

        $this->page->find('[data-test="form-sheet-close"]')->click();
        $this->page->answer(true);
        $sheet->assertCount(0);
        $this->page->waitForUrl('#^/coaching/athletes$#');
        $this->page->waitForRequests('/_components/InvitationForm', 1);
        $this->page->release($late);
        $this->page->waitUntilIdle();
        $this->page->pause(500);
        $this->page->waitForUrl('#^/coaching/athletes$#');
    }
}

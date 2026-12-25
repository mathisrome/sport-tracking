<?php

declare(strict_types=1);

namespace App\Tests\Browser;

use App\DataFixtures\BrowserWalkFixtures;
use App\Tests\Support\Browser\BrowserTestCase;
use App\Tests\Support\Browser\Screen;

/**
 * Menus and fields that must stay on the screen: a dropdown menu opened low on a phone's screen, in a page that goes
 * on below it, opens inside the screen (its popover is placed against the screen, not the page); the sidebar's user
 * menu opens on its right; the profile's two selects share their row at 768 px without overlapping; the day form's
 * "not saved" message goes under the form on a tablet instead of over its name field.
 */
final class MenusTest extends BrowserTestCase
{
    public function testARowMenuOpenedAtTheBottomOfThePhoneStaysOnTheScreen(): void
    {
        $this->useScreen(Screen::phone());
        $this->openProgramEditor();

        // A long page: room for the menu below its button in the page, none on the screen.
        $this->page->evaluate("() => { document.body.style.paddingBottom = '1000px'; }");
        $trigger = $this->page->find('[data-test="exercise-menu"]')->first();
        $trigger->evaluate('(button) => window.scrollBy(0, button.getBoundingClientRect().bottom - window.innerHeight + 96)');
        $box = $trigger->box();
        $this->page->tapAt($box['x'] + $box['width'] / 2, $box['y'] + $box['height'] / 2);

        $menu = $this->page->find('[data-slot="dropdown-menu-content"]:popover-open');
        $menu->assertVisible();
        $box = $menu->box();
        self::assertGreaterThanOrEqual(0, $box['y']);
        self::assertLessThanOrEqual(667, $box['y'] + $box['height']);
    }

    public function testTheNotSavedMessageOfTheDayFormDoesNotCoverTheDayNameOnATablet(): void
    {
        $this->useScreen(Screen::tablet());
        $this->openProgramEditor();

        $name = $this->page->find('[data-test="day-form"] input[type="text"]')->first();
        $name->fill('');
        $name->evaluate("(input) => input.dispatchEvent(new Event('change', { bubbles: true }))");
        $this->page->find('[data-test="day-unsaved"]')->assertVisible();

        $field = $name->box();
        $status = $this->page->find('[data-test="day-saved"]')->box();
        $overlaps = $status['x'] < $field['x'] + $field['width'] && $field['x'] < $status['x'] + $status['width']
            && $status['y'] < $field['y'] + $field['height'] && $field['y'] < $status['y'] + $status['height'];
        self::assertFalse($overlaps);
    }

    public function testTheLanguageAndLoadUnitSelectsOfTheProfileDoNotOverlapAt768Px(): void
    {
        $this->useScreen(Screen::desktop(768, 1024));
        $this->logIn(BrowserWalkFixtures::COACH);
        $this->page->open('/profile');

        $locale = $this->page->find('#profile_locale')->box();
        self::assertLessThan($this->page->find('#profile_weightUnit')->box()['x'], $locale['x'] + $locale['width']);
    }

    public function testTheUserMenuOpensOnTheRightOfItsTrigger(): void
    {
        $this->logIn(BrowserWalkFixtures::ADMIN);
        $trigger = $this->page->find('#dropdown-menu-nav-user-trigger');
        $trigger->click();
        $menu = $this->page->find('#dropdown-menu-nav-user-content');
        $menu->find('[data-test="profile-link"]')->assertVisible();
        // The open transition scales the menu from 95 %: measured once it is over.
        $this->page->pause(300);

        $button = $trigger->box();
        $box = $menu->box();
        self::assertGreaterThanOrEqual($button['x'] + $button['width'], $box['x']);
        self::assertLessThanOrEqual(1280, $box['x'] + $box['width']);
        self::assertLessThanOrEqual(800, $box['y'] + $box['height']);
    }

    private function openProgramEditor(): void
    {
        $this->logIn(BrowserWalkFixtures::COACH);
        $this->page->open('/programs');
        $this->page->find('a[href$="/edit"]')->first()->click();
        $this->page->waitForUrl('#^/programs/\d+/edit$#');
        $this->page->waitUntilIdle();
    }
}

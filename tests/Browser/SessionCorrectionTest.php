<?php

declare(strict_types=1);

namespace App\Tests\Browser;

use App\DataFixtures\BrowserWalkFixtures;
use App\Tests\Support\Browser\BrowserTestCase;
use App\Tests\Support\Browser\Screen;

/**
 * A6 · Correcting a completed session (#26): unlike a session being played, its page keeps the tab bar, whose links
 * also ask before losing a value typed but not validated. On browser.sportif's last completed session; it stores
 * nothing.
 */
final class SessionCorrectionTest extends BrowserTestCase
{
    protected function screen(): Screen
    {
        return Screen::phone();
    }

    public function testTheTabBarAsksBeforeLosingACorrectionNotValidated(): void
    {
        $this->logIn(BrowserWalkFixtures::ATHLETE);
        $this->openCorrection();

        $this->page->find('[data-test="set-edit"]')->nth(1)->click();
        $reps = $this->page->find('input[data-test="set-reps"]');
        $reps->fill('9');
        $session = $this->page->url();
        $home = $this->page->find('[data-test="tab-home"]');
        $home->click();
        $this->page->answer(false);
        self::assertSame($session, $this->page->url());
        $reps->assertValue('9');

        $home->click();
        $this->page->answer(true);
        $this->page->waitForUrl('#^/$#');
        $this->page->assertNoQuestion();
    }
}

<?php

declare(strict_types=1);

namespace App\Tests\Browser;

use App\DataFixtures\BrowserWalkFixtures;
use App\Tests\Support\Browser\BrowserTestCase;
use App\Tests\Support\Browser\Screen;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * One navigation at a time: under 768 px (a phone, an iPad mini in portrait) the tab bar only, with no way to open
 * the sidebar; from 768 px the sidebar only. And what the sidebar alone offered, signing out, is at the end of the
 * profile there.
 */
final class PhoneNavigationTest extends BrowserTestCase
{
    /** @return iterable<string, array{Screen, string}> */
    public static function phoneAccounts(): iterable
    {
        $accounts = [
            'admin' => BrowserWalkFixtures::ADMIN,
            'coach' => BrowserWalkFixtures::COACH,
            'athlete' => BrowserWalkFixtures::ATHLETE,
            'rest' => BrowserWalkFixtures::REST,
            'superset' => BrowserWalkFixtures::SUPERSET,
        ];
        foreach (self::phones() as $device => [$screen]) {
            foreach ($accounts as $name => $email) {
                yield "$device, $name" => [$screen, $email];
            }
        }
    }

    /** @return iterable<string, array{Screen}> */
    public static function phones(): iterable
    {
        yield 'iPhone' => [Screen::phone()];
        yield 'iPad mini in portrait' => [Screen::smallTablet()];
    }

    #[DataProvider('phoneAccounts')]
    public function testTheTabBarIsTheOnlyNavigationOfAPhone(Screen $screen, string $email): void
    {
        $this->useScreen($screen);
        $this->logIn($email);

        $this->page->find('[data-test="tab-bar"]')->assertVisible();
        $this->page->find('[data-slot="sidebar-trigger"]')->assertHidden();
        $this->page->press('Control+b');
        $this->page->find('[data-slot="sidebar-inner"]')->assertHidden();
        $this->page->find('dialog[open]')->assertCount(0);
    }

    #[DataProvider('phones')]
    public function testTheProfileSignsOut(Screen $screen): void
    {
        $this->useScreen($screen);
        $this->logIn(BrowserWalkFixtures::ATHLETE);
        $this->page->find('[data-test="tab-profile"]')->click();
        $this->page->waitForUrl('#^/profile$#');
        $this->page->find('[data-test="profile-logout"] button')->click();
        $this->page->waitForUrl('#^/login$#');
    }

    public function testAControlHalfBehindTheTabBarIsClickedWhereItIsNotScrolledAwayFromThePointer(): void
    {
        $this->useScreen(Screen::desktop(375, 667));
        $this->logIn(BrowserWalkFixtures::ATHLETE);
        $this->page->open('/profile');
        ['x' => $x, 'y' => $y, 'scroll' => $scroll] = $this->page->find('[data-test="profile-delete"]')->evaluate(<<<'JS'
            (button) => {
                const bar = document.querySelector('[data-test="tab-bar"]').getBoundingClientRect();
                window.scrollBy({ top: button.getBoundingClientRect().top - bar.top + 16, behavior: 'instant' });
                const { left, top } = button.getBoundingClientRect();

                return { x: left + 20, y: top + 6, scroll: window.scrollY };
            }
            JS);
        $this->page->moveMouse($x, $y);
        $this->page->mouseDown();
        self::assertSame($scroll, $this->page->evaluate('() => window.scrollY'));
        $this->page->mouseUp();

        $this->page->find('dialog[open]')->assertVisible();
    }

    public function testTheSidebarIsTheOnlyNavigationFrom768PxAndItsToggleWorks(): void
    {
        $this->useScreen(new Screen(768, 1024, touch: true));
        $this->logIn(BrowserWalkFixtures::COACH);
        $sidebar = $this->page->find('[data-slot="sidebar-container"]');

        $this->page->find('[data-test="tab-bar"]')->assertHidden();
        $sidebar->assertInViewport();
        $this->page->find('[data-slot="sidebar-trigger"]')->click();
        $sidebar->assertOutOfViewport();

        $this->page->open('/profile');
        $this->page->find('[data-test="profile-logout"]')->assertHidden();
    }
}

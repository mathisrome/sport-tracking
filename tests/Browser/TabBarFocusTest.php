<?php

declare(strict_types=1);

namespace App\Tests\Browser;

use App\DataFixtures\BrowserWalkFixtures;
use App\Tests\Support\Browser\BrowserTestCase;
use App\Tests\Support\Browser\Screen;
use PHPUnit\Framework\Attributes\TestWith;

/**
 * The bar at the bottom of a phone never covers what the keyboard is on: scroll-padding-bottom (app.css), and
 * tab_bar_controller.js for Safari, which brings the caret of a field into view but not the whole field. In WebKit,
 * where both are needed. Which field falls behind the bar depends on where the scroll stops: several heights of
 * iPhone.
 */
final class TabBarFocusTest extends BrowserTestCase
{
    protected static function usesWebKit(): bool
    {
        return true;
    }

    #[TestWith([667])]
    #[TestWith([740])]
    #[TestWith([812])]
    #[TestWith([874])]
    public function testTheKeyboardFocusNeverGoesBehindTheTabBar(int $height): void
    {
        $this->useScreen(Screen::phone(height: $height));
        $this->logIn(BrowserWalkFixtures::ATHLETE);
        $this->page->open('/profile');

        $focused = $this->tabThrough('main', '[data-test="tab-bar"]', 80, until: '[data-test="profile-logout"]');
        self::assertTrue(end($focused)['last'] ?? false, 'The keyboard reaches the end of the profile.');
        self::assertSame([], $this->covered($focused));
    }

    /** As in Safari: the browser itself doesn't move the field out from behind the bar. */
    public function testTheControllerUncoversAFieldTheBrowserLeavesBehindTheTabBar(): void
    {
        $this->useScreen(Screen::phone(height: 667));
        $this->logIn(BrowserWalkFixtures::ATHLETE);
        $this->page->open('/profile');

        $field = $this->page->find('#profile_newPassword_first');
        $behindTheBar = "(field) => field.getBoundingClientRect().bottom > document.querySelector('[data-test=\"tab-bar\"]').getBoundingClientRect().top";
        $field->evaluate('(field) => window.scrollBy(0, field.getBoundingClientRect().bottom - window.innerHeight + 10)');
        self::assertTrue($field->evaluate($behindTheBar));
        $field->evaluate('(field) => field.focus({ preventScroll: true, focusVisible: true })');
        $this->page->waitUntil(static fn (): bool => !$field->evaluate($behindTheBar), 'the field above the tab bar');
    }

    /** Played full screen, or corrected once over: there, the session's bar sits above the tab bar. */
    #[TestWith([667, false])]
    #[TestWith([667, true])]
    #[TestWith([740, false])]
    #[TestWith([740, true])]
    #[TestWith([812, false])]
    #[TestWith([812, true])]
    #[TestWith([874, false])]
    #[TestWith([874, true])]
    public function testNorBehindTheBarOfASession(int $height, bool $corrected): void
    {
        $this->useScreen(Screen::phone(height: $height));
        if ($corrected) {
            $this->logIn(BrowserWalkFixtures::REST);
            $this->openCorrection();
        } else {
            $this->logIn(BrowserWalkFixtures::ATHLETE);
            $this->resumeSession();
        }

        $focused = $this->tabThrough('[data-test="workout-player"]', '[data-workout-nav]', 40);
        self::assertGreaterThan(8, \count($focused));
        self::assertSame([], $this->covered($focused));
    }

    /**
     * Presses Tab $times times, or until the element $until is reached, and gives what took the focus inside $area,
     * out of $bar.
     *
     * @return list<array{name: string, covered: bool, last: bool}>
     */
    private function tabThrough(string $area, string $bar, int $times, string $until = 'none'): array
    {
        $focused = [];
        for ($i = 0; $i < $times; ++$i) {
            $this->page->press('Tab');
            $element = $this->page->evaluate(<<<'JS'
                async (area, bar, until) => {
                    const element = document.activeElement;
                    if (!element?.closest(area) || element.closest(bar)) {
                        return null;
                    }
                    const covered = () => element.getBoundingClientRect().bottom > document.querySelector(bar).getBoundingClientRect().top;
                    // WebKit scrolls after the key was handled.
                    for (const end = performance.now() + 1000; covered() && performance.now() < end;) {
                        await new Promise((resolve) => setTimeout(resolve, 20));
                    }

                    return {
                        name: element.id || element.textContent.trim(),
                        covered: covered(),
                        last: null !== element.closest(until),
                    };
                }
                JS, $area, $bar, $until);
            if (null !== $element) {
                $focused[] = $element;
                if ($element['last']) {
                    break;
                }
            }
        }

        return $focused;
    }

    /**
     * @param list<array{name: string, covered: bool, last: bool}> $focused
     *
     * @return list<string>
     */
    private function covered(array $focused): array
    {
        return array_column(array_filter($focused, static fn (array $element): bool => $element['covered']), 'name');
    }
}

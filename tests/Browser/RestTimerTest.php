<?php

declare(strict_types=1);

namespace App\Tests\Browser;

use App\DataFixtures\BrowserWalkFixtures;
use App\Tests\Support\Browser\BrowserTestCase;
use App\Tests\Support\Browser\Locator;
use App\Tests\Support\Browser\Screen;

/**
 * A4 · The rest between two sets (#28): the set row and the rest bar are separate Live Components, the countdown is
 * drawn by the browser from the server's end, and is right again after the phone slept or the page was reloaded. On
 * browser.rest's session: one exercise, 3 sets, 90 s of rest. Each test leaves the session as it found it.
 */
final class RestTimerTest extends BrowserTestCase
{
    protected function screen(): Screen
    {
        return Screen::phone();
    }

    protected function setUp(): void
    {
        parent::setUp();
        $this->page->installClock();
        $this->logIn(BrowserWalkFixtures::REST);
        $this->page->open('/');
    }

    public function testASessionIsNotFetchedAheadWhenThePointerIsOverItsLink(): void
    {
        // The rest would count from that earlier time.
        $this->page->find('[data-test="workout-resume"]')->hover();
        $this->page->runClock(1000);
        $this->page->waitUntilIdle();
        self::assertSame([], $this->page->requests('^/sessions/'));
    }

    public function testTheRestIsStartedCountedDownExtendedAndSkipped(): void
    {
        $this->resumeSession();
        $bar = $this->bar();
        $start = $this->bar('rest-start');
        $extend = $this->bar('rest-extend');

        $bar->find('button')->assertCount(0);
        $this->validateFirstSet();
        $start->assertText('Lancer le repos : 1 min 30');
        // Inside the pinned bar: on screen without scrolling.
        $start->assertInViewport(whole: true);
        $this->assertKeyboardStaysAboveTheBar();

        $start->tap();
        $this->bar('rest-time')->assertVisible();
        $extend->assertFocused();
        $this->assertSecondsLeft(81, 90);
        $this->page->assertNoSideScroll();
        $bar->find('button')->visible()->assertTouchTargets();

        // The page frozen for 30 s, then back: the time left followed.
        $before = $this->secondsLeft();
        $this->page->sleepClock(30_000);
        $this->assertSecondsLeft($before - 39, $before - 30);

        // The page morphed from the server's (hot reload): what the browser had added is gone, not the time left.
        self::assertGreaterThan(50, $this->secondsLeft());
        $this->bar('rest-running')->evaluate(<<<'JS'
            (element) => {
                element.setAttribute('data-rest-countdown-now-value', String(Number(element.dataset.restCountdownEndsAtValue) - 50_000));
                element.removeAttribute('data-rest-countdown-anchor-value');
            }
            JS);
        $this->page->runClock(1000);
        // Read once: a countdown that missed the change would get there by itself a few seconds later.
        $left = $this->secondsLeft();
        self::assertGreaterThan(45, $left);
        self::assertLessThanOrEqual(50, $left);

        // Every tap counts.
        $extend->tap();
        $extend->tap();
        $this->page->waitUntil(fn (): bool => $this->secondsLeft() > $left + 15, '30 s more');
        $this->page->waitUntilIdle();

        // Reloaded, the server's time is back (the browser's clock was moved forward, not the server's).
        $this->page->reload();
        $this->assertSecondsLeft(91, 120);

        // The end: the bar says so, without a request.
        $extend->focus();
        $this->page->sleepClock(121_000);
        $this->bar('rest-label')->assertText('Repos terminé');
        $bar->find('button')->visible()->assertCount(0);
        $bar->find('[role="group"]')->assertFocused();

        $this->page->reload();
        $this->bar('rest-skip')->tap();
        $this->bar('rest-running')->assertCount(0);
        $this->bar('rest-announcement')->assertText('Repos passé');
        $bar->find('[role="group"]')->assertFocused();
        $this->row('edit')->tap();
        $this->row('remove')->tap();
        $this->row('reps')->assertValue('');
        $bar->find('button')->assertCount(0);
    }

    /** The bar is taller with the rest (app.css). */
    private function assertKeyboardStaysAboveTheBar(): void
    {
        $checked = 0;
        for ($i = 0; $i < 40; ++$i) {
            $this->page->press('Tab');
            $gap = $this->page->evaluate(<<<'JS'
                () => {
                    const element = document.activeElement;
                    if (!element.closest('[data-test="workout-player"]') || element.closest('[data-workout-nav]')) {
                        return null;
                    }

                    return document.querySelector('[data-workout-nav]').getBoundingClientRect().top - element.getBoundingClientRect().bottom;
                }
                JS);
            if (null !== $gap) {
                ++$checked;
                self::assertGreaterThanOrEqual(0, $gap);
            }
        }
        self::assertGreaterThan(8, $checked);
    }

    private function validateFirstSet(): void
    {
        $this->row('reps')->fill('10');
        $this->row('load')->fill('40');
        $this->row('rpe')->fill('8');
        $this->row('validate')->tap();
        $this->row('readonly')->assertVisible();
    }

    private function assertSecondsLeft(int $least, int $most): void
    {
        $this->page->waitUntil(fn (): bool => $this->secondsLeft() >= $least && $this->secondsLeft() <= $most, fn (): string => "between $least and $most seconds left, not {$this->secondsLeft()}");
    }

    /** @phpstan-impure */
    private function secondsLeft(): int
    {
        [$minutes, $seconds] = explode(':', $this->bar('rest-time')->texts()[0]);

        return (int) $minutes * 60 + (int) $seconds;
    }

    private function bar(?string $part = null): Locator
    {
        $bar = $this->page->find('[data-test="rest-bar"]');

        return null === $part ? $bar : $bar->find("[data-test=\"$part\"]");
    }

    private function row(string $part): Locator
    {
        return $this->page->find("[data-test=\"set-work-1\"] [data-test=\"set-$part\"]");
    }
}

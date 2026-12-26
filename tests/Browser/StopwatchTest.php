<?php

declare(strict_types=1);

namespace App\Tests\Browser;

use App\DataFixtures\BrowserWalkFixtures;
use App\Tests\Support\Browser\BrowserTestCase;
use App\Tests\Support\Browser\Locator;
use App\Tests\Support\Browser\Screen;

/**
 * The stopwatch of a timed set (#127, stopwatch_controller.js), on browser.timed's session: one set of 100 reps, done
 * in 4 min 40 last time. Each test leaves the session as it found it.
 */
final class StopwatchTest extends BrowserTestCase
{
    protected function screen(): Screen
    {
        return Screen::phone();
    }

    protected function setUp(): void
    {
        parent::setUp();
        $this->logIn(BrowserWalkFixtures::TIMED);
        $this->resumeSession();
    }

    public function testTheStopwatchSurvivesAReloadAndFillsTheTime(): void
    {
        $this->test('set-time-previous')->assertText('Dernière fois : 100 répétitions en 4 min 40');
        // Nothing to type before it is timed.
        $this->test('set-minutes')->assertHidden();
        $this->test('stopwatch-start')->tap();
        $this->test('stopwatch-type')->assertHidden();
        $this->test('stopwatch-stop')->assertFocused();
        $this->test('set-minutes')->assertHidden();
        // Another field left meanwhile re-renders the row: it still runs.
        $this->test('set-reps')->fill('100');
        $this->test('set-load')->fill('PDC');
        $this->page->waitUntilIdle();
        $this->test('stopwatch-stop')->assertVisible();
        $this->page->assertNoSideScroll();

        // Started 4 min 30 ago, then the app is opened again.
        $this->startedAgo(270);
        $this->page->reload();
        $this->test('stopwatch-stop')->assertVisible();
        self::assertMatchesRegularExpression('/^4:3\d$/', $this->test('stopwatch-readout')->texts()[0]);

        $this->test('stopwatch-stop')->tap();
        $this->test('stopwatch-start')->assertFocused();
        $this->test('set-minutes')->assertValue('4');
        self::assertMatchesRegularExpression('/^3\d$/', $this->value('set-seconds'));
        // Stopped but not validated: a reload keeps it too.
        $this->page->reload();
        $this->test('set-minutes')->assertValue('4');

        // Started again by mistake: "Cancel" gives the time back.
        $this->test('stopwatch-start')->tap();
        $this->test('stopwatch-cancel')->tap();
        $this->test('set-minutes')->assertValue('4');
        $this->page->reload();
        $this->test('set-minutes')->assertValue('4');

        // Corrected by hand, then validated.
        $this->test('set-seconds')->fill('35');
        $this->test('set-reps')->fill('100');
        $this->test('set-load')->fill('PDC');
        $this->test('set-validate')->tap();
        $this->test('set-time')->assertText('4 min 35');
        $this->test('set-time-beaten')->assertVisible();

        // Deleted: the row starts from nothing.
        $this->remove();
        $this->test('set-minutes')->assertHidden();
        $this->page->reload();
        $this->test('stopwatch-start')->assertVisible();
        $this->test('set-minutes')->assertValue('');
    }

    public function testTheTimeCanBeTypedWithoutTheStopwatch(): void
    {
        $this->test('stopwatch-type')->tap();
        $this->test('stopwatch-type')->assertHidden();
        $this->test('set-minutes')->assertFocused();
        // A time refused, then erased: the fields stay, and its error goes with them once the stopwatch runs.
        $this->test('set-seconds')->fill('75');
        $this->test('set-minutes')->tap();
        $this->test('set-time-errors')->assertVisible();
        $this->test('stopwatch-start')->tap();
        $this->test('set-time-errors')->assertHidden();
        $this->test('stopwatch-cancel')->tap();
        $this->test('set-seconds')->fill('');
        $this->test('set-minutes')->tap();
        $this->page->waitUntilIdle();
        $this->test('set-time-errors')->assertCount(0);
        $this->test('set-minutes')->assertFocused();
        $this->test('set-minutes')->fill('4');
        $this->test('set-seconds')->fill('20');
        $this->test('set-reps')->fill('100');
        $this->page->waitUntilIdle();
        $this->test('set-seconds')->assertVisible();
        $this->page->assertNoSideScroll();
        $this->test('set-load')->fill('PDC');
        $this->test('set-validate')->tap();
        $this->test('set-time')->assertText('4 min 20');
        $this->remove();
        $this->test('set-minutes')->assertHidden();
    }

    public function testTheTimeForgottenIsAddedAfterLeavingTheApp(): void
    {
        $this->test('set-reps')->fill('100');
        $this->test('set-load')->fill('PDC');
        $this->test('set-validate')->tap();
        $this->test('set-edit')->tap();
        $this->test('set-minutes')->assertVisible();
        // Back from the clock app, where the time was read.
        $this->page->evaluate('() => document.dispatchEvent(new Event("visibilitychange"))');
        $this->test('set-minutes')->assertVisible();
        $this->test('set-remove')->tap();
        $this->test('stopwatch-start')->assertVisible();
        $this->page->waitUntilIdle();
    }

    public function testADoubleTapDoesNotUndoTheFirst(): void
    {
        $this->press('stopwatch-start', 'stopwatch-stop');
        $this->test('stopwatch-stop')->assertVisible();

        $this->startedAgo(280);
        $this->page->reload();
        $this->test('stopwatch-stop')->assertVisible();
        $this->press('stopwatch-stop', 'stopwatch-start');
        $this->test('stopwatch-start')->assertVisible();
        $this->test('set-minutes')->assertValue('4');
    }

    public function testEndingTheSessionAsksAboutARunningStopwatch(): void
    {
        $this->test('stopwatch-start')->tap();
        $asked = $this->test('workout-finish')->evaluate('(button) => { const asked = []; window.confirm = (message) => { asked.push(message); return false; }; button.click(); return asked.length; }');

        self::assertSame(1, $asked);
        $this->test('workout-finish-dialog')->assertHidden();
        $this->test('stopwatch-stop')->assertVisible();
    }

    public function testValidatingWhileItRunsTakesTheTime(): void
    {
        $this->test('stopwatch-start')->tap();
        $this->startedAgo(300);
        $this->page->reload();
        $this->test('set-reps')->fill('100');
        $this->test('set-load')->fill('PDC');
        $this->test('set-validate')->tap();
        $this->test('set-time')->assertContains('5 min');
        $this->test('set-time-beaten')->assertCount(0);
        $this->remove();
    }

    private function remove(): void
    {
        $this->test('set-edit')->tap();
        $this->test('set-remove')->tap();
        $this->test('stopwatch-start')->assertVisible();
        $this->page->waitUntilIdle();
    }

    /** Two buttons pressed one right after the other, as a double tap does where the second replaces the first. */
    private function press(string $first, string $second): void
    {
        $this->page->evaluate('(names) => names.forEach((name) => document.querySelector(`[data-test="${name}"]`).click())', [$first, $second]);
    }

    private function startedAgo(int $seconds): void
    {
        $this->page->evaluate(<<<'JS'
            (seconds) => {
                const key = Object.keys(localStorage).find((key) => key.startsWith('stopwatch-'));
                localStorage.setItem(key, JSON.stringify({ startedAt: Date.now() - seconds * 1000 }));
            }
            JS, $seconds);
    }

    private function value(string $name): string
    {
        return (string) $this->test($name)->evaluate('(field) => field.value');
    }

    private function test(string $name): Locator
    {
        return $this->page->find("[data-test=\"$name\"]");
    }
}

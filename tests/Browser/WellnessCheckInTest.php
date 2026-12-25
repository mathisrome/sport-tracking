<?php

declare(strict_types=1);

namespace App\Tests\Browser;

use App\DataFixtures\BrowserWalkFixtures;
use App\Tests\Support\Browser\BrowserTestCase;
use App\Tests\Support\Browser\Locator;
use App\Tests\Support\Browser\Screen;

/**
 * A3 · The sliders of the check-in before a session (#35): a slider moved with the keyboard, the mouse or a finger says
 * its rating and is sent with the save, "not set" is not a rating, and a finger scrolling the page over a slider rates
 * nothing. On browser.sportif's session in progress. Nothing stays saved: each save is answered here with an error.
 */
final class WellnessCheckInTest extends BrowserTestCase
{
    public function testTheRatingsGivenAreSaidAndSentWithTheSave(): void
    {
        $this->openCheckIn();
        $mood = $this->thumb('mood');
        $mood->assertAttribute('aria-valuetext', 'Non renseigné');

        $mood->focus();
        $this->page->press('ArrowRight');
        $this->page->press('ArrowRight');
        $this->rating('mood')->assertText('2/5, mauvais');
        $mood->assertAttribute('aria-valuetext', '2/5, mauvais');

        $sleep = $this->slider('sleep');
        $sleep->click(['x' => $sleep->box()['width'] * 0.8, 'y' => 2]);
        $this->rating('sleep')->assertText('4/5, bon');

        $this->page->fail('/_components/WellnessCheckInForm/save$');
        $save = $this->page->waitForAnswer('/_components/WellnessCheckInForm/save$', fn () => $this->page->find('[data-test="wellness-save"]')->click());
        self::assertStringContainsString('"wellness_check_in.mood":"2"', $save['body']);
        self::assertStringContainsString('"wellness_check_in.sleep":"4"', $save['body']);
    }

    public function testBackReadsTheCheckInAgainNeverRatingsTheFormNoLongerHolds(): void
    {
        $this->openCheckIn();
        $this->thumb('mood')->focus();
        $this->page->press('End');
        $this->rating('mood')->assertText('5/5, très bon');
        $this->page->find('[data-test="wellness-skip"]')->click();
        $this->page->waitForUrl('#^/sessions/\d+$#');
        $this->page->waitUntilIdle();
        $this->page->back();
        $this->page->waitForUrl('#/check-in$#');
        $this->rating('mood')->assertText('Non renseigné');
    }

    public function testATapRatesScrollingOverASliderDoesNot(): void
    {
        $this->useScreen(Screen::phone());
        $this->openCheckIn();
        $slider = $this->slider('energy');
        $output = $this->rating('energy');
        $box = $slider->box();
        self::assertGreaterThanOrEqual(44, round($box['height']));
        $x = $box['x'] + $box['width'] * 0.6;
        $y = $box['y'] + $box['height'] / 2;

        // Real touches (not a page script's events), so that the browser takes the scroll over from the page.
        $touch = fn (string $type, array $points): mixed => $this->page->devTools('Input.dispatchTouchEvent', ['type' => $type, 'touchPoints' => $points]);
        $touch('touchStart', [['x' => $x, 'y' => $y]]);
        for ($i = 1; $i <= 10; ++$i) {
            $touch('touchMove', [['x' => $x, 'y' => $y - $i * 15]]);
        }
        $touch('touchEnd', []);
        $this->page->waitUntil(fn (): bool => $this->page->evaluate('() => window.scrollY > 0'), 'the page scrolled');
        $output->assertText('Non renseigné');

        // From the thumb's edge, drifting sideways before the browser takes the gesture: back where it was.
        $this->thumb('energy')->evaluate(<<<'JS'
            (thumb, clientX) => {
                thumb.dispatchEvent(new PointerEvent('pointerdown', { bubbles: true, pointerType: 'touch' }));
                window.dispatchEvent(new PointerEvent('pointermove', { clientX, pointerType: 'touch' }));
            }
            JS, $x);
        $output->assertText('3/5, moyen');
        $this->page->evaluate("() => window.dispatchEvent(new PointerEvent('pointercancel', { pointerType: 'touch' }))");
        $output->assertText('Non renseigné');

        $slider->tap(['x' => $box['width'] * 0.6, 'y' => 4]);
        $output->assertText('3/5, moyen');
    }

    private function openCheckIn(): void
    {
        $this->logIn(BrowserWalkFixtures::ATHLETE);
        $this->resumeSession();
        $this->page->open($this->page->path().'/check-in');
    }

    private function slider(string $rating): Locator
    {
        return $this->page->find("[data-test=\"rating-$rating\"] [data-slot=\"slider\"]");
    }

    private function thumb(string $rating): Locator
    {
        return $this->page->find("[data-test=\"rating-$rating\"] [role=\"slider\"]");
    }

    private function rating(string $rating): Locator
    {
        return $this->page->find("[data-test=\"rating-$rating\"] [data-rating-target=\"output\"]");
    }
}

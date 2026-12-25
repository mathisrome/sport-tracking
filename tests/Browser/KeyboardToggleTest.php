<?php

declare(strict_types=1);

namespace App\Tests\Browser;

use App\DataFixtures\BrowserWalkFixtures;
use App\Tests\Support\Browser\BrowserTestCase;
use App\Tests\Support\Browser\Locator;
use App\Tests\Support\Browser\Screen;

/**
 * A4 · The load field's keyboard button (keyboard_toggle_controller.js): the field switches between the numeric
 * keyboard and the full one (`inputmode`) and keeps the focus, through the temporary field that makes iOS Safari
 * draw the new keyboard, which is gone afterwards. Chromium shows no keyboard: the iOS Simulator is where the keyboard
 * itself was checked. On browser.sportif's session.
 */
final class KeyboardToggleTest extends BrowserTestCase
{
    protected function screen(): Screen
    {
        return Screen::phone();
    }

    protected function setUp(): void
    {
        parent::setUp();
        $this->logIn(BrowserWalkFixtures::ATHLETE);
        $this->resumeSession();
    }

    public function testTheLoadFieldSwitchesKeyboardsAndKeepsTheFocus(): void
    {
        $load = $this->load(0);
        $toggle = $this->toggle(0);
        // Every focus of the page, in order: iOS only redraws the keyboard on a focus coming from another field.
        $this->page->evaluate(<<<'JS'
            () => {
                window.focusLog = [];
                document.addEventListener('focusin', ({ target }) => window.focusLog.push([
                    'keyboardToggleProxy' in target.dataset ? 'proxy' : target.dataset.test,
                    target.inputMode,
                ]));
            }
            JS);
        $load->focus();
        $load->assertAttribute('inputmode', 'decimal');

        // Numeric to full, with the field already open; then back.
        foreach (['text', 'decimal'] as $mode) {
            $this->page->evaluate('() => { window.focusLog = []; }');
            $toggle->tap();
            $load->assertAttribute('inputmode', $mode);
            $load->assertFocused();
            $this->row(0)->find('[data-keyboard-toggle-proxy]')->assertCount(0);
            // The temporary field asking for the new keyboard had the focus first, then the load field.
            self::assertSame([['proxy', $mode], ['set-load', $mode]], $this->page->evaluate('() => window.focusLog'));
        }

        // Typed right after the tap, while the keyboard switches: nothing is lost, and the Live model gets it.
        $toggle->tap();
        $this->page->type('PDC');
        $this->page->waitUntil(fn (): bool => [] !== array_filter($this->page->requests('/_components/'), static fn (array $request): bool => str_contains($request['body'], 'PDC')), 'a request with the load typed');
        $load->assertFocused();
        $this->page->type('!');
        $load->assertValue('PDC!');
    }

    public function testAValueTypedBeforeTheSwitchKeepsTheNewKeyboardThroughTheRerender(): void
    {
        $load = $this->load(0);
        $load->focus();
        $this->page->type('8');
        $this->toggle(0)->tap();
        $this->page->waitUntilIdle();
        $this->page->pause(500);
        $load->assertAttribute('inputmode', 'text');
        $load->assertFocused();
    }

    public function testALabelTypedThenBackToNumbersKeepsTheNumericKeyboardThroughTheRerender(): void
    {
        $load = $this->load(1);
        $load->focus();
        $this->toggle(1)->tap();
        $load->assertFocused();
        $this->page->type('PDC');
        // Leaving the field sends "PDC": the server renders the text keyboard for a label.
        $this->page->waitForAnswer('/_components/', fn () => $this->toggle(1)->tap());
        $this->page->waitUntilIdle();
        $load->assertAttribute('inputmode', 'decimal');
        $load->assertFocused();
    }

    private function row(int $index): Locator
    {
        return $this->page->find('form')->having('[data-test="set-load"]')->nth($index);
    }

    private function load(int $index): Locator
    {
        return $this->row($index)->find('[data-test="set-load"]');
    }

    private function toggle(int $index): Locator
    {
        return $this->row($index)->find('[data-action~="keyboard-toggle#toggle"]');
    }
}

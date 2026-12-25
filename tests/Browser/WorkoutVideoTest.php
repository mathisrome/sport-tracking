<?php

declare(strict_types=1);

namespace App\Tests\Browser;

use App\DataFixtures\BrowserWalkFixtures;
use App\Tests\Support\Browser\BrowserTestCase;
use App\Tests\Support\Browser\Locator;
use App\Tests\Support\Browser\Screen;
use PHPUnit\Framework\Attributes\DataProviderExternal;

/**
 * A4 · The exercise drawer of a session (#24), opened from the card's menu (#23): the YouTube player is added only once
 * the drawer opens, survives a re-render of the card, and goes away when it closes. On browser.sportif's session,
 * whose exercise has a video and French instructions.
 */
final class WorkoutVideoTest extends BrowserTestCase
{
    public function testTheExerciseVideoLoadsOnlyInTheOpenDrawer(): void
    {
        $this->openSession();
        $players = $this->page->find('iframe');
        // In the card's menu (⋯), with "Last session".
        $open = $this->page->find('[data-test="exercise-video-open"]');
        $players->assertCount(0);

        $this->menu()->click();
        $open->assertText('Vidéo et consignes');
        $open->click();
        $drawer = $this->page->find('dialog[open][data-test="exercise-video-drawer"]');
        $drawer->find('iframe')->assertCount(1);
        self::assertMatchesRegularExpression('#^https://www\.youtube-nocookie\.com/embed/[\w-]{11}$#', $drawer->find('iframe')->evaluate('(player) => player.src'));
        $drawer->find('[data-test="exercise-instructions"]')->assertContains('Omoplates serrées');

        // A re-render of the card while the drawer is open (a note saved, a set logged elsewhere) keeps the player.
        $this->page->evaluate(<<<'JS'
            async () => {
                const { getComponent } = await import('@symfony/ux-live-component');
                const element = document.querySelector('[data-test="exercise-video-drawer"]').closest('[data-controller~="live"]');
                await (await getComponent(element)).render();
            }
            JS);
        $drawer->find('iframe')->assertCount(1);

        $close = $drawer->find('[data-test="exercise-video-close"]');
        $close->click();
        $players->assertCount(0);
        // The menu's item is hidden again: the focus goes back to the menu's button.
        $this->menu()->assertFocused();

        // Escape closes the drawer too (Drawer/Content, dialog#closeOnEscape), and gives the focus back the same way.
        $this->menu()->click();
        $open->click();
        $drawer->find('iframe')->assertCount(1);
        // One layer at a time: an Escape already handled inside (a menu, a select, a combobox) leaves the drawer open.
        $close->evaluate(<<<'JS'
            (button) => {
                button.addEventListener('keydown', (event) => event.preventDefault(), { once: true });
                button.focus();
            }
            JS);
        $this->page->press('Escape');
        $this->page->pause(300);
        $drawer->assertVisible();
        $this->page->press('Escape');
        $drawer->assertCount(0);
        $this->menu()->assertFocused();
    }

    public function testTheLastSessionOpensFromTheCardMenuEvenWithoutInvokerCommands(): void
    {
        // A browser without Invoker Commands (Safari before 26.2): no `commandForElement`, and the items' `command`
        // taken away below, so that only the dialog-invoker fallback can open the drawer.
        $this->page->addScript('delete HTMLButtonElement.prototype.commandForElement;');
        $this->openSession();
        $open = $this->page->find('[data-test="exercise-previous-open"]');
        $open->evaluate("(item) => item.removeAttribute('command')");

        $this->menu()->click();
        $open->click();
        $drawer = $this->page->find('dialog[open][data-test="exercise-previous-drawer"]');
        $drawer->assertVisible();
        $drawer->find('h1, h2, h3')->named('Dernière séance')->assertVisible();

        $drawer->find('[data-test="exercise-previous-close"]')->click();
        $this->page->find('dialog[open]')->assertCount(0);
        $this->menu()->assertFocused();
    }

    #[DataProviderExternal(PhoneNavigationTest::class, 'phones')]
    public function testATapBesideTheDrawerClosesIt(Screen $screen): void
    {
        $this->useScreen($screen);
        $this->openSession();

        $this->menu()->tap();
        $this->page->find('[data-test="exercise-previous-open"]')->tap();
        $this->page->find('dialog[open][data-test="exercise-previous-drawer"]')->assertInViewport(whole: true);

        $this->page->tapAt($screen->width / 2, 40);
        $this->page->find('dialog[open]')->assertCount(0);
    }

    private function openSession(): void
    {
        $this->logIn(BrowserWalkFixtures::ATHLETE);
        $this->resumeSession();
    }

    private function menu(): Locator
    {
        return $this->page->find('[data-test="exercise-menu"]');
    }
}

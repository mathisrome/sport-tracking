<?php

declare(strict_types=1);

namespace App\Tests\Browser;

use App\DataFixtures\BrowserWalkFixtures;
use App\Tests\Support\Browser\BrowserTestCase;
use App\Tests\Support\Browser\Locator;
use App\Tests\Support\Browser\PageChecks;
use App\Tests\Support\Browser\Screen;
use App\Tests\Support\Browser\ServiceWorker;

/**
 * A session played without a network (#42): the page kept by the browser, given by the service worker, takes over
 * with what was being typed, and its sets are stored once the network is back. On browser.superset's session: a
 * block of two exercises, then a block of one. Each test leaves the session as it found it.
 */
final class OfflineSetsTest extends BrowserTestCase
{
    private ServiceWorker $worker;

    protected function screen(): Screen
    {
        return Screen::phone();
    }

    protected function setUp(): void
    {
        parent::setUp();
        $this->logIn(BrowserWalkFixtures::SUPERSET);
        $this->resumeSession();
        $this->waitForCopy();
        $this->worker = new ServiceWorker($this->page);
    }

    public function testSetsAreEnteredWithoutANetworkThenStoredOnce(): void
    {
        $session = $this->page->path();
        $this->page->find('[data-test="exercise-note"]')->first()->fill('Prise neutre');
        $this->page->find('[data-test="set-reps"]')->first()->focus();
        $this->page->waitUntilIdle();
        $this->fill($this->page->find('[data-test="round-step-2-1"]'), '9', 'PDC');
        $first = $this->page->find('[data-test="round-step-1-1"]');
        $this->fill($first, '8', '12,5');
        $first->find('[data-test="set-load"]')->blur();
        $this->page->waitUntilIdle();

        // The network goes as the first set is validated: it isn't lost, nor is the one being typed.
        $this->worker->cutNetwork();
        $first->find('[data-test="set-validate"]')->click();
        $this->page->waitForUrl("#^$session/offline$#");
        $this->page->find('[data-test="offline-state"]')->assertVisible();
        $this->page->find('[data-test="offline-online"]')->assertHidden();

        // Opened again, whatever the page asked for.
        $checks = new PageChecks($this->page);
        $this->page->client->get($this->page->origin.'/');
        $this->page->waitForUrl("#^$session/offline$#");
        self::assertStringNotContainsString('Prise neutre', (string) $this->page->evaluate('() => document.documentElement.outerHTML'));

        self::assertSame([], $checks->layout());
        self::assertSame([], $checks->touch(phone: true));

        $block = $this->page->find('[data-test="offline-block-1"]');
        $typed = $block->find('form[data-type="work"][data-number="1"]');
        $typed->nth(1)->find('[data-test="set-reps"]')->assertValue('9');
        $typed->nth(1)->find('[data-test="set-load"]')->assertValue('PDC');
        $this->page->find('[data-test="offline-next"]')->click();

        // Refused in the browser, with the server's message.
        $second = $this->page->find('[data-test="offline-block-2"] form[data-type="work"][data-number="1"]');
        $second->find('[data-test="set-reps"]')->fill('10');
        $second->find('[data-test="set-validate"]')->click();
        $second->find('[data-offline-error="load-required"]')->assertVisible();
        $second->find('[data-test="set-load"]')->fill('-5');
        $second->find('[data-test="set-validate"]')->click();
        $second->find('[data-offline-error="load-invalid"]')->assertVisible();
        $second->find('[data-test="set-load"]')->fill('2 0');
        $second->find('[data-test="set-validate"]')->click();
        $second->find('[data-test="set-edit"]')->assertVisible();
        $this->page->find('[data-test="offline-waiting"]')->assertContains('2');

        // Corrected before it was sent: one set, with the last values.
        $second->find('[data-test="set-edit"]')->click();
        $second->find('[data-test="set-reps"]')->fill('11');
        $second->find('[data-test="set-validate"]')->click();
        $this->page->find('[data-test="offline-waiting"]')->assertContains('2');

        $this->worker->cutNetwork(false);
        $this->page->evaluate("() => { window.dispatchEvent(new Event('online')); }");
        $this->page->find('[data-test="offline-online"]')->assertVisible();
        $this->page->find('[data-test="offline-waiting"]')->assertHidden();

        // A row is still being typed: asked about before it is lost.
        $this->page->find('[data-test="offline-resume"]')->click();
        $this->page->answer(true);
        $this->page->waitForUrl("#^$session$#");

        // Back where the last set was done, both stored.
        $this->page->find('[data-test="workout-progress"]')->assertText('Bloc 2/2');
        $this->page->find('[data-test="set-readonly"] [data-test="set-reps"]')->first()->assertText('11');
        $this->removeFirstSet();
        $this->page->find('[data-test="workout-previous"]')->click();
        $this->page->find('[data-test="workout-progress"]')->assertText('Bloc 1/2');
        $this->page->find('[data-test="set-readonly"] [data-test="set-load"]')->first()->assertContains('12,5');
        $this->removeFirstSet();
        $this->page->find('[data-test="exercise-note"]')->first()->fill('');
        $this->page->find('[data-test="exercise-note"]')->first()->blur();
        $this->page->waitUntilIdle();
    }

    public function testANoteBeingTypedIsSentAndSigningOutErasesTheCopy(): void
    {
        $session = $this->page->path();
        $this->worker->cutNetwork();
        $note = $this->page->find('[data-test="exercise-note"]')->first();
        $note->fill('Coude sensible');
        $note->blur();
        $this->page->waitForUrl("#^$session/offline$#");

        // Nothing typed is left on it: back to the session by itself once the network is there.
        $this->worker->cutNetwork(false);
        $this->page->client->get($this->page->origin.$session.'/offline');
        $this->page->waitForUrl("#^$session$#");
        self::assertNull($this->page->evaluate("() => sessionStorage.getItem('offline-notes')"));
        $note->assertValue('Coude sensible');
        $note->fill('');
        $note->blur();
        $this->page->waitUntilIdle();
        $this->waitForCopy();

        $this->page->open('/profile');
        $this->page->find('form[action="/logout"] button')->last()->click();
        $this->page->waitForUrl('#^/login$#');
        $this->page->waitUntil(fn (): bool => false === $this->page->evaluate("() => caches.has('offline-session')"), 'the copy erased');
    }

    public function testASetTheServerRefusesIsShownUntilTheAthleteHasReadIt(): void
    {
        $this->page->evaluate(<<<'JS'
            () => localStorage.setItem(`offline-sets-${document.getElementById('offline-sets').dataset.user}`, JSON.stringify([{
                url: `${location.pathname}/sets`, name: 'set_0_work_1', label: 'Développé couché, Série 1', summary: 'Répétitions 8, Charge 80', at: Date.now(),
                set: { exercise: 0, type: 'work', number: 1, unit: 'kg', values: { reps: '8', load: '80', rpe: '' } },
            }]))
            JS);
        $this->page->reload();
        $refused = $this->page->find('[data-test="offline-refused"]');
        $refused->assertVisible();
        $refused->find('li')->assertText('Développé couché, Série 1, Répétitions 8, Charge 80');
        $this->page->screenshot('.browser/refused.png');
        $this->page->find('[data-test="offline-refused-dismiss"]')->click();
        $refused->assertHidden();
        $this->page->reload();
        $refused->assertHidden();
    }

    private function fill(Locator $row, string $reps, string $load): void
    {
        $row->find('[data-test="set-reps"]')->fill($reps);
        $row->find('[data-test="set-load"]')->fill($load);
    }

    private function removeFirstSet(): void
    {
        $this->page->find('[data-test="set-edit"]')->first()->click();
        $this->page->find('[data-test="set-remove"]')->click();
        $this->page->find('[data-test="set-readonly"]')->assertCount(0);
        $this->page->waitUntilIdle();
    }

    private function waitForCopy(): void
    {
        $this->page->waitUntil(fn (): bool => $this->page->evaluate(<<<'JS'
            async () => !!navigator.serviceWorker.controller && undefined !== (await caches.match(`${location.pathname}/offline`, { cacheName: 'offline-session' }))
            JS), 'the copy of the session');
    }
}

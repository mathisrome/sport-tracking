<?php

declare(strict_types=1);

namespace App\Tests\Browser;

use App\DataFixtures\BrowserWalkFixtures;
use App\Tests\Support\Browser\BrowserTestCase;
use App\Tests\Support\Browser\Locator;
use App\Tests\Support\Browser\Screen;
use App\Tests\Support\Browser\ServiceWorker;

/**
 * Notifications at the end of a rest (#30) and of a publication (#31), what a test without a browser can't see: the
 * question asked at the first session, the profile's setting, the service worker (public/sw.js) and the sound of a
 * rest that ends on screen. The push service itself is out of reach: subscribing is stubbed, and the pushes are
 * delivered by Chromium's developer tools. On browser.superset's session.
 */
final class PushNotificationsTest extends BrowserTestCase
{
    private const string ENDPOINT = 'https://fcm.googleapis.com/fcm/send/browser-check';
    private const string REGISTER = '/push-devices/register$';
    private const string FORGET = '/push-devices/forget$';

    protected function screen(): Screen
    {
        return Screen::phone();
    }

    protected function setUp(): void
    {
        parent::setUp();
        $this->stubPushService();
    }

    public function testTheAthleteIsAskedAtTheFirstSessionToldByANotificationThenTurnsThemOff(): void
    {
        $this->allowNotifications();
        $this->logIn(BrowserWalkFixtures::SUPERSET);
        $this->resumeSession();

        $prompt = $this->test('push-prompt');
        $prompt->assertContains('Être prévenu à la fin du repos ?');
        self::assertSame(204, $this->page->waitForAnswer(self::REGISTER, fn () => $this->test('push-enable')->tap())['status']);
        $prompt->find('[data-test="push-enabled"]')->assertVisible();
        $this->test('push-close')->assertFocused();
        $this->test('push-close')->tap();
        $prompt->assertHidden();
        $this->page->find('#main')->assertFocused();

        // What the notifications of an installed app rest on: the worker answers for the whole app.
        self::assertSame(["{$this->page->origin}/", "{$this->page->origin}/sw.js"], $this->page->evaluate(<<<'JS'
            async () => {
                const { scope, active } = await navigator.serviceWorker.ready;

                return [scope, active.scriptURL];
            }
            JS));

        // Answered: not asked again.
        $this->page->reload();
        $prompt->assertHidden();

        // Safari may forget its subscription at a reload, and give another address: the first one is forgotten.
        $this->renewAddress('-again');
        $this->page->reload();
        $this->page->waitForRequests('/push-devices/', 2);
        self::assertSame(
            [['/push-devices/forget', self::ENDPOINT], ['/push-devices/register', self::ENDPOINT.'-again']],
            array_map(static fn (array $request): array => [$request['path'], self::endpoint($request)], $this->page->requests('/push-devices/')),
        );

        // Again, on the profile and without a network: sent on the next page, and the switch says so.
        $this->renewAddress('-offline');
        $offline = $this->page->abort('/push-devices/');
        $this->page->open('/profile');
        $this->page->release($offline);
        $this->page->reload();
        $this->page->waitForRequests(self::REGISTER, 1);
        self::assertSame(self::ENDPOINT.'-offline', self::endpoint($this->page->requests(self::REGISTER)[0]));
        $this->renewAddress('-profile');
        $this->page->reload();
        $setting = $this->test('push-switch');
        $setting->assertChecked();

        // Turned off while the server still has the older address: both are forgotten.
        $this->page->evaluate("(endpoint) => localStorage.setItem('push-device-endpoint', endpoint)", self::ENDPOINT.'-older');
        $before = \count($this->page->requests(self::FORGET));
        $this->pressSwitch();
        $setting->assertChecked(false);
        $forgotten = array_map(self::endpoint(...), \array_slice($this->page->requests(self::FORGET), $before));
        self::assertEqualsCanonicalizing([self::ENDPOINT.'-older', self::ENDPOINT.'-profile'], $forgotten);
        $this->pressSwitch();
        $setting->assertChecked();
        $setting->assertEnabled();
        $this->resumeSession();
        $this->page->reload();

        // The worker shows what the server sends, unless the session is on screen.
        $path = $this->page->path();
        $worker = new ServiceWorker($this->page);
        $push = static fn (string $title) => $worker->push(['title' => $title, 'body' => 'A, Curl, série 2', 'path' => $path, 'tag' => 'rest-1']);

        // Loaded again and not touched since: the page may not play a sound yet, so the notification is shown.
        $push('Plus que 10 s');
        $this->assertShown($worker, 'Plus que 10 s', 'A, Curl, série 2', 'rest-1');
        $this->page->find('h1')->tap();
        $push('Plus que 10 s');
        $this->page->pause(1000);
        self::assertSame([], $worker->shown());

        // Reached by a link (Turbo): the worker knows the page has changed, there and back.
        $this->test('workout-pause')->tap();
        $this->test('workout-resume')->tap();
        $this->page->waitForUrl('#^/sessions/\d+$#');
        $this->page->waitUntilIdle();
        $push('Plus que 10 s');
        $this->page->pause(1000);
        self::assertSame([], $worker->shown());
        $this->test('workout-pause')->tap();
        $this->test('workout-resume')->assertVisible();
        $push('Plus que 10 s');
        $this->assertShown($worker, 'Plus que 10 s', 'A, Curl, série 2', 'rest-1');

        $this->page->open('/profile');
        $push('Plus que 10 s');
        $this->assertShown($worker, 'Plus que 10 s', 'A, Curl, série 2', 'rest-1');
        $push('Repos terminé, à vous');
        $this->assertShown($worker, 'Repos terminé, à vous', 'A, Curl, série 2', 'rest-1');

        // Off, and still off on the next page.
        $setting->assertChecked();
        self::assertSame(204, $this->page->waitForAnswer(self::FORGET, fn () => $this->pressSwitch())['status']);
        $setting->assertChecked(false);
        $setting->assertFocused();
        $this->page->reload();
        $setting->assertChecked(false);

        // On again: a new login registers the device by itself.
        $this->pressSwitch();
        $setting->assertChecked();
        $setting->assertEnabled();
        $this->page->find('[data-test="profile-logout"] button')->tap();
        $this->page->waitForUrl('#^/login$#');
        $this->logIn(BrowserWalkFixtures::SUPERSET);
        self::assertSame([204], array_column($this->page->requests(self::REGISTER), 'status'));

        $this->page->open('/profile');
        $this->pressSwitch();
        $setting->assertChecked(false);
    }

    public function testARefusalSaysWhatToDoAFailureCanBeTriedAgainAndLaterIsKept(): void
    {
        $this->page->addScript(<<<'JS'
            Object.defineProperty(Notification, 'permission', { get: () => localStorage.getItem('stub-permission') ?? 'default' });
            Notification.requestPermission = async () => localStorage.getItem('stub-permission') ?? 'default';
            JS);
        $this->logIn(BrowserWalkFixtures::SUPERSET);
        $this->resumeSession();
        $prompt = $this->test('push-prompt');
        $enable = $prompt->find('[data-test="push-enable"]');
        $error = $prompt->find('[role="alert"]');

        $this->page->evaluate("() => localStorage.setItem('stub-permission', 'granted')");
        $offline = $this->page->abort(self::REGISTER);
        $enable->tap();
        $error->assertVisible();
        $enable->assertEnabled();

        $this->page->evaluate("() => localStorage.setItem('stub-permission', 'denied')");
        $enable->tap();
        $prompt->find('[data-test="push-blocked"]')->assertVisible();
        $error->assertHidden();
        $this->page->open('/profile');
        $this->test('push-blocked')->assertVisible();
        $this->page->release($offline);

        $this->page->evaluate("() => { localStorage.removeItem('stub-permission'); localStorage.removeItem('push-device'); }");
        $this->resumeSession();
        $prompt->find('[data-test="push-later"]')->tap();
        $this->page->reload();
        $prompt->assertHidden();
    }

    public function testAPublicationIsShownThenLoadedAnewEvenWithTheProgramOnScreen(): void
    {
        $this->allowNotifications();
        $this->logIn(BrowserWalkFixtures::SUPERSET);
        // The sound is ready, as after a session: the program's page says nothing by itself for all that.
        $this->resumeSession();
        $this->page->find('h1')->tap();
        $this->test('workout-pause')->tap();
        $this->test('workout-resume')->assertVisible();
        $this->page->evaluate("() => { window.Turbo.visit('/programs'); }");
        $this->page->waitForUrl('#^/programs$#');
        $this->page->waitUntilIdle();
        $this->page->find('#main a[href^="/programs/"]:not([href*="/new"])')->first()->tap();
        $this->page->waitForUrl('#^/programs/\d+$#');
        $this->page->waitUntilIdle();

        // The address App\Service\PublicationNotifier gives.
        $path = $this->page->path().'?week=1';
        $this->page->evaluate("() => navigator.serviceWorker.register('/sw.js').then(() => navigator.serviceWorker.ready).then(() => true)");
        $worker = new ServiceWorker($this->page);
        $worker->push(['title' => 'Semaine 1 publiée', 'body' => 'Camille a publié la semaine 1.', 'path' => $path, 'tag' => 'program-1']);
        $this->assertShown($worker, 'Semaine 1 publiée', 'Camille a publié la semaine 1.', 'program-1');

        // What the service worker sends to the page once the notification is tapped, which no tool can do here.
        $this->page->evaluate("(visit) => navigator.serviceWorker.dispatchEvent(new MessageEvent('message', { data: { visit } }))", $path);
        $this->page->waitForUrl('#^'.preg_quote($path, '#').'$#');
        $this->test('program-weeks')->assertVisible();
    }

    public function testTheAppCanBeInstalledOnAHomeScreen(): void
    {
        $this->page->open('/login');
        $manifest = $this->page->evaluate(<<<'JS'
            async () => {
                const { href } = document.querySelector('link[rel="manifest"]');
                const manifest = await (await fetch(href)).json();
                const absolute = (url) => new URL(url, href).href;
                const icons = await Promise.all(manifest.icons.map(async ({ src, sizes }) => {
                    const image = new Image();
                    image.src = absolute(src);
                    await image.decode();

                    return [sizes, `${image.naturalWidth}x${image.naturalHeight}`];
                }));

                return { ...manifest, scope: absolute(manifest.scope), start_url: absolute(manifest.start_url), icons };
            }
            JS);

        // In a browser tab ("browser"), an iPhone refuses notifications.
        self::assertSame('standalone', $manifest['display']);
        self::assertNotEmpty($manifest['name']);
        self::assertSame("{$this->page->origin}/", $manifest['scope']);
        self::assertStringStartsWith("{$this->page->origin}/", $manifest['start_url']);
        self::assertContains(['192x192', '192x192'], $manifest['icons']);
        self::assertContains(['512x512', '512x512'], $manifest['icons']);
        // Chromium's own opinion.
        self::assertSame([], $this->page->devTools('Page.getAppManifest')['errors']);
    }

    public function testOnAnIphoneTheAppGoesOnTheHomeScreenFirst(): void
    {
        $this->useScreen(new Screen(375, 667, userAgent: 'Mozilla/5.0 (iPhone; CPU iPhone OS 18_5 like Mac OS X) AppleWebKit/605.1.15 (KHTML, like Gecko) Version/18.5 Mobile/15E148 Safari/604.1'));
        // Safari has no PushManager outside an installed app.
        $this->page->addScript('delete window.PushManager;');
        $this->logIn(BrowserWalkFixtures::SUPERSET);
        $this->resumeSession();

        $this->page->find('[data-test="push-prompt"] [data-test="push-install"]')->assertContains("Sur l'écran d'accueil");
        $this->test('push-enable')->assertHidden();
    }

    public function testARestThatEndsOnScreenIsHeardUnlessTheSoundIsOff(): void
    {
        $this->page->addScript(<<<'JS'
            window.beeps = 0;
            window.vibrations = [];
            const start = OscillatorNode.prototype.start;
            OscillatorNode.prototype.start = function (...args) {
                window.beeps++;

                return start.apply(this, args);
            };
            navigator.vibrate = (pattern) => window.vibrations.push(pattern);
            JS);
        $this->page->installClock();
        $this->logIn(BrowserWalkFixtures::SUPERSET);
        $this->resumeSession();
        $rest = $this->page->find('#test-rest');
        $heard = fn (): array => $this->page->evaluate('() => [window.beeps, window.vibrations.length]');

        $this->page->find('h1')->tap();
        $this->startRest(10_000);
        $this->page->runClock(79_000);
        self::assertSame([0, 0], $heard());
        $this->page->runClock(2000);
        self::assertSame([1, 1], $heard());
        $this->page->runClock(10_000);
        $rest->assertText('Fini');
        self::assertSame([4, 2], $heard());

        // A short rest: its end only.
        $this->startRest(0);
        $this->page->runClock(91_000);
        self::assertSame([7, 3], $heard());

        // Back too late: silent, the phone was notified.
        $this->startRest(10_000);
        $this->page->sleepClock(100_000);
        $rest->assertText('Fini');
        self::assertSame([7, 3], $heard());

        // Turned off in the profile, whatever the notifications.
        $this->page->open('/profile');
        $sound = $this->test('sound-switch');
        $sound->assertChecked();
        $this->test('profile-sound')->tap();
        $sound->assertChecked(false);
        $this->page->reload();
        $this->test('profile-sound')->assertVisible();
        $sound->assertChecked(false);
        $this->resumeSession();
        $this->page->find('h1')->tap();
        $this->startRest(10_000);
        $this->page->runClock(91_000);
        $rest->assertText('Fini');
        self::assertSame([0, 0], $heard());
    }

    /** The countdown of a rest of 90 s, as RestTimerBar draws it: this session's own rest belongs to other tests. */
    private function startRest(int $remindBefore): void
    {
        $this->page->evaluate(<<<'JS'
            (before) => {
                const now = Date.now();
                document.querySelector('#test-rest')?.remove();
                document.querySelector('[data-controller~="rest-cue"]').insertAdjacentHTML('beforeend', `
                    <div id="test-rest" data-controller="rest-countdown" data-rest-countdown-now-value="${now}" data-rest-countdown-ends-at-value="${now + 90000}"
                        data-rest-countdown-remind-before-value="${before}" data-rest-countdown-running-label-value="Repos" data-rest-countdown-over-label-value="Fini">
                        <span data-rest-countdown-target="label"></span>
                    </div>`);
            }
            JS, $remindBefore);
        $this->page->find('#test-rest')->assertText('Repos');
    }

    /** A push service that says yes: the browser's subscription is kept in the page's storage. */
    private function stubPushService(): void
    {
        $this->page->addScript('const stubEndpoint = '.json_encode(self::ENDPOINT, \JSON_THROW_ON_ERROR).';'.<<<'JS_WRAP'
        const stubSubscription = () => {
            const endpoint = stubEndpoint + (localStorage.getItem('stub-suffix') ?? '');
        
            return {
                endpoint,
                options: {},
                toJSON: () => ({
                    endpoint,
                    keys: { p256dh: 'BCVxsr7N_eNgVRqvHtD0zTZsEc6-VV-JvLexhqUzORcxaOzi6-AYWXvTBHm4bjyPjs7Vd8pZGH6SRpkNtoIAiw4', auth: 'BTBZMqHH6r4Tts7J_aSIgg' },
                }),
                unsubscribe: async () => {
                    localStorage.removeItem('stub-subscribed');
        
                    return true;
                },
            };
        };
        PushManager.prototype.getSubscription = async () => (localStorage.getItem('stub-subscribed') ? stubSubscription() : null);
        PushManager.prototype.subscribe = async (options) => {
            if (!options.userVisibleOnly || 87 !== options.applicationServerKey.length) {
                throw new Error('Not what a browser takes.');
            }
            localStorage.setItem('stub-subscribed', '1');
        
            return stubSubscription();
        };
        JS_WRAP);
    }

    private function allowNotifications(): void
    {
        $this->page->devTools('Browser.grantPermissions', ['origin' => $this->page->origin, 'permissions' => ['notifications']]);
    }

    /** The browser lost its subscription, and will give another address. */
    private function renewAddress(string $suffix): void
    {
        $this->page->evaluate(<<<'JS'
            (suffix) => {
                localStorage.removeItem('stub-subscribed');
                localStorage.setItem('stub-suffix', suffix);
            }
            JS, $suffix);
    }

    private function pressSwitch(): void
    {
        // Disabled until the change before it is stored, though it already shows it.
        $this->test('push-switch')->assertEnabled();
        $this->page->find('[data-test="profile-push"] label')->tap();
    }

    private function assertShown(ServiceWorker $worker, string $title, string $body, string $tag): void
    {
        $this->page->waitUntil(static fn (): bool => [] !== ($worker->shown() ?? []), "the notification \"$title\"");
        self::assertSame([[$title, $body, $tag]], $worker->shown());
    }

    /** @param array{body: string} $request */
    private static function endpoint(array $request): string
    {
        return json_decode($request['body'], true, flags: \JSON_THROW_ON_ERROR)['endpoint'];
    }

    private function test(string $name): Locator
    {
        return $this->page->find("[data-test=\"$name\"]");
    }
}

<?php

declare(strict_types=1);

namespace App\Tests\Support\Browser;

/**
 * The app's service worker (public/sw.js), reached by Chromium's developer tools: push() sends it a notification as
 * the push service would, cutNetwork() plays the gym without a network, shown() lists what it shows for a push, noted as it does (getNotifications(), called while
 * Chromium displays a notification, can miss it for good).
 */
final readonly class ServiceWorker
{
    /** Chromium numbers the registrations of a browser from 0, and WebDriver doesn't tell the number: all are tried. */
    private const int REGISTRATIONS = 20;

    private string $session;

    public function __construct(private Page $page)
    {
        $worker = $page->waitUntil(static fn (): ?array => array_find(
            $page->devTools('Target.getTargets')['targetInfos'],
            static fn (array $target): bool => 'service_worker' === $target['type'] && "$page->origin/sw.js" === $target['url'],
        ), 'a service worker at work');
        $this->session = $page->devTools('Target.attachToTarget', ['targetId' => $worker['targetId'], 'flatten' => false])['sessionId'];
        $this->run(<<<'JS'
            (() => {
                let shown = [];
                const show = self.registration.showNotification.bind(self.registration);
                self.registration.showNotification = async (title, options) => {
                    await show(title, options);
                    shown.push([title, options.body, options.tag]);
                };
                self.testChannel = new BroadcastChannel('browser-test');
                self.testChannel.onmessage = ({ data }) => {
                    if (data === 'empty') {
                        shown = [];
                    }
                    self.testChannel.postMessage({ shown });
                };
            })()
            JS);
        $page->waitUntil(fn (): bool => [] === $this->ask('empty'), 'a service worker that answers');
    }

    /** @param array{title: string, body: string, path: string, tag: string} $notification */
    public function push(array $notification): void
    {
        $this->ask('empty');
        foreach (range(0, self::REGISTRATIONS) as $registration) {
            $this->page->devTools('ServiceWorker.deliverPushMessage', [
                'origin' => $this->page->origin,
                'registrationId' => (string) $registration,
                'data' => json_encode($notification, \JSON_THROW_ON_ERROR),
            ]);
        }
    }

    /** Takes the network away from the page and from the worker, whose requests the page's tools don't see, or gives it back. */
    public function cutNetwork(bool $cut = true): void
    {
        $this->run($cut ? "self.fetch = () => Promise.reject(new TypeError('No network.'))" : 'delete self.fetch');
        // Its answer comes after the script above.
        $this->ask('shown');
        $this->page->devTools('Network.emulateNetworkConditions', ['offline' => $cut, 'latency' => 0, 'downloadThroughput' => -1, 'uploadThroughput' => -1]);
    }

    /** @return list<array{string, string, string}>|null title, body and tag of each; null when the worker says nothing */
    public function shown(): ?array
    {
        return $this->ask('shown');
    }

    /** The answer comes as an event, which WebDriver doesn't give: the worker talks to the page instead. */
    private function run(string $expression): void
    {
        $this->page->devTools('Target.sendMessageToTarget', ['sessionId' => $this->session, 'message' => json_encode([
            'id' => 1,
            'method' => 'Runtime.evaluate',
            'params' => ['expression' => $expression],
        ], \JSON_THROW_ON_ERROR)]);
    }

    /** @return list<array{string, string, string}>|null */
    private function ask(string $question): ?array
    {
        return $this->page->evaluate(<<<'JS'
            (question) => new Promise((resolve) => {
                const channel = new BroadcastChannel('browser-test');
                const answer = (shown) => {
                    channel.close();
                    resolve(shown);
                };
                channel.onmessage = ({ data }) => answer(data.shown);
                setTimeout(() => answer(null), 1000);
                channel.postMessage(question);
            })
            JS, $question);
    }
}

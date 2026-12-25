<?php

declare(strict_types=1);

namespace App\Tests\Support\Browser;

use App\DataFixtures\UserFixtures;
use Facebook\WebDriver\Chrome\ChromeDevToolsDriver;
use Facebook\WebDriver\Exception\JavascriptErrorException;
use Facebook\WebDriver\Exception\NoSuchAlertException;
use Facebook\WebDriver\Exception\StaleElementReferenceException;
use Facebook\WebDriver\Exception\TimeoutException;
use Facebook\WebDriver\Exception\UnknownErrorException;
use Facebook\WebDriver\Remote\DesiredCapabilities;
use Facebook\WebDriver\Remote\DriverCommand;
use Facebook\WebDriver\Remote\RemoteWebDriver;
use Facebook\WebDriver\WebDriverKeys;
use PHPUnit\Framework\Assert;
use Symfony\Component\Panther\Client;

/**
 * The page open in the browser of a test (BrowserTestCase), over Panther's client. Everything that waits does
 * it here: an action until its element can take it, a check until it holds, for TIMEOUT seconds.
 */
final class Page
{
    private const float TIMEOUT = 10.0;
    /** How long a page stays the same before it counts as at rest: longer than the Live Components' debounce (150 ms). */
    private const int QUIET_MS = 200;

    /**
     * Not the app's: FrankenPHP's hot reload (dev stack only), which would morph the page mid-test, Symfony's
     * debug toolbar, and YouTube's player, a third party whose own errors aren't the app's.
     */
    private const array BLOCKED = [
        '*://cdn.jsdelivr.net/npm/frankenphp-hot-reload*',
        '*://cdn.jsdelivr.net/npm/idiomorph*',
        '*/_wdt/*',
        '*://www.youtube.com/*',
        '*://www.youtube-nocookie.com/*',
    ];
    private const string BLOCKED_ERRORS = '#jsdelivr\.net/npm/(frankenphp-hot-reload|idiomorph)|/_(wdt|profiler)/|www\.youtube(-nocookie)?\.com/|ERR_ABORTED#';

    private const array KEYS = [
        'Tab' => WebDriverKeys::TAB,
        'Enter' => WebDriverKeys::ENTER,
        'Escape' => WebDriverKeys::ESCAPE,
        'Home' => WebDriverKeys::HOME,
        'End' => WebDriverKeys::END,
        'Space' => ' ',
        'Backspace' => WebDriverKeys::BACKSPACE,
        'Shift' => WebDriverKeys::SHIFT,
        'ArrowUp' => WebDriverKeys::ARROW_UP,
        'ArrowDown' => WebDriverKeys::ARROW_DOWN,
        'ArrowLeft' => WebDriverKeys::ARROW_LEFT,
        'ArrowRight' => WebDriverKeys::ARROW_RIGHT,
        'Delete' => WebDriverKeys::DELETE,
        'Control' => WebDriverKeys::CONTROL,
    ];

    /** @var list<string> scripts of the test, by the browser's identifier */
    private array $scripts = [];
    private int $rules = 0;

    public function __construct(
        public readonly Client $client,
        public readonly string $origin,
        public readonly bool $webkit = false,
    ) {
    }

    // The browser itself.

    /** Starts a browser (the `browsers` service) on the running stack: reset() gives it a screen. */
    public static function start(bool $webkit = false): self
    {
        $origin = $_SERVER['BROWSER_BASE_URL'] ?? 'http://php';
        $host = $_SERVER['BROWSER_HOST'] ?? 'browsers';
        $capabilities = new DesiredCapabilities($webkit ? [
            'browserName' => 'MiniBrowser',
            // Without its toolbar, which keeps the window wider than a phone.
            'webkitgtk:browserOptions' => ['args' => ['--automation', '--full-screen']],
        ] : [
            'browserName' => 'chrome',
            'goog:loggingPrefs' => ['browser' => 'ALL'],
            'goog:chromeOptions' => ['args' => [
                '--headless=new',
                '--no-sandbox',
                '--disable-dev-shm-usage',
                '--hide-scrollbars',
                '--lang=en-US',
                // Service workers and notifications want HTTPS: the stack's plain address counts as such here.
                "--unsafely-treat-insecure-origin-as-secure=$origin",
            ]],
        ]);
        $capabilities->setCapability('unhandledPromptBehavior', 'ignore');

        return new self(Client::createSeleniumClient($webkit ? "http://$host:4444" : "http://$host:9515", $capabilities, $origin), $origin, $webkit);
    }

    public function stop(): void
    {
        $this->client->quit();
    }

    /** A browser as good as new, on this screen: what the test before left is gone. */
    public function reset(Screen $screen): void
    {
        if ($this->webkit) {
            $this->client->get($this->origin.'/robots.txt');
            $this->client->executeScript('localStorage.clear(); sessionStorage.clear();');
            $this->client->manage()->deleteAllCookies();
            $this->resize($screen->width, $screen->height);

            return;
        }

        $this->client->get('about:blank');
        foreach ($this->scripts as $script) {
            $this->devTools('Page.removeScriptToEvaluateOnNewDocument', ['identifier' => $script]);
        }
        $this->scripts = [];
        $this->devTools('Network.enable');
        $this->devTools('Network.setBlockedURLs', ['urls' => self::BLOCKED]);
        $this->devTools('Network.clearBrowserCookies');
        // One that developer tools were attached to (ServiceWorker) outlives its registration.
        $this->devTools('ServiceWorker.enable');
        $this->devTools('ServiceWorker.stopAllWorkers');
        $this->devTools('Storage.clearDataForOrigin', ['origin' => $this->origin, 'storageTypes' => 'all']);
        $this->devTools('Browser.resetPermissions');
        $this->devTools('Emulation.setUserAgentOverride', ['userAgent' => $screen->userAgent ?? '', 'acceptLanguage' => 'en-US']);
        $this->emulateColorScheme('light');
        $this->useScreen($screen);
        $this->addScript((string) file_get_contents(__DIR__.'/page.js'));
        $this->consoleErrors();
    }

    /** Another screen, for the pages opened from now on. */
    public function useScreen(Screen $screen): void
    {
        $this->devTools('Emulation.setTouchEmulationEnabled', ['enabled' => $screen->touch, 'maxTouchPoints' => 1]);
        $this->resize($screen->width, $screen->height, $screen->mobile);
    }

    /** @param array<string, mixed> $parameters */
    public function devTools(string $command, array $parameters = []): mixed
    {
        return new ChromeDevToolsDriver($this->driver())->execute($command, $parameters);
    }

    public function resize(int $width, int $height, bool $mobile = false): void
    {
        if (!$this->webkit) {
            $this->devTools('Emulation.setDeviceMetricsOverride', [
                'width' => $width, 'height' => $height, 'deviceScaleFactor' => 1, 'mobile' => $mobile,
                'screenWidth' => $width, 'screenHeight' => $height,
            ]);

            return;
        }

        $this->driver()->executeCustomCommand('/session/:sessionId/window/rect', 'POST', ['width' => $width, 'height' => $height]);
        $this->waitUntil(fn (): bool => [$width, $height] === $this->client->executeScript('return [innerWidth, innerHeight];'), "a window of $width × $height px");
    }

    public function emulateColorScheme(string $scheme): void
    {
        $this->devTools('Emulation.setEmulatedMedia', ['features' => [['name' => 'prefers-color-scheme', 'value' => $scheme]]]);
    }

    /** Runs in each page opened from now on, before its own scripts. */
    public function addScript(string $script): void
    {
        $this->scripts[] = $this->devTools('Page.addScriptToEvaluateOnNewDocument', ['source' => $script])['identifier'];
    }

    public function clearCookies(): void
    {
        $this->client->manage()->deleteAllCookies();
    }

    /**
     * The errors of the console since the last call: a failed request (page or asset), an exception, a console.error().
     *
     * @return list<string>
     */
    public function consoleErrors(): array
    {
        $entries = $this->driver()->executeCustomCommand('/session/:sessionId/se/log', 'POST', ['type' => 'browser']);
        $errors = [];
        foreach ($entries as ['level' => $level, 'message' => $message]) {
            if ('SEVERE' === $level && 1 !== preg_match(self::BLOCKED_ERRORS, $message)) {
                $errors[] = $message;
            }
        }

        return $errors;
    }

    // Going somewhere.

    /** Opens a page, and waits until it is at rest. */
    public function open(string $path): void
    {
        if ($this->webkit) {
            $this->openInWebKit($path);
        } else {
            $this->client->get($this->origin.$path);
        }
        $this->waitUntilIdle();
    }

    /** Signs in with an account of the fixtures. */
    public function logIn(string $email, string $locale = 'fr'): void
    {
        $this->open("/locale/$locale");
        $this->submitLogin($email);
        $this->waitUntilIdle();
    }

    public function submitLogin(string $email): void
    {
        if ('/login' !== $this->path()) {
            $this->open('/login');
        }
        $this->evaluate(<<<'JS'
            (email, password) => {
                document.querySelector('#email').value = email;
                document.querySelector('#password').value = password;
            }
            JS, $email, UserFixtures::PASSWORD);
        // The language buttons of the login page are submit buttons too, in their own form.
        $this->find('form:not([data-test="locale-switcher"]) button[type="submit"]')->click();
        $this->waitForUrl('#^(?!/login)#');
    }

    public function reload(): void
    {
        $this->client->navigate()->refresh();
        $this->waitUntilIdle();
    }

    public function back(): void
    {
        $this->evaluate('() => history.back()');
    }

    public function url(): string
    {
        return $this->client->getCurrentURL();
    }

    public function path(): string
    {
        return (string) parse_url($this->url(), \PHP_URL_PATH);
    }

    /** Waits for an address, given as a regular expression on its path and query. */
    public function waitForUrl(string $pattern): void
    {
        $address = fn (): string => substr($this->url(), \strlen($this->origin));
        $this->waitUntil(fn (): bool => 1 === preg_match($pattern, $address()), fn (): string => "an address like $pattern, not {$address()}");
        Assert::assertMatchesRegularExpression($pattern, $address());
    }

    public function waitUntilIdle(): void
    {
        $last = null;
        $since = microtime(true);
        $this->waitUntil(function () use (&$last, &$since): bool {
            $activity = $this->evaluate('() => browserTest.activity()');
            if (null === $activity || $activity !== $last) {
                $last = $activity;
                $since = microtime(true);

                return false;
            }

            return microtime(true) - $since >= self::QUIET_MS / 1000;
        }, 'a page at rest', 30);
    }

    // Reading and waiting.

    /**
     * Runs a JavaScript function in the page; a promise is awaited.
     *
     * @phpstan-impure
     */
    public function evaluate(string $function, mixed ...$arguments): mixed
    {
        $script = "if (!window.browserTest) { return 'browser-test-missing'; } return ($function)(...arguments);";
        $result = $this->client->executeScript($script, $arguments);
        if ('browser-test-missing' !== $result) {
            return $result;
        }
        $this->client->executeScript((string) file_get_contents(__DIR__.'/page.js'));

        return $this->client->executeScript($script, $arguments);
    }

    public function find(string $selector): Locator
    {
        return new Locator($this, [['css', $selector]]);
    }

    /**
     * Waits until $condition holds, and gives what it returned.
     *
     * @template T
     *
     * @param callable(): T             $condition
     * @param string|callable(): string $expected
     *
     * @return T
     */
    public function waitUntil(callable $condition, string|callable $expected, float $timeout = self::TIMEOUT): mixed
    {
        $deadline = microtime(true) + $timeout;
        $problem = null;
        do {
            try {
                if ($result = $condition()) {
                    return $result;
                }
                $problem = null;
            } catch (JavascriptErrorException|StaleElementReferenceException|UnknownErrorException $exception) {
                // Not there yet, or the page just changed under the script.
                $problem = $exception->getMessage();
            }
            usleep(25_000);
        } while (microtime(true) < $deadline);

        Assert::fail(\sprintf('Expected %s, waited %d s%s', \is_string($expected) ? $expected : $expected(), $timeout, null === $problem ? '.' : ": $problem"));
    }

    /** Leaves the page alone: for what must not happen. */
    public function pause(int $milliseconds): void
    {
        usleep($milliseconds * 1000);
    }

    // The keyboard, the mouse, the finger.

    /** One key ("Enter"), or several held together ("Control+b"). */
    public function press(string $keys): void
    {
        $keys = array_map(static fn (string $key): string => self::KEYS[$key] ?? (1 === mb_strlen($key) ? $key : throw new \InvalidArgumentException("Unknown key \"$key\".")), explode('+', $keys));
        $this->perform('key', [
            ...array_map(static fn (string $key): array => ['type' => 'keyDown', 'value' => $key], $keys),
            ...array_map(static fn (string $key): array => ['type' => 'keyUp', 'value' => $key], array_reverse($keys)),
        ]);
    }

    /** Types in the field that has the focus, key by key. */
    public function type(string $text): void
    {
        foreach (mb_str_split($text) as $character) {
            $this->press($character);
        }
    }

    public function moveMouse(float $x, float $y): void
    {
        $this->perform('mouse', [$this->move($x, $y)]);
    }

    public function mouseDown(): void
    {
        $this->perform('mouse', [['type' => 'pointerDown', 'button' => 0]]);
    }

    public function mouseUp(): void
    {
        $this->perform('mouse', [['type' => 'pointerUp', 'button' => 0]]);
    }

    public function clickAt(float $x, float $y, int $times = 1): void
    {
        $press = [['type' => 'pointerDown', 'button' => 0], ['type' => 'pointerUp', 'button' => 0]];
        $this->perform('mouse', [$this->move($x, $y), ...array_merge(...array_fill(0, $times, $press))]);
    }

    public function tapAt(float $x, float $y): void
    {
        // WebKitGTK's driver has no finger.
        $this->perform($this->webkit ? 'mouse' : 'touch', [$this->move($x, $y), ['type' => 'pointerDown', 'button' => 0], ['type' => 'pointerUp', 'button' => 0]]);
    }

    // The questions the page asks with confirm().

    /** Waits for the page's question, answers it, and gives its text. */
    public function answer(bool $accept): string
    {
        $alert = $this->waitUntil(function () {
            try {
                $alert = $this->client->switchTo()->alert();
                $alert->getText();

                return $alert;
            } catch (NoSuchAlertException) {
                return null;
            }
        }, 'a question from the page');
        $text = $alert->getText();
        $accept ? $alert->accept() : $alert->dismiss();

        return $text;
    }

    public function assertNoQuestion(): void
    {
        try {
            $text = $this->client->switchTo()->alert()->getText();
        } catch (NoSuchAlertException) {
            return;
        }
        Assert::fail("The page asks: $text");
    }

    // The requests made with fetch(): Turbo's visits and forms, and the Live Components.

    /** Holds the requests to the paths like $pattern (a JavaScript regular expression): release() lets them go. */
    public function hold(string $pattern): string
    {
        return $this->rule('hold', $pattern);
    }

    /** The server gets the requests, their answers are held: release() gives them. */
    public function holdAnswer(string $pattern): string
    {
        return $this->rule('hold-answer', $pattern);
    }

    /** Holds the requests, which find no network once released. */
    public function holdThenAbort(string $pattern): string
    {
        return $this->rule('hold-then-abort', $pattern);
    }

    public function delay(string $pattern, int $milliseconds): string
    {
        return $this->rule('delay', $pattern, ['delay' => $milliseconds]);
    }

    public function abort(string $pattern): string
    {
        return $this->rule('abort', $pattern);
    }

    /** Answers in the server's place, which never sees the requests. */
    public function fail(string $pattern): string
    {
        return $this->rule('answer', $pattern, ['status' => 500, 'body' => 'stopped by the test']);
    }

    /** Changes the data a Live Component sends. */
    public function rewrite(string $pattern, string $search, string $replacement): string
    {
        return $this->rule('replace', $pattern, ['search' => $search, 'replacement' => $replacement]);
    }

    /** Ends a rule: the requests it holds go, and the next ones are left alone. */
    public function release(string $rule): void
    {
        $this->evaluate('(id) => browserTest.removeRule(id)', $rule);
    }

    /**
     * The requests sent by the page on screen, since it was loaded, to the paths like $pattern.
     *
     * @return list<array{url: string, path: string, method: string, headers: array<string, string>, body: string, status: ?int, answered?: bool}>
     */
    public function requests(string $pattern): array
    {
        return $this->evaluate('(pattern) => browserTest.requests.filter(({ path }) => new RegExp(pattern).test(path))', $pattern);
    }

    /**
     * Does $action, then waits for the answer to a request it sent, and gives that request.
     *
     * @return array{url: string, path: string, method: string, headers: array<string, string>, body: string, status: ?int, answered?: bool}
     */
    public function waitForAnswer(string $pattern, callable $action): array
    {
        $before = \count($this->requests($pattern));
        $action();

        return $this->waitUntil(function () use ($pattern, $before): ?array {
            $request = $this->requests($pattern)[$before] ?? null;

            return null === ($request['status'] ?? null) ? null : $request;
        }, "an answer from $pattern");
    }

    public function waitForRequests(string $pattern, int $count): void
    {
        $this->waitUntil(fn (): bool => \count($this->requests($pattern)) >= $count, "$count request(s) to $pattern");
    }

    // The clock.

    /** From the next page on, the clock is the test's to move: runClock() and sleepClock(). */
    public function installClock(): void
    {
        $this->addScript((string) file_get_contents(__DIR__.'/clock.js'));
    }

    public function runClock(int $milliseconds): void
    {
        $this->evaluate('(duration) => browserTestClock.run(duration)', $milliseconds);
    }

    /** As a phone asleep: the page is frozen for that long, then comes back. */
    public function sleepClock(int $milliseconds): void
    {
        $this->evaluate('(duration) => browserTestClock.sleep(duration)', $milliseconds);
    }

    public function assertNoSideScroll(): void
    {
        [$content, $window] = $this->evaluate('() => [document.documentElement.scrollWidth, innerWidth]');
        Assert::assertLessThanOrEqual($window, $content, 'The page is wider than the screen.');
    }

    /** What a screen reader finds on the page, a line for each element: its role and its name (Chromium only). */
    public function outline(): string
    {
        $this->devTools('Accessibility.enable');
        $nodes = array_column($this->devTools('Accessibility.getFullAXTree')['nodes'], null, 'nodeId');
        $lines = [];
        $add = static function (array $node, int $depth, string $parent = '') use (&$add, &$lines, $nodes): void {
            $role = $node['role']['value'] ?? '';
            $name = $node['name']['value'] ?? '';
            $said = !($node['ignored'] ?? false) && !\in_array($role, ['generic', 'none', 'InlineTextBox', 'LineBreak'], true)
                // The text a link or a button is already named after.
                && ('StaticText' !== $role || !str_contains($parent, trim($name)));
            if ($said) {
                $states = array_map(static fn (array $state): string => $state['name'].'='.json_encode($state['value']['value'] ?? null, \JSON_UNESCAPED_UNICODE), $node['properties'] ?? []);
                $states = preg_grep('/^(checked|disabled|expanded|focused|invalid|level|selected)=/', $states);
                $lines[] = rtrim(str_repeat('  ', $depth)."$role \"$name\" ".implode(' ', $states));
            }
            foreach ($node['childIds'] ?? [] as $child) {
                if (isset($nodes[$child]) && 'StaticText' !== $role) {
                    $add($nodes[$child], $said ? $depth + 1 : $depth, $said ? $name : $parent);
                }
            }
        };
        $add(reset($nodes), 0);

        return implode("\n", $lines);
    }

    /** Keeps an image of the page: what the window shows, or the whole page (Chromium only). */
    public function screenshot(string $file, bool $whole = false): void
    {
        if (!is_dir(\dirname($file))) {
            mkdir(\dirname($file), 0o777, true);
        }
        if ($this->webkit) {
            $this->driver()->takeScreenshot($file);

            return;
        }
        $clip = $whole ? ['clip' => $this->evaluate('() => ({ x: 0, y: 0, width: document.documentElement.scrollWidth, height: document.documentElement.scrollHeight, scale: 1 })')] : [];
        $image = $this->devTools('Page.captureScreenshot', ['captureBeyondViewport' => $whole, ...$clip])['data'];
        file_put_contents($file, base64_decode((string) $image, true));
    }

    /** @param array<string, mixed> $options */
    private function rule(string $type, string $pattern, array $options = []): string
    {
        $id = 'rule-'.++$this->rules;
        $this->evaluate('(rule) => browserTest.addRule(rule)', ['id' => $id, 'type' => $type, 'pattern' => $pattern, ...$options]);

        return $id;
    }

    /**
     * WebKit's driver can't run a script before the page's own: the page is written in an empty document of the
     * same address, where page.js already is.
     */
    private function openInWebKit(string $path): void
    {
        $this->client->get($this->origin.'/robots.txt');
        $this->evaluate(<<<'JS'
            async (path) => {
                const response = await fetch(path);
                const html = await response.text();
                history.replaceState(null, '', response.url);
                document.open();
                document.write(html.replace(/<script[^>]+jsdelivr[^>]+><\/script>/g, ''));
                document.close();
            }
            JS, $path);
    }

    /** @return array<string, mixed> */
    private function move(float $x, float $y): array
    {
        return ['type' => 'pointerMove', 'duration' => 0, 'x' => (int) round($x), 'y' => (int) round($y), 'origin' => 'viewport'];
    }

    /** @param list<array<string, mixed>> $actions */
    private function perform(string $device, array $actions): void
    {
        $source = 'key' === $device
            ? ['type' => 'key', 'id' => 'keyboard']
            : ['type' => 'pointer', 'id' => $device, 'parameters' => ['pointerType' => $device]];
        try {
            $this->driver()->execute(DriverCommand::ACTIONS, ['actions' => [[...$source, 'actions' => $actions]]]);
        } catch (TimeoutException) {
            // A page that asks a question keeps the driver waiting: answer() finds it.
        }
    }

    private function driver(): RemoteWebDriver
    {
        $driver = $this->client->getWebDriver();
        \assert($driver instanceof RemoteWebDriver);

        return $driver;
    }
}

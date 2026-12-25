<?php

declare(strict_types=1);

namespace App\Tests\Support\Browser;

use Symfony\Component\HttpClient\HttpClient;

/**
 * What every page has to respect whatever it shows, on the page open in the browser (checks.js): each check gives
 * the list of its problems. Used by the walk of every page (PagesTest) and by the UX review.
 */
final readonly class PageChecks
{
    /** Apple's smallest touch target (docs/ux-guidelines.md). */
    private const int TOUCH_TARGET = 44;
    /** A text field under this size makes Safari zoom the page in when it is touched, on an iPhone only. */
    private const int PHONE_FIELD_FONT_SIZE = 16;

    private const array DESIGN = [
        'fonts' => [
            'ui-sans-serif', 'system-ui', '-apple-system', 'BlinkMacSystemFont',
            // For code and keyboard keys.
            'ui-monospace', 'SFMono-Regular', 'Menlo', 'monospace',
        ],
        // Caption 2, iOS's smallest.
        'minFontSize' => 11,
        // DesignTokensTest::TEXT_SIZES, and Caption 2.
        'scale' => [11, 12, 15, 17, 20, 22, 28, 34],
    ];

    private const string AXE_VERSION = '4.14.1';
    private const string AXE_SHA256 = '29348999450cdf2849a8e70b7912fc2da85a849da39c0d0d5394f51d4a9ed95c';
    private const string CACHE = __DIR__.'/../../../var/browser-tests';

    public function __construct(private Page $page)
    {
        $page->addScript($this->axe());
        $page->addScript((string) file_get_contents(__DIR__.'/checks.js'));
    }

    /**
     * The page as it loaded: its status and the console's errors, then its Live Components.
     *
     * @return list<string>
     */
    public function working(): array
    {
        $status = $this->page->evaluate("() => performance.getEntriesByType('navigation')[0].responseStatus");
        $problems = [
            ...($status >= 400 ? ["HTTP $status on the page"] : []),
            ...$this->run('liveComponents'),
        ];
        $this->page->waitUntilIdle();
        $problems = [...$problems, ...array_map(static fn (string $error): string => "console: $error", $this->page->consoleErrors())];

        $problems = [...$problems, ...$this->run('liveActions')];
        // Each refused probe is an error of the console, not of the page.
        $late = preg_grep('#/_components/\S+ - Failed to load resource#', $this->page->consoleErrors(), \PREG_GREP_INVERT);

        return [...$problems, ...array_map(static fn (string $error): string => "console: $error", array_values($late ?: []))];
    }

    /** @return list<string> */
    public function layout(): array
    {
        return [...$this->run('accessibility'), ...$this->run('sideScroll'), ...$this->run('design', self::DESIGN), ...$this->run('background')];
    }

    /**
     * The contrast in the dark appearance, which the app takes from the system.
     *
     * @return list<string>
     */
    public function darkAppearance(): array
    {
        $this->page->emulateColorScheme('dark');
        try {
            return array_map(static fn (string $problem): string => "dark appearance, $problem", $this->run('accessibility', ['color-contrast', 'link-in-text-block']));
        } finally {
            $this->page->emulateColorScheme('light');
        }
    }

    /** @return list<string> */
    public function touch(bool $phone): array
    {
        return [...$this->run('touchTargets', self::TOUCH_TARGET), ...($phone ? $this->run('phoneLayout', self::PHONE_FIELD_FONT_SIZE) : [])];
    }

    /** @return list<string> */
    private function run(string $check, mixed ...$arguments): array
    {
        return $this->page->evaluate("(...values) => browserChecks.$check(...values)", ...$arguments);
    }

    /** axe-core, downloaded once: a test tool has no place among the app's own assets. */
    private function axe(): string
    {
        $file = self::CACHE.'/axe-'.self::AXE_VERSION.'.min.js';
        if (!is_file($file)) {
            $script = HttpClient::create()->request('GET', 'https://cdn.jsdelivr.net/npm/axe-core@'.self::AXE_VERSION.'/axe.min.js')->getContent();
            if (!is_dir(self::CACHE)) {
                mkdir(self::CACHE, 0o777, true);
            }
            // At once: another process may be reading it.
            file_put_contents("$file.".getmypid(), $script);
            rename("$file.".getmypid(), $file);
        }
        $script = (string) file_get_contents($file);
        if (self::AXE_SHA256 !== hash('sha256', $script)) {
            unlink($file);

            throw new \RuntimeException('axe-core isn\'t the file expected.');
        }

        return $script;
    }
}

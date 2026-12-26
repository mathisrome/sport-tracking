<?php

declare(strict_types=1);

namespace App\Tests\Browser;

use App\DataFixtures\BrowserWalkFixtures;
use App\Tests\Support\Browser\BrowserTestCase;
use App\Tests\Support\Browser\PageChecks;
use App\Tests\Support\Browser\Screen;
use PHPUnit\Framework\AssertionFailedError;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\Routing\Route;
use Symfony\Component\Routing\RouterInterface;

/**
 * Opens every GET page of the app, signed in with each role, in French and in English, and fails on what no test
 * without a browser sees: a response >= 400 (page or asset), an error of the console, a Live Component that doesn't
 * render again or names an action that doesn't exist, a serious accessibility violation (in the dark appearance too,
 * for the contrast), a page wider than the window, the design rules of docs/DESIGN.md. Each role walks its
 * pages again on a phone and on a tablet, where a control under 44 × 44 px fails too.
 *
 * The routes are the router's: a new page is visited without changing anything here, by every role whose area holds
 * its path. Parameters ({id}, {number}…) are resolved through a link found on a page already visited. A route that
 * doesn't resolve fails: add the data to BrowserWalkFixtures, or leave the route out in EXCLUDED with its reason.
 */
final class PagesTest extends BrowserTestCase
{
    /** Each role walks the routes whose path is in one of its areas, but those another role walks for it (`without`). */
    private const array ROLES = [
        'admin' => [
            'email' => BrowserWalkFixtures::ADMIN,
            'areas' => ['/admin', '/exercises', '/profile', '/'],
            'without' => [],
        ],
        'coach' => [
            'email' => BrowserWalkFixtures::COACH,
            'areas' => ['/coaching', '/exercises', '/programs', '/sessions', '/progress', '/profile', '/health-data', '/'],
            // Filled by the session's athlete only: a coach is sent to the session.
            'without' => ['app_workout_session_check_in'],
        ],
        'athlete' => [
            'email' => BrowserWalkFixtures::ATHLETE,
            'areas' => ['/programs', '/sessions', '/progress', '/profile', '/health-data', '/reset-password', '/'],
            // The program editor is its author's: browser.sportif follows their coach's program.
            'without' => ['app_program_edit'],
        ],
    ];

    /** The routes that don't give a signed-in user an HTML page: a regular expression on their name, and why. */
    private const array EXCLUDED = [
        '/^_/' => 'internal Symfony route (profiler, debug toolbar, error page preview)',
        '/^ux_live_component$/' => 'entry point of the Live Components, called by the pages',
        '/^app_logout$/' => 'ends the walk\'s session',
        '/^app_login$/' => 'visited by each walk before it signs in',
        '/^app_privacy$/' => 'visited by each walk before it signs in',
        '/^app_locale_switch$/' => 'redirects; used by each walk to pick its language',
        '/^app_profile_export$/' => 'downloads a JSON file (covered by ProfileControllerTest)',
        '/^app_not_found$/' => 'catch-all route of unknown URLs: always a 404 page (covered by ErrorPageTest)',
        '/^app_invitation_/' => 'reached with a secret token by a person who isn\'t signed in (covered by InvitationControllerTest)',
        '/^app_workout_session_offline$/' => 'leads back to the session by itself when there is a network (covered, design rules included, by OfflineSetsTest)',
        '/^app_reset_password_(open|change)$/' => 'reached with the secret token of a mail (covered by ResetPasswordControllerTest)',
    ];

    /** @return iterable<string, array{string, string, Screen}> role, language, screen */
    public static function walks(): iterable
    {
        foreach (array_keys(self::ROLES) as $role) {
            yield "$role, fr" => [$role, 'fr', Screen::desktop()];
            yield "$role, en" => [$role, 'en', Screen::desktop()];
            // In French, the longer texts.
            yield "$role, phone" => [$role, 'fr', Screen::phone()];
            yield "$role, tablet" => [$role, 'fr', Screen::tablet()];
        }
    }

    #[DataProvider('walks')]
    public function testEveryPageWorksAndFollowsTheDesignRules(string $role, string $locale, Screen $screen): void
    {
        $this->useScreen($screen);
        ['email' => $email, 'areas' => $areas, 'without' => $without] = self::ROLES[$role];
        $routes = array_filter(
            $this->pages(),
            static fn (Route $route, string $name): bool => self::isIn($route, $areas) && !\in_array($name, $without, true),
            \ARRAY_FILTER_USE_BOTH,
        );
        $checks = new PageChecks($this->page);
        $problems = [];
        $links = [];
        $visit = function (string $name, string $path) use ($checks, $locale, $screen, &$problems, &$links): void {
            try {
                $this->page->open($path);
                $found = [
                    ...('/login' === $this->page->path() && 'app_login' !== $name ? ['redirected to the login page'] : []),
                    ...$checks->working(),
                    ...$checks->layout(),
                    ...('fr' === $locale && !$screen->touch ? $checks->darkAppearance() : []),
                    ...($screen->touch ? $checks->touch(phone: $screen->width < 768) : []),
                ];
            } catch (AssertionFailedError $error) {
                // Never at rest, or a Live Component that doesn't connect: the other pages are still walked.
                $found = [$error->getMessage()];
            }
            if ([] !== $found) {
                $problems["$name ($path)"] = $found;
                $this->page->screenshot($this->resultFile($name), whole: true);
            }
            $origin = $this->page->origin.'/';
            foreach ($this->page->evaluate("() => [...document.querySelectorAll('a[href]')].map(({ href }) => href)") as $link) {
                if (str_starts_with($link, $origin)) {
                    $links[(string) parse_url($link, \PHP_URL_PATH)] = true;
                }
            }
        };

        $this->page->open("/locale/$locale");
        $visit('app_privacy', '/privacy');
        $visit('app_login', '/login');
        self::assertSame($locale, $this->page->evaluate('() => document.documentElement.lang'));
        $this->page->submitLogin($email);

        while ([] !== $routes) {
            $resolved = array_filter(array_map(
                static fn (Route $route): ?string => str_contains($route->getPath(), '{')
                    ? array_find(array_keys($links), static fn (string $path): bool => 1 === preg_match($route->compile()->getRegex(), $path))
                    : $route->getPath(),
                $routes,
            ));
            if ([] === $resolved) {
                break;
            }
            foreach ($resolved as $name => $path) {
                $visit($name, $path);
            }
            $routes = array_diff_key($routes, $resolved);
        }

        self::assertSame([], $problems);
        self::assertSame([], array_keys($routes), 'No link to these routes on the visited pages: add the data to BrowserWalkFixtures, or leave them out in EXCLUDED.');
    }

    public function testEveryPageBelongsToTheAreaOfARole(): void
    {
        $areas = array_merge(...array_column(self::ROLES, 'areas'));

        self::assertSame(
            [],
            array_keys(array_filter($this->pages(), static fn (Route $route): bool => !self::isIn($route, $areas))),
            'Add the path of these routes to an area of ROLES, or leave them out in EXCLUDED.',
        );
    }

    /** @return array<string, Route> by name */
    private function pages(): array
    {
        return array_filter(
            self::getContainer()->get(RouterInterface::class)->getRouteCollection()->all(),
            static fn (Route $route, string $name): bool => ([] === $route->getMethods() || \in_array('GET', $route->getMethods(), true))
                && !array_any(array_keys(self::EXCLUDED), static fn (string $pattern): bool => 1 === preg_match($pattern, $name)),
            \ARRAY_FILTER_USE_BOTH,
        );
    }

    /** @param list<string> $areas */
    private static function isIn(Route $route, array $areas): bool
    {
        return array_any($areas, static fn (string $area): bool => $route->getPath() === $area || ('/' !== $area && str_starts_with($route->getPath(), "$area/")));
    }
}

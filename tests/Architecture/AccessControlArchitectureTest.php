<?php

declare(strict_types=1);

namespace App\Tests\Architecture;

use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Finder\Finder;
use Symfony\Component\Routing\Route;
use Symfony\Component\Routing\RouterInterface;
use Symfony\Component\Security\Http\Attribute\IsCsrfTokenValid;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Symfony\UX\LiveComponent\Attribute\AsLiveComponent;

/**
 * Access rules of CLAUDE.md and REVIEW.md checked on the code itself, so that a new page, route or
 * Live Component cannot forget them. Dependency rules are in ArchitectureRules (phpat, run by
 * PHPStan).
 *
 * An exception goes in its test's constant, with its reason.
 */
final class AccessControlArchitectureTest extends KernelTestCase
{
    /**
     * Routes under /admin open to others than ROLE_ADMIN (route name => reason).
     *
     * @var array<string, string>
     */
    private const array ADMIN_PATH_EXCEPTIONS = [];

    /**
     * Live Components without #[IsGranted] on the class (short name => reason).
     *
     * @var array<string, string>
     */
    private const array LIVE_COMPONENTS_WITHOUT_IS_GRANTED = [];

    /**
     * Routes exempt from the POST + CSRF rule (route name => reason).
     *
     * @var array<string, string>
     */
    private const array POST_RULE_EXCEPTIONS = [
        'app_login' => 'form_login posts to it; the authenticator checks the CSRF token',
        'app_logout' => 'intercepted by the firewall, which checks the CSRF token',
        'app_invitation_register' => 'a classic Symfony form page (GET shows it, POST submits it): the form checks its own CSRF token',
        'app_reset_password_request' => 'a classic Symfony form page, like app_invitation_register',
        'app_reset_password_change' => 'a classic Symfony form page, like app_invitation_register',
    ];

    /** Top-level folders of src/: organised by type, never by feature (CLAUDE.md, "Directory structure"). */
    private const array SRC_FOLDERS = [
        'Command', 'Controller', 'DataFixtures', 'Dto', 'Entity', 'Enum', 'EventListener', 'EventSubscriber',
        'Form', 'Message', 'MessageHandler', 'Repository', 'Security', 'Service', 'Twig', 'Util', 'Validator',
        'ValueObject', 'ValueResolver',
    ];

    /**
     * Every route under /admin, or served by App\Controller\Admin, requires ROLE_ADMIN through
     * #[IsGranted] on the controller's class or method.
     */
    public function testAdminRoutesRequireTheAdminRole(): void
    {
        $checked = 0;
        $missing = [];
        foreach ($this->appRoutes() as $name => [$route, $method]) {
            $isAdminRoute = str_starts_with($route->getPath(), '/admin') || str_starts_with($method->class, 'App\\Controller\\Admin\\');
            if (!$isAdminRoute || $this->isException($name, self::ADMIN_PATH_EXCEPTIONS)) {
                continue;
            }

            ++$checked;
            if (!$this->requiresAdminRole($method)) {
                $missing[] = \sprintf('%s (%s)', $name, $route->getPath());
            }
        }

        self::assertGreaterThan(0, $checked, 'No admin route found: the test no longer checks anything.');
        self::assertSame([], $missing, "Admin routes without #[IsGranted('ROLE_ADMIN')] on the class or the method:\n- ".implode("\n- ", $missing));
    }

    /**
     * A classic route that changes data is POST-only and carries #[IsCsrfTokenValid]; every route
     * declares its methods, so that nothing changes data on GET (CLAUDE.md, "Conventions").
     */
    public function testRoutesThatChangeDataArePostOnlyWithACsrfCheck(): void
    {
        $problems = [];
        foreach ($this->appRoutes() as $name => [$route, $method]) {
            if ($this->isException($name, self::POST_RULE_EXCEPTIONS)) {
                continue;
            }
            $methods = $route->getMethods();
            if ([] === $methods) {
                $problems[] = \sprintf('%s (%s): no methods declared', $name, $route->getPath());
                continue;
            }
            if (!\in_array('POST', $methods, true)) {
                continue;
            }
            if (['POST'] !== $methods) {
                $problems[] = \sprintf('%s (%s): accepts POST and %s', $name, $route->getPath(), implode(', ', array_diff($methods, ['POST'])));
            }
            if ([] === $method->getAttributes(IsCsrfTokenValid::class)) {
                $problems[] = \sprintf('%s (%s): POST without #[IsCsrfTokenValid]', $name, $route->getPath());
            }
        }

        self::assertSame([], $problems, "Routes breaking the POST + CSRF rule (fix it, or add the route and its reason to POST_RULE_EXCEPTIONS):\n- ".implode("\n- ", $problems));
    }

    public function testRouteExceptionsStillExist(): void
    {
        $routes = $this->router()->getRouteCollection();
        foreach ([...array_keys(self::ADMIN_PATH_EXCEPTIONS), ...array_keys(self::POST_RULE_EXCEPTIONS)] as $name) {
            self::assertNotNull($routes->get($name), \sprintf('Route %s no longer exists: remove it from the exceptions.', $name));
        }
    }

    /**
     * A Live Component is served by /_components, not by its page's controller: it carries
     * #[IsGranted] on the class (CLAUDE.md, "Front-end"; REVIEW.md, item 1). The voter checks in
     * each #[LiveAction] are still for the review to read.
     */
    public function testLiveComponentsRequireARole(): void
    {
        $components = [];
        $missing = [];
        foreach ($this->classesIn('Twig/Components') as $class) {
            $reflection = new \ReflectionClass($class);
            if ($reflection->isAbstract() || [] === $reflection->getAttributes(AsLiveComponent::class)) {
                continue;
            }

            $components[] = $reflection->getShortName();
            if (!$this->isException($reflection->getShortName(), self::LIVE_COMPONENTS_WITHOUT_IS_GRANTED)
                && [] === $reflection->getAttributes(IsGranted::class)) {
                $missing[] = $class;
            }
        }

        self::assertNotEmpty($components, 'No Live Component found: the test no longer checks anything.');
        self::assertSame([], $missing, "Live Components without #[IsGranted] on the class:\n- ".implode("\n- ", $missing));
        self::assertSame([], array_values(array_diff(array_keys(self::LIVE_COMPONENTS_WITHOUT_IS_GRANTED), $components)), 'Exceptions without a component: remove them from LIVE_COMPONENTS_WITHOUT_IS_GRANTED.');
    }

    public function testSrcIsOrganisedByType(): void
    {
        $folders = [];
        foreach (new Finder()->directories()->in($this->srcDir())->depth(0) as $folder) {
            $folders[] = $folder->getFilename();
        }

        self::assertSame([], array_values(array_diff($folders, self::SRC_FOLDERS)), 'Unknown folder in src/: src/ is organised by type, never by feature (CLAUDE.md, "Directory structure"). Use the folder bin/console make:* would use; a new type folder goes in SRC_FOLDERS.');
    }

    /**
     * Routes served by an App\ controller method.
     *
     * @return array<string, array{Route, \ReflectionMethod}>
     */
    private function appRoutes(): array
    {
        $routes = [];
        foreach ($this->router()->getRouteCollection()->all() as $name => $route) {
            $controller = $route->getDefault('_controller');
            if (!\is_string($controller) || !str_starts_with($controller, 'App\\') || !str_contains($controller, '::')) {
                continue;
            }
            [$class, $method] = explode('::', $controller, 2);
            $routes[$name] = [$route, new \ReflectionMethod($class, $method)];
        }

        self::assertNotEmpty($routes, 'No application route found: the test no longer checks anything.');

        return $routes;
    }

    private function router(): RouterInterface
    {
        self::bootKernel();

        return self::getContainer()->get(RouterInterface::class);
    }

    private function requiresAdminRole(\ReflectionMethod $method): bool
    {
        $attributes = [
            ...$method->getDeclaringClass()->getAttributes(IsGranted::class),
            ...$method->getAttributes(IsGranted::class),
        ];

        return array_any($attributes, static fn (\ReflectionAttribute $attribute): bool => 'ROLE_ADMIN' === $attribute->newInstance()->attribute);
    }

    /**
     * An exception list may be empty: a helper keeps PHPStan from reading the empty literal as
     * "never an exception".
     *
     * @param array<string, string> $exceptions
     */
    private function isException(string $name, array $exceptions): bool
    {
        return \array_key_exists($name, $exceptions);
    }

    private function srcDir(): string
    {
        return \dirname(__DIR__, 2).'/src';
    }

    /**
     * PSR-4 classes (App\ => src/) of a folder of src/, sub-folders included. Fails on a file whose
     * class does not load: it would otherwise escape the rules silently.
     *
     * @return list<class-string>
     */
    private function classesIn(string $directory): array
    {
        $classes = [];
        $unloadable = [];
        foreach (new Finder()->files()->in($this->srcDir().'/'.$directory)->name('*.php')->sortByName() as $file) {
            $relative = substr($file->getPathname(), \strlen($this->srcDir().'/'), -\strlen('.php'));
            $class = 'App\\'.str_replace('/', '\\', $relative);
            if (class_exists($class)) {
                $classes[] = $class;
            } elseif (!interface_exists($class) && !trait_exists($class)) {
                $unloadable[] = $relative.'.php';
            }
        }

        self::assertSame([], $unloadable, "Files whose class does not load (namespace or name differs from the PSR-4 path):\n- ".implode("\n- ", $unloadable));

        return $classes;
    }
}

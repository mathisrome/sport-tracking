<?php

declare(strict_types=1);

namespace App\Tests\Architecture;

use PHPUnit\Framework\TestCase;

/**
 * Keeps every Symfony component on the minor version of `extra.symfony.require` (composer.json).
 *
 * Symfony Flex applies it on a developer's machine, but Dependabot runs Composer without Flex: a
 * package this app requires is held by its own constraint, and one that only other packages require
 * by a line in the `conflict` section.
 */
final class SymfonyVersionTest extends TestCase
{
    public function testEveryIndirectSymfonyPackageIsHeldOnTheAppsMinorVersion(): void
    {
        $manifest = $this->readJson('composer.json');
        $lock = $this->readJson('composer.lock');

        $this->assertMatchesRegularExpression('/^\d+\.\d+\.\*$/', $manifest['extra']['symfony']['require']);
        [$major, $minor] = explode('.', $manifest['extra']['symfony']['require']);
        $nextMinor = \sprintf('>=%d.%d', $major, (int) $minor + 1);
        $required = $manifest['require'] + $manifest['require-dev'];

        $checked = 0;
        $wrong = [];
        foreach ([...$lock['packages'], ...$lock['packages-dev']] as $package) {
            // Contracts, polyfills, UX packages... have their own version numbers.
            if (!str_starts_with($package['name'], 'symfony/') || !str_starts_with($package['version'], "v$major.")) {
                continue;
            }
            ++$checked;
            if (!str_starts_with($package['version'], "v$major.$minor.")) {
                $wrong[] = \sprintf('%s is locked at %s', $package['name'], $package['version']);
            }
            if (!isset($required[$package['name']]) && $nextMinor !== ($manifest['conflict'][$package['name']] ?? null)) {
                $wrong[] = \sprintf('"%s": "%s" is missing from "conflict"', $package['name'], $nextMinor);
            }
        }

        $this->assertGreaterThan(0, $checked);
        $this->assertSame([], $wrong, \sprintf('Symfony stays on %d.%d: fix composer.json, then run composer update --lock.', $major, $minor));
    }

    /**
     * @return array<string, mixed>
     */
    private function readJson(string $file): array
    {
        return json_decode((string) file_get_contents(\dirname(__DIR__, 2).'/'.$file), true, flags: \JSON_THROW_ON_ERROR);
    }
}

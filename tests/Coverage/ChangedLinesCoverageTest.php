<?php

declare(strict_types=1);

namespace App\Tests\Coverage;

use PHPUnit\Framework\TestCase;

/**
 * Example: data/changes.diff adds to src/Service/Foo.php the lines 9 to 11, 20, 21, 29 and 30;
 * data/clover.xml declares there the executable (stmt) lines 10, 11, 12, 20, 21 and 30, covered for
 * 10, 12 and 30. Changed executable lines: 10, 11, 20, 21, 30, of which 2 are covered.
 */
final class ChangedLinesCoverageTest extends TestCase
{
    private const string DATA = __DIR__.'/data';

    public function testCountsOnlyChangedExecutableLinesUnderTheGivenPrefix(): void
    {
        $coverage = $this->coverage();

        self::assertSame(
            ['src/Service/Foo.php' => [10 => true, 11 => false, 20 => false, 21 => false, 30 => true]],
            $coverage->changedExecutableLines(),
        );
        self::assertSame(5, $coverage->executableCount());
        self::assertSame(2, $coverage->coveredCount());
        self::assertEqualsWithDelta(40.0, $coverage->percentage(), 0.001);
        self::assertFalse($coverage->meets(80));
        self::assertTrue($coverage->meets(40));
    }

    public function testGroupsUncoveredLinesIntoRanges(): void
    {
        self::assertSame(
            ['src/Service/Foo.php' => [[11, 11], [20, 21]]],
            $this->coverage()->uncoveredRanges(),
        );
    }

    public function testADiffWithoutExecutableLinesUnderSrcPasses(): void
    {
        $diff = <<<'DIFF'
            diff --git a/src/Service/Foo.php b/src/Service/Foo.php
            --- a/src/Service/Foo.php
            +++ b/src/Service/Foo.php
            @@ -12,0 +13,1 @@
            +    // a comment
            DIFF;

        $coverage = ChangedLinesCoverage::fromDiffAndClover($diff, $this->clover(), '/project');

        self::assertSame(0, $coverage->executableCount());
        self::assertSame(100.0, $coverage->percentage());
        self::assertTrue($coverage->meets(80));
    }

    public function testReadsQuotedPathsAndKeepsCountingAfterMultibyteCharacters(): void
    {
        // "Å" (C3 85) holds the byte \x85, which a split on \R would take for a line break.
        $diff = "--- \"a/src/Service/\\303\\251t\\303\\251.php\"\n"
            ."+++ \"b/src/Service/\\303\\251t\\303\\251.php\"\n"
            ."@@ -1,0 +10,2 @@\n"
            ."+        // Å\n"
            ."+        \$a = 1;\n";
        $clover = '<?xml version="1.0"?><coverage><project><file name="/project/src/Service/été.php">'
            .'<line num="11" type="stmt" count="1"/></file></project></coverage>';

        $coverage = ChangedLinesCoverage::fromDiffAndClover($diff, $clover, '/project');

        self::assertSame(['src/Service/été.php' => [11 => true]], $coverage->changedExecutableLines());
    }

    public function testRejectsAnUnreadableCloverReport(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        ChangedLinesCoverage::fromDiffAndClover('', '', '/project');
    }

    public function testTheCommandFailsBelowTheMinimumAndPassesAboveIt(): void
    {
        [$failCode, $failOutput] = $this->runCommand('80');
        self::assertSame(1, $failCode);
        self::assertStringContainsString('src/Service/Foo.php:11 not covered', $failOutput);
        self::assertStringContainsString('src/Service/Foo.php:20-21 not covered', $failOutput);
        self::assertStringContainsString('5 executable line(s) added or changed under src/, 2 covered: 40.0 %', $failOutput);

        [$passCode, $passOutput] = $this->runCommand('40');
        self::assertSame(0, $passCode);
        self::assertStringContainsString('(minimum 40 %)', $passOutput);
    }

    private function coverage(): ChangedLinesCoverage
    {
        $diff = file_get_contents(self::DATA.'/changes.diff');
        self::assertIsString($diff);

        return ChangedLinesCoverage::fromDiffAndClover($diff, $this->clover(), '/project');
    }

    private function clover(): string
    {
        $clover = file_get_contents(self::DATA.'/clover.xml');
        self::assertIsString($clover);

        return $clover;
    }

    /**
     * Runs bin/changed-lines-coverage as the CI does: diff on standard input. The sample Clover
     * points at /project: the project root is replaced by the repository's in a copy.
     *
     * @return array{int, string}
     */
    private function runCommand(string $minimum): array
    {
        $projectDir = \dirname(__DIR__, 2);
        $clover = tempnam(sys_get_temp_dir(), 'clover');
        self::assertIsString($clover);
        file_put_contents($clover, str_replace('/project/', $projectDir.'/', $this->clover()));
        // Without GITHUB_ACTIONS: the output holds no GitHub annotations.
        $env = getenv();
        unset($env['GITHUB_ACTIONS']);

        $process = proc_open(
            [\PHP_BINARY, $projectDir.'/bin/changed-lines-coverage', $clover, '-', $minimum],
            [0 => ['file', self::DATA.'/changes.diff', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']],
            $pipes,
            null,
            $env,
        );
        self::assertIsResource($process);
        $output = stream_get_contents($pipes[1]).stream_get_contents($pipes[2]);
        $code = proc_close($process);
        unlink($clover);

        return [$code, $output];
    }
}

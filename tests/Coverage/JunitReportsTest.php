<?php

declare(strict_types=1);

namespace App\Tests\Coverage;

use PHPUnit\Framework\TestCase;

final class JunitReportsTest extends TestCase
{
    public function testAClassSplitBetweenTwoReportsIsOneSuiteWithItsWholeTime(): void
    {
        $merged = simplexml_load_string(JunitReports::merge([
            $this->report('<testcase name="one" class="App\ATest" file="/app/tests/FromATrait.php" time="1.5"/>
                <testcase name="other" class="App\BTest" file="/app/tests/BTest.php" time="4"/>'),
            $this->report('<testsuite name="App\ATest::two"><testcase name="two with data set #0" class="App\ATest" file="/app/tests/ATest.php" time="0.25"/></testsuite>'),
        ]));

        self::assertInstanceOf(\SimpleXMLElement::class, $merged);
        $suites = $merged->xpath('/testsuites/testsuite') ?: [];
        self::assertSame(
            [['App\ATest', '/app/tests/ATest.php', '2', '1.750000'], ['App\BTest', '/app/tests/BTest.php', '1', '4.000000']],
            array_map(static fn (\SimpleXMLElement $suite): array => [(string) $suite['name'], (string) $suite['file'], (string) $suite['tests'], (string) $suite['time']], $suites),
        );
        self::assertCount(3, $merged->xpath('//testcase') ?: []);
    }

    public function testAnEmptyReportIsRefused(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        JunitReports::merge(['']);
    }

    private function report(string $cases): string
    {
        return "<testsuites><testsuite name=\"Project Test Suite\"><testsuite name=\"App\\ATest\" file=\"/app/tests/ATest.php\">$cases</testsuite></testsuite></testsuites>";
    }
}

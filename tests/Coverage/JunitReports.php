<?php

declare(strict_types=1);

namespace App\Tests\Coverage;

/**
 * Joins the JUnit reports of a suite run in several parts (bin/merge-coverage): one <testsuite> per class, as
 * Infection looks a class up by its name, for its file and the time its tests take.
 */
final class JunitReports
{
    /** @param list<string> $reports */
    public static function merge(array $reports): string
    {
        $merged = new \DOMDocument('1.0', 'UTF-8');
        $root = $merged->appendChild($merged->createElement('testsuites'));
        /** @var array<string, \DOMElement> $suites */
        $suites = [];
        /** @var array<string, float> $times */
        $times = [];

        foreach ($reports as $report) {
            $document = new \DOMDocument();
            if ('' === $report || !$document->loadXML($report)) {
                throw new \InvalidArgumentException('Not a JUnit report.');
            }
            $files = [];
            foreach ($document->getElementsByTagName('testsuite') as $suite) {
                $files[$suite->getAttribute('name')] = $suite->getAttribute('file');
            }
            foreach ($document->getElementsByTagName('testcase') as $case) {
                $class = $case->getAttribute('class');
                if (!isset($suites[$class])) {
                    $suites[$class] = $merged->createElement('testsuite');
                    $suites[$class]->setAttribute('name', $class);
                    // The class's own file: a test case gives the one of its method, which may be a trait's.
                    $suites[$class]->setAttribute('file', $files[$class] ?? $case->getAttribute('file'));
                    $root->appendChild($suites[$class]);
                }
                $suites[$class]->appendChild($merged->importNode($case, true));
                $times[$class] = ($times[$class] ?? 0.0) + (float) $case->getAttribute('time');
            }
        }
        foreach ($suites as $class => $suite) {
            $suite->setAttribute('tests', (string) $suite->childNodes->length);
            $suite->setAttribute('time', \sprintf('%.6F', $times[$class]));
        }

        return (string) $merged->saveXML();
    }
}

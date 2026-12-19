<?php

declare(strict_types=1);

namespace App\Tests\Coverage;

/**
 * Coverage of the lines a pull request adds or changes: crosses a unified diff (`git diff`) with a
 * PHPUnit Clover report. Only the executable lines (`type="stmt"` in the Clover) of the files whose
 * path starts with the given prefix (`src/`) count. Run by `bin/changed-lines-coverage` in the CI.
 */
final readonly class ChangedLinesCoverage
{
    /**
     * @param array<string, list<int>>        $changedLines    added lines per file (relative path)
     * @param array<string, array<int, bool>> $executableLines per file, executable line => covered
     */
    private function __construct(
        private array $changedLines,
        private array $executableLines,
    ) {
    }

    /**
     * @param string $diff       output of `git diff` (any context, `--unified=0` advised)
     * @param string $clover     content of the Clover report
     * @param string $projectDir project root, stripped from the Clover's absolute paths
     * @param string $pathPrefix only the files whose relative path starts with it count
     */
    public static function fromDiffAndClover(string $diff, string $clover, string $projectDir, string $pathPrefix = 'src/'): self
    {
        return new self(
            self::parseDiff($diff, $pathPrefix),
            self::parseClover($clover, rtrim($projectDir, '/').'/'),
        );
    }

    /**
     * Added or changed executable lines, per file: line => covered.
     *
     * @return array<string, array<int, bool>>
     */
    public function changedExecutableLines(): array
    {
        $result = [];
        foreach ($this->changedLines as $file => $lines) {
            foreach ($lines as $line) {
                if (isset($this->executableLines[$file][$line])) {
                    $result[$file][$line] = $this->executableLines[$file][$line];
                }
            }
        }

        return $result;
    }

    public function executableCount(): int
    {
        return array_sum(array_map(count(...), $this->changedExecutableLines()));
    }

    public function coveredCount(): int
    {
        return array_sum(array_map(
            static fn (array $lines): int => \count(array_filter($lines)),
            $this->changedExecutableLines(),
        ));
    }

    /**
     * Share of covered lines, as a percentage; 100 when no executable line changed.
     */
    public function percentage(): float
    {
        $executable = $this->executableCount();

        return 0 === $executable ? 100.0 : 100 * $this->coveredCount() / $executable;
    }

    public function meets(float $minimumPercentage): bool
    {
        return $this->percentage() >= $minimumPercentage;
    }

    /**
     * Uncovered changed lines, grouped into consecutive ranges, per file.
     *
     * @return array<string, list<array{int, int}>>
     */
    public function uncoveredRanges(): array
    {
        $result = [];
        foreach ($this->changedExecutableLines() as $file => $lines) {
            $uncovered = array_keys(array_filter($lines, static fn (bool $covered): bool => !$covered));
            sort($uncovered);
            $ranges = [];
            foreach ($uncovered as $line) {
                $last = array_key_last($ranges);
                if (null !== $last && $ranges[$last][1] === $line - 1) {
                    $ranges[$last][1] = $line;
                } else {
                    $ranges[] = [$line, $line];
                }
            }
            if ([] !== $ranges) {
                $result[$file] = $ranges;
            }
        }
        ksort($result);

        return $result;
    }

    /**
     * @return array<string, list<int>>
     */
    private static function parseDiff(string $diff, string $pathPrefix): array
    {
        $result = [];
        $file = null;
        $newLine = 0;
        // Lines still expected in the current hunk (@@ … @@), on the old and the new side: an added
        // line starting with "++" isn't taken for a file header.
        $oldRemaining = 0;
        $newRemaining = 0;
        // Split on \n only: \R would also split inside a UTF-8 character holding the byte \x85.
        foreach (explode("\n", $diff) as $row) {
            $row = rtrim($row, "\r");
            if ($oldRemaining > 0 || $newRemaining > 0) {
                $marker = $row[0] ?? ' ';
                if ('\\' === $marker) {
                    continue; // "\ No newline at end of file"
                }
                if ('-' !== $marker) {
                    if ('+' === $marker && null !== $file) {
                        $result[$file][] = $newLine;
                    }
                    ++$newLine;
                    --$newRemaining;
                }
                if ('+' !== $marker) {
                    --$oldRemaining;
                }
                continue;
            }
            if (str_starts_with($row, '+++ ')) {
                // git adds a tab after a path holding a space, and quotes (with escaped bytes) a
                // non-ASCII path.
                $path = rtrim(substr($row, 4), "\t");
                if (str_starts_with($path, '"') && str_ends_with($path, '"')) {
                    $path = stripcslashes(substr($path, 1, -1));
                }
                $file = str_starts_with($path, 'b/') ? substr($path, 2) : null;
                if (null !== $file && !str_starts_with($file, $pathPrefix)) {
                    $file = null;
                }
                continue;
            }
            // A missing line count means 1 ("@@ -3 +3 @@").
            if (1 === preg_match('/^@@ -\d+(?:,(\d+))? \+(\d+)(?:,(\d+))? @@/', $row, $matches, \PREG_UNMATCHED_AS_NULL)) {
                $oldRemaining = (int) ($matches[1] ?? 1);
                $newLine = (int) $matches[2];
                $newRemaining = (int) ($matches[3] ?? 1);
            }
        }

        return $result;
    }

    /**
     * @return array<string, array<int, bool>>
     */
    private static function parseClover(string $clover, string $projectDir): array
    {
        $document = new \DOMDocument();
        if ('' === trim($clover) || !$document->loadXML($clover)) {
            throw new \InvalidArgumentException('Unreadable Clover report.');
        }

        $result = [];
        $xpath = new \DOMXPath($document);
        foreach ($xpath->query('//file') ?: [] as $fileNode) {
            if (!$fileNode instanceof \DOMElement) {
                continue;
            }
            $path = $fileNode->getAttribute('name');
            if (str_starts_with($path, $projectDir)) {
                $path = substr($path, \strlen($projectDir));
            }
            foreach ($xpath->query('line[@type="stmt"]', $fileNode) ?: [] as $lineNode) {
                if ($lineNode instanceof \DOMElement) {
                    $result[$path][(int) $lineNode->getAttribute('num')] = (int) $lineNode->getAttribute('count') > 0;
                }
            }
        }

        return $result;
    }
}

<?php

declare(strict_types=1);

namespace AdzerCMS\Core\Tests;

use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\Finder\Finder;
use Symfony\Component\Process\Process;

/** @phpstan-type Part array{suite: string, database: string, shard: int, classes: string, tests: int} */
final class Suites
{
    private const CONFIGURATION = '/phpunit.dist.xml';
    private const RESULTS = '/var/lanes/results';
    private const SHARD_TESTS = 120;
    private const SHOWN_LINES = 40;
    private const FOREIGN = '~/vendor/(?!adzercms/)~';

    /** @var array<string, \DOMElement> */
    private array $known = [];

    /** @var array<string, array<string, list<array{bool, string}>>> */
    private array $outcomes = [];

    /** @var array<string, list<string>> */
    private array $failed = [];

    public function __construct(private readonly string $root)
    {
        $configuration = new \DOMDocument();
        $configuration->load($root.self::CONFIGURATION);
        foreach ($configuration->getElementsByTagName('testsuite') as $suite) {
            $this->known[$suite->getAttribute('name')] = $suite;
        }
    }

    /** @return list<string> */
    public function names(): array
    {
        return array_map(strval(...), array_keys($this->known));
    }

    /**
     * @param list<string> $suites
     * @param list<string> $databases
     */
    public function pass(array $suites, array $databases, ?string $filter): bool
    {
        $lanes = new Lanes($this->root);
        $results = $this->root.self::RESULTS;
        (new Filesystem())->remove($results);

        $parts = [];
        $shards = [];
        foreach ($suites as $suite) {
            $classes = $this->classes($this->known[$suite]);
            $shards[$suite] = 1 < $lanes->width && null === $filter ? self::shards($classes) : [['', array_sum($classes)]];
            foreach ($shards[$suite] as $shard => [$names, $tests]) {
                foreach ($databases ?: [''] as $database) {
                    $parts[] = ['suite' => $suite, 'database' => $database, 'shard' => $shard, 'classes' => $names, 'tests' => $tests];
                }
            }
        }
        usort($parts, static fn (array $one, array $other): int => $other['tests'] <=> $one['tests']);

        $passed = true;
        $lanes->run(
            $parts,
            $databases,
            static fn (array $part, string $directory, int $lane): Process => new Process(
                ['bin/phpunit', '--colors=never', '--testsuite', $part['suite'], ...('' === $filter.$part['classes'] ? [] : ['--filter', $filter ?? $part['classes']])],
                $directory,
                '' === $part['database'] ? null : ['DATABASE_URL' => Database::ofLane($part['database'], $lane)],
            ),
            function (array $part, bool $success, string $output) use (&$passed, $shards, $databases, $filter, $results): void {
                ['suite' => $suite, 'database' => $database, 'shard' => $shard] = $part;
                $label = 1 < \count($databases) ? $suite.' '.strtok($database, ':') : $suite;
                $success = $success || null !== $filter && str_contains($output, 'No tests executed!');
                if (!$success) {
                    $passed = false;
                    (new Filesystem())->dumpFile(\sprintf('%s/%s.%d', $results, str_replace(' ', '.', $label), $shard), $output);
                }
                $this->outcomes[$suite][$database][] = [$success, $output];
                if (\count($shards[$suite]) === \count($this->outcomes[$suite][$database])) {
                    fwrite(\STDOUT, $label.': '.$this->told($suite, $this->outcomes[$suite][$database])."\n");
                }
            },
        );

        return $passed;
    }

    /** @param list<array{bool, string}> $outcomes */
    private function told(string $suite, array $outcomes): string
    {
        $tests = 0;
        $failures = [];
        foreach ($outcomes as [$success, $output]) {
            $tests += 1 === preg_match('/^(?:OK \(|Tests: )(\d+)/m', $output, $counted) ? (int) $counted[1] : 0;
            if (!$success) {
                $failures[] = self::digest($output);
            }
        }
        if ([] === $failures) {
            return 0 === $tests ? 'no tests match the filter' : \sprintf('OK (%d tests)', $tests);
        }

        $told = implode("\n", $failures);
        preg_match_all('/^\d+\) (.+)$/m', $told, $heads);
        $failed = array_values(array_unique($heads[1]));
        sort($failed);
        if ([] !== $failed && ($this->failed[$suite] ?? null) === $failed) {
            return 'FAILED, same tests';
        }
        $this->failed[$suite] = $failed;

        return \sprintf("FAILED (%d tests)\n%s", $tests, $told);
    }

    private static function digest(string $output): string
    {
        $told = [];
        $head = '';
        $bodies = ['' => []];
        foreach (explode("\n", preg_replace('/\A.*?(?=^(?:There (?:was|were) |\d+ tests? triggered ))/ms', '', $output) ?? $output) as $line) {
            if (1 === preg_match('/^\d+\) /', $line)) {
                $head = $line;
                $bodies[$head] = [];
            } elseif (1 === preg_match('/^(?:ERRORS!|FAILURES!|Tests: |There (?:was|were) |OK, but )/', $line)) {
                $head = '';
            } elseif (!\in_array(trim($line), ['', '--'], true) && (1 === preg_match('~^/\S+:\d+$~', $line) ? 1 !== preg_match(self::FOREIGN, $line) : \count($bodies[$head]) < self::SHOWN_LINES)) {
                $bodies[$head][] = $line;
            }
        }
        $headless = $bodies[''];
        unset($bodies['']);
        foreach ($bodies as $head => $body) {
            $told[implode("\n", $body)][] = $head;
        }

        return implode("\n", [...$headless, ...array_map(static fn (string $body, array $heads): string => implode("\n", $heads)."\n".$body, array_map(strval(...), array_keys($told)), $told)]);
    }

    /** @return array<string, int> */
    private function classes(\DOMElement $suite): array
    {
        $files = [];
        foreach ($suite->getElementsByTagName('file') as $file) {
            $files[] = $this->root.'/'.trim($file->textContent);
        }
        foreach ($suite->getElementsByTagName('directory') as $directory) {
            foreach (Finder::create()->files()->in($this->root.'/'.trim($directory->textContent))->name('*'.($directory->getAttribute('suffix') ?: 'Test.php')) as $file) {
                $files[] = $file->getPathname();
            }
        }

        $classes = [];
        foreach ($files as $file) {
            $classes[basename($file, '.php')] ??= preg_match_all('/function test|#\[Test\]/', (string) file_get_contents($file)) ?: 0;
        }

        return $classes;
    }

    /**
     * @param array<string, int> $classes
     *
     * @return list<array{string, int}>
     */
    private static function shards(array $classes): array
    {
        arsort($classes);
        $names = [];
        $tests = array_fill(0, max(1, (int) ceil(array_sum($classes) / self::SHARD_TESTS)), 0);
        foreach ($classes as $class => $count) {
            $least = (int) array_search(min($tests), $tests, true);
            $names[$least][] = $class;
            $tests[$least] += $count;
        }

        return 2 > \count($names)
            ? [['', array_sum($classes)]]
            : array_map(static fn (int $shard): array => ['\\\\('.implode('|', $names[$shard]).')::', $tests[$shard]], array_keys($names));
    }
}

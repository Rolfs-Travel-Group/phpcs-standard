<?php

namespace Rolfsbuss\Tests;

use PHPUnit\Framework\TestCase;

/**
 * Runs phpcs and phpcbf as a user would, on one sniff of the standard and a fixture file under tests/fixtures/.
 *
 * Expected errors are given as line => number of errors on that line. A fixture `X.inc` with a sibling `X.inc.fixed`
 * is also run through phpcbf, which must produce the `.fixed` file exactly and leave nothing for the sniff to report.
 */
abstract class SniffTestCase extends TestCase
{
    private const ROOT = __DIR__ . '/..';

    /** The sniff code under test, such as `Rolfsbuss.Strings.BracedInterpolation`. */
    abstract protected function sniff(): string;

    /**
     * @param array<int, int> $expected line => number of errors
     */
    protected function assertErrors(string $fixture, array $expected, ?string $ruleset = null): void
    {
        $actual = $this->errorsPerLine(
            self::fixturePath($fixture),
            $ruleset,
            [],
        );
        ksort($expected);
        self::assertSame($expected, $actual, "Errors per line in {$fixture}");
    }

    /**
     * @param list<string> $alsoSniffs other sniffs that run and fix alongside, such as `Generic.Arrays.ArrayIndent`
     */
    protected function assertFixes(string $fixture, ?string $ruleset = null, array $alsoSniffs = []): void
    {
        $path = self::fixturePath($fixture);
        $expected = file_get_contents("{$path}.fixed");
        self::assertNotFalse($expected, "Missing {$fixture}.fixed");

        $temp = tempnam(sys_get_temp_dir(), 'sniff');
        self::assertNotFalse($temp);
        $copy = "{$temp}.php";
        copy($path, $copy);
        try {
            $this->runTool(
                'phpcbf',
                $copy,
                $ruleset,
                $alsoSniffs,
                [],
            );
            self::assertSame(
                $expected,
                file_get_contents($copy),
                "phpcbf result for {$fixture}",
            );
            self::assertSame(
                [],
                $this->errorsPerLine(
                    $copy,
                    $ruleset,
                    $alsoSniffs,
                ),
                "Errors left after phpcbf on {$fixture}",
            );
        } finally {
            unlink($copy);
            unlink($temp);
        }
    }

    /**
     * @param list<string> $alsoSniffs
     * @return array<int, int>
     */
    private function errorsPerLine(string $path, ?string $ruleset, array $alsoSniffs): array
    {
        $json = $this->runTool(
            'phpcs',
            $path,
            $ruleset,
            $alsoSniffs,
            ['--report=json'],
        );
        $report = json_decode($json, true, 512, JSON_THROW_ON_ERROR);
        $perLine = [];
        foreach ($report['files'] as $file) {
            foreach ($file['messages'] as $message) {
                self::assertContains(
                    implode(
                        '.',
                        array_slice(
                            explode('.', $message['source']),
                            0,
                            3,
                        ),
                    ),
                    [
                        $this->sniff(),
                        ...$alsoSniffs,
                    ],
                    "Unexpected message from another sniff: {$message['source']}",
                );
                $perLine[$message['line']] = ($perLine[$message['line']] ?? 0) + 1;
            }
        }
        ksort($perLine);
        return $perLine;
    }

    /**
     * @param list<string> $alsoSniffs
     * @param list<string> $extra
     */
    private function runTool(string $tool, string $path, ?string $ruleset, array $alsoSniffs, array $extra): string
    {
        $command = [
            PHP_BINARY,
            self::ROOT . "/vendor/bin/{$tool}",
            '--standard=' . ($ruleset === null ? self::ROOT . '/Rolfsbuss' : self::fixturePath($ruleset)),
            '--sniffs=' . implode(
                ',',
                [
                    $this->sniff(),
                    ...$alsoSniffs,
                ],
            ),
            '--no-cache',
            '--no-colors',
            '-q',
            ...$extra,
            $path,
        ];
        $process = proc_open(
            $command,
            [1 => ['pipe', 'w'], 2 => ['pipe', 'w']],
            $pipes,
            self::ROOT,
        );
        self::assertIsResource($process);
        $stdout = stream_get_contents($pipes[1]);
        $stderr = stream_get_contents($pipes[2]);
        proc_close($process);
        self::assertSame('', $stderr, "{$tool} wrote to stderr");
        return (string) $stdout;
    }

    private static function fixturePath(string $name): string
    {
        return __DIR__ . "/fixtures/{$name}";
    }
}

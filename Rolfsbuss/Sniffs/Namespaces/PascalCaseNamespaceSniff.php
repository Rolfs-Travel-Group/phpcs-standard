<?php

/**
 * Namespace segments are PascalCase.
 *
 * PSR-1/PSR-12/PER-2 only mandate StudlyCaps for class names; namespace
 * casing is left unspecified, so stock phpcs never flags `namespace
 * Acme\economy\tripeconomy`. The community convention (PSR-4's own
 * examples, Composer, Laravel, Symfony) is PascalCase for every segment.
 *
 * Legacy lowercase namespaces can be grandfathered through a baseline file
 * (the `baselineFile` property): one fully qualified namespace per line,
 * `#` comments allowed. The longest baselined prefix of a declared namespace
 * is skipped and only the segments after it are judged, so `App\Jobs\pweb\Foo`
 * passes when `App\Jobs\pweb` is baselined while `App\Jobs\pweb\foo` is
 * reported for `foo` alone. Without a baseline file every segment is judged.
 */

namespace Rolfsbuss\Sniffs\Namespaces;

use PHP_CodeSniffer\Files\File;
use PHP_CodeSniffer\Sniffs\Sniff;

class PascalCaseNamespaceSniff implements Sniff
{
    /**
     * Baseline of grandfathered namespaces, or '' for none. A relative path
     * resolves against the process working directory (the project root when
     * phpcs runs from there).
     */
    public string $baselineFile = '';

    /** @var array<string, array<string, true>> baselines by file path */
    private static array $baselines = [];

    /**
     * @return list<int|string>
     */
    public function register(): array
    {
        return [T_NAMESPACE];
    }

    /**
     * @param int $stackPtr
     */
    public function process(File $phpcsFile, $stackPtr): void
    {
        $namespace = $this->declaredNamespace($phpcsFile, $stackPtr);
        if ($namespace === null) {
            return;
        }

        $lowercaseSegments = [];
        foreach (
            $this->segmentsAfterBaselinedPrefix(
                explode('\\', $namespace),
            ) as $segment
        ) {
            if ($segment !== '' && !ctype_upper($segment[0])) {
                $lowercaseSegments[] = $segment;
            }
        }
        if ($lowercaseSegments === []) {
            return;
        }

        $message = 'Namespace %s is not PascalCase (segment%s %s). New namespaces use PascalCase for every segment';
        $data = [
            $namespace,
            count($lowercaseSegments) === 1 ? '' : 's',
            implode(', ', $lowercaseSegments),
        ];
        if ($this->baselineFile !== '') {
            $message .= '; legacy ones are listed in %s';
            $data[] = $this->baselineFile;
        }
        $phpcsFile->addError(
            $message,
            $stackPtr,
            'LowercaseSegment',
            $data,
        );
    }

    /**
     * The declared name, or null for `namespace\Foo()` relative usage and the
     * unnamed global `namespace { }` block.
     */
    private function declaredNamespace(File $phpcsFile, int $stackPtr): ?string
    {
        $tokens = $phpcsFile->getTokens();
        $next = $phpcsFile->findNext(
            T_WHITESPACE,
            $stackPtr + 1,
            null,
            true,
        );
        if ($next === false || $tokens[$next]['code'] === T_NS_SEPARATOR) {
            return null;
        }

        $namespace = '';
        for ($i = $next; $i < $phpcsFile->numTokens; $i++) {
            $code = $tokens[$i]['code'];
            if ($code === T_SEMICOLON || $code === T_OPEN_CURLY_BRACKET) {
                break;
            }
            if ($code !== T_WHITESPACE && $code !== T_COMMENT) {
                $namespace .= $tokens[$i]['content'];
            }
        }
        return $namespace === '' ? null : $namespace;
    }

    /**
     * Strip the longest grandfathered prefix so only the new segments are judged.
     *
     * @param list<string> $segments
     * @return list<string>
     */
    private function segmentsAfterBaselinedPrefix(array $segments): array
    {
        $baseline = $this->baseline();
        for ($length = count($segments); $length > 0; $length--) {
            if (
                isset(
                    $baseline[implode(
                        '\\',
                        array_slice($segments, 0, $length),
                    )]
                )
            ) {
                return array_slice($segments, $length);
            }
        }
        return $segments;
    }

    /**
     * @return array<string, true>
     */
    private function baseline(): array
    {
        $path = $this->baselineFile;
        if ($path === '') {
            return [];
        }
        if (isset(self::$baselines[$path])) {
            return self::$baselines[$path];
        }
        $lines = is_file($path) ? file(
            $path,
            FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES,
        ) : false;
        $lines = $lines === false ? [] : $lines;
        self::$baselines[$path] = [];
        foreach ($lines as $line) {
            $line = trim($line);
            if ($line !== '' && $line[0] !== '#') {
                self::$baselines[$path][$line] = true;
            }
        }
        return self::$baselines[$path];
    }
}

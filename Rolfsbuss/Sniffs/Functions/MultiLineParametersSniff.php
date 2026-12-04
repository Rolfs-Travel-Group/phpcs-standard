<?php

/**
 * A function or method whose parameters carry attributes or property modifiers lists its parameters one per line.
 *
 * A parameter with an attribute (`#[SensitiveParameter]`, `#[TestOnly]`) or a promoted constructor property
 * (`public`, `protected`, `private`, `readonly`, or a set-visibility such as `private(set)`) says more than its
 * type and name, and on a one-line list those prefixes run together with their neighbours. Such a list is split:
 * every parameter starts its own line one level deeper than the declaration, the last one gets a trailing comma
 * and `)` starts its own line. PER-2.0 allows either form; this sniff picks the split one. All violations
 * are phpcbf-fixable; AttributePlacement then moves the attributes above their parameters.
 */

namespace Rolfsbuss\Sniffs\Functions;

use PHP_CodeSniffer\Files\File;
use PHP_CodeSniffer\Sniffs\Sniff;

class MultiLineParametersSniff implements Sniff
{
    /**
     * @return list<int|string>
     */
    public function register(): array
    {
        return [T_FUNCTION];
    }

    /**
     * @param int $stackPtr
     */
    public function process(File $phpcsFile, $stackPtr): void
    {
        $tokens = $phpcsFile->getTokens();
        $opener = $tokens[$stackPtr]['parenthesis_opener'] ?? null;
        if ($opener === null) {
            return;
        }
        $closer = $tokens[$opener]['parenthesis_closer'];
        if ($tokens[$opener]['line'] !== $tokens[$closer]['line']) {
            return;
        }

        $parameters = $phpcsFile->getMethodParameters($stackPtr);
        $reason = $this->reason($parameters);
        if ($reason === null) {
            return;
        }

        $fix = $phpcsFile->addFixableError(
            'A parameter list with %s has one parameter per line',
            $opener,
            'OneLine',
            [$reason],
        );
        if ($fix) {
            $this->split(
                $phpcsFile,
                $stackPtr,
                $opener,
                $closer,
                $parameters,
            );
        }
    }

    /**
     * What makes the list multi-line, or null when nothing does.
     *
     * @param array<int, array<string, mixed>> $parameters
     */
    private function reason(array $parameters): ?string
    {
        foreach ($parameters as $parameter) {
            if ($parameter['has_attributes'] === true) {
                return 'an attribute';
            }
            if (
                ($parameter['visibility_token'] ?? false) !== false
                || isset($parameter['readonly_token'])
                || isset($parameter['set_visibility_token'])
            ) {
                return 'a promoted property';
            }
        }

        return null;
    }

    /**
     * Every parameter on its own line one level deeper than the declaration, a trailing comma, `)` on its own line.
     *
     * @param array<int, array<string, mixed>> $parameters
     */
    private function split(File $phpcsFile, int $function, int $opener, int $closer, array $parameters): void
    {
        $tokens = $phpcsFile->getTokens();
        $indent = $this->indentOf($phpcsFile, $function);
        $inner = $phpcsFile->eolChar . $indent . '    ';

        $phpcsFile->fixer->beginChangeset();
        $start = $opener;
        foreach ($parameters as $parameter) {
            $first = $phpcsFile->findNext(
                T_WHITESPACE,
                $start + 1,
                $closer,
                true,
            );
            $this->replaceWhitespaceBefore(
                $phpcsFile,
                $start,
                $first,
                $inner,
            );
            $start = $parameter['comma_token'] === false ? $closer : $parameter['comma_token'];
        }

        $last = $phpcsFile->findPrevious(
            T_WHITESPACE,
            $closer - 1,
            $opener,
            true,
        );
        if ($tokens[$last]['code'] !== T_COMMA) {
            $phpcsFile->fixer->addContent($last, ',');
        }
        $this->replaceWhitespaceBefore(
            $phpcsFile,
            $last,
            $closer,
            $phpcsFile->eolChar . $indent,
        );

        // A split list keeps the body's `{` on the line of `)` and its return type, as PER-2.0 writes it.
        $body = $tokens[$function]['scope_opener'] ?? null;
        if ($body !== null) {
            $beforeBody = $phpcsFile->findPrevious(
                T_WHITESPACE,
                $body - 1,
                $closer,
                true,
            );
            $this->replaceWhitespaceBefore(
                $phpcsFile,
                $beforeBody,
                $body,
                ' ',
            );
        }
        $phpcsFile->fixer->endChangeset();
    }

    /** Puts $content, and only $content, between $from and $to. */
    private function replaceWhitespaceBefore(File $phpcsFile, int $from, int $to, string $content): void
    {
        if ($to === $from + 1) {
            $phpcsFile->fixer->addContent($from, $content);

            return;
        }
        $phpcsFile->fixer->replaceToken(
            $from + 1,
            $content,
        );
        for ($i = $from + 2; $i < $to; $i++) {
            $phpcsFile->fixer->replaceToken($i, '');
        }
    }

    /** The whitespace that starts the line $stackPtr is on. */
    private function indentOf(File $phpcsFile, int $stackPtr): string
    {
        $tokens = $phpcsFile->getTokens();
        $first = $stackPtr;
        while ($first > 0 && $tokens[$first - 1]['line'] === $tokens[$stackPtr]['line']) {
            $first--;
        }
        if ($tokens[$first]['code'] !== T_WHITESPACE || $first === $stackPtr) {
            return '';
        }

        return $tokens[$first]['content'];
    }
}
